<?php

namespace App;

use App\Models\OrderFiscalLink;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Owner request 2026-11-01: an Orders "Fiscalisation" column matched read-only from Checkbox receipts, because no
 * system stores the receipt on the order. Each receipt is used once, in this order of confidence:
 *  1. the order number written in the receipt (order_id, barcode or an item name such as "Order №: 6611") → issued;
 *  2. the same customer phone or email and the same total, from a day before the order to 14 days after → issued;
 *  3. the only order with the same total and a shared product SKU/barcode, from a day before the order to 30 days
 *     after it → SKU_MATCH_STATUS (owner request 2026-11-01: receipts are often issued days after the order). Only for
 *     orders placed before SKU_MATCH_UNTIL; the owner plans to issue receipts for later orders automatically;
 *  4. the only order with the same total from a day before to 3 days after the receipt → probable.
 * Other UAH orders inside the receipt window are "none"; older orders and other currencies stay null (unknown).
 * A receipt Root or an Administrator attached by hand (order_fiscal_links) wins over every match and is not reused.
 */
class OrderFiscalisation
{
    private const LOOKBACK_DAYS = 120;

    /** Status of a same-total, same-product match; the owner is choosing between 'issued' and 'probable'. */
    public const SKU_MATCH_STATUS = 'issued';

    /** Owner request 2026-11-01: orders placed from 1 November 2026 (Kyiv) on are left to automatic receipts. */
    public const SKU_MATCH_UNTIL = '2026-11-01T00:00:00+02:00';

    public function __construct(private CheckboxReceipts $receipts) {}

    /** The stable reference a manual link stores: source, Prom account and the source's order id. */
    public static function orderKey(string $source, string $id, ?int $account = null): string
    {
        return $source.':'.($account ? $account.'/' : '').$id;
    }

    /** @param list<array> $rows @return list<array> rows with fiscal ('issued'|'probable'|'none'|null), fiscalCode, fiscalDate and fiscalManual */
    public function annotate(array $rows): array
    {
        $rows = array_map(fn (array $row): array => [...$row, 'fiscal' => null, 'fiscalCode' => null, 'fiscalDate' => null, 'fiscalManual' => false], $rows);
        if (! $rows) {
            return $rows;
        }
        $keys = array_map(fn (array $row): string => self::orderKey((string) ($row['source'] ?? ''), (string) ($row['id'] ?? ''), isset($row['account']) ? (int) $row['account'] : null), $rows);
        $links = OrderFiscalLink::query()->whereIn('order_key', array_unique($keys))->get()->keyBy('order_key');
        foreach ($keys as $index => $key) {
            if (isset($links[$key])) {
                $rows[$index] = [...$rows[$index], 'fiscal' => 'issued', 'fiscalCode' => $links[$key]->fiscal_code,
                    'fiscalDate' => $links[$key]->receipt_date?->toIso8601String(), 'fiscalManual' => true];
            }
        }
        if (! $this->receipts->configured()) {
            return $rows;
        }
        $now = CarbonImmutable::now();
        $start = $now->subDays(self::LOOKBACK_DAYS)->startOfDay();
        $dates = array_filter(array_map(fn (array $row): ?CarbonImmutable => $this->date($row), $rows));
        if (! $dates) {
            return $rows;
        }
        $from = max($start, min($dates)->subDay()->startOfHour());
        try {
            $receipts = $this->receipts->between($from, $now->startOfHour()->addHour());
        } catch (Throwable) {
            return $rows;
        }

        $linked = OrderFiscalLink::query()->pluck('fiscal_code')->flip();

        return self::match($rows, array_values(array_filter($receipts, fn (array $receipt): bool => ! isset($linked[$receipt['fiscalCode']]))), $from);
    }

    /** Pure matching step, exposed for tests. */
    public static function match(array $rows, array $receipts, CarbonImmutable $from): array
    {
        $eligible = [];
        foreach ($rows as $index => $row) {
            $date = self::rowDate($row);
            if ($date && empty($row['fiscalManual']) && $date->greaterThanOrEqualTo($from->addDay()) && strtoupper((string) ($row['currency'] ?? 'UAH')) === 'UAH') {
                $rows[$index]['fiscal'] = 'none';
                $eligible[$index] = $date;
            }
        }
        $used = [];
        $assign = function (int $index, int $receipt, string $status) use (&$rows, &$used, $receipts): void {
            $rows[$index]['fiscal'] = $status;
            $rows[$index]['fiscalCode'] = $receipts[$receipt]['fiscalCode'] ?: null;
            $rows[$index]['fiscalDate'] = $receipts[$receipt]['date']->toIso8601String();
            $used[$receipt] = true;
        };
        $total = fn (array $row): float => round((float) ($row['total'] ?? 0), 2);
        // 1. Order number written in the receipt.
        foreach ($receipts as $r => $receipt) {
            foreach ($eligible as $index => $date) {
                if ($rows[$index]['fiscal'] === 'none' && in_array((string) ($rows[$index]['number'] ?? ''), $receipt['orderNumbers'], true)) {
                    $assign($index, $r, 'issued');
                    break;
                }
            }
        }
        // 2. Same customer contact and total.
        foreach ($receipts as $r => $receipt) {
            if (isset($used[$r]) || (! $receipt['phones'] && ! $receipt['emails'])) {
                continue;
            }
            foreach ($eligible as $index => $date) {
                $row = $rows[$index];
                $contact = $row['contact'] ?? [];
                $samePerson = in_array(CheckboxReceipts::phone((string) ($contact['phone'] ?? '')), $receipt['phones'], true)
                    || in_array(mb_strtolower(trim((string) ($contact['email'] ?? ''))), $receipt['emails'], true);
                if ($row['fiscal'] === 'none' && $samePerson && abs($total($row) - $receipt['total']) < 0.01
                    && $receipt['date']->between($date->subDay(), $date->addDays(14))) {
                    $assign($index, $r, 'issued');
                    break;
                }
            }
        }
        // 3. Only one open order with the same total and a product the receipt sold.
        $until = CarbonImmutable::parse(self::SKU_MATCH_UNTIL);
        foreach ($receipts as $r => $receipt) {
            if (isset($used[$r]) || empty($receipt['codes'])) {
                continue;
            }
            $candidates = array_keys(array_filter($eligible, fn (CarbonImmutable $date, int $index): bool => $rows[$index]['fiscal'] === 'none'
                && $date->lessThan($until) && abs($total($rows[$index]) - $receipt['total']) < 0.01 && $receipt['date']->between($date->subDay(), $date->addDays(30))
                && array_intersect(self::skus($rows[$index]), $receipt['codes']) !== [], ARRAY_FILTER_USE_BOTH));
            if (count($candidates) === 1) {
                $assign($candidates[0], $r, self::SKU_MATCH_STATUS);
            }
        }
        // 4. Only one open order with the same total near the receipt.
        foreach ($receipts as $r => $receipt) {
            if (isset($used[$r])) {
                continue;
            }
            $candidates = array_keys(array_filter($eligible, fn (CarbonImmutable $date, int $index): bool => $rows[$index]['fiscal'] === 'none'
                && abs($total($rows[$index]) - $receipt['total']) < 0.01 && $receipt['date']->between($date->subDay(), $date->addDays(3)), ARRAY_FILTER_USE_BOTH));
            if (count($candidates) === 1) {
                $assign($candidates[0], $r, 'probable');
            }
        }

        return $rows;
    }

    /** @return list<string> the order's product SKUs */
    private static function skus(array $row): array
    {
        return array_values(array_filter(array_map(fn ($product): string => trim((string) (is_array($product) ? ($product['sku'] ?? '') : '')), (array) ($row['products'] ?? []))));
    }

    private function date(array $row): ?CarbonImmutable
    {
        return self::rowDate($row);
    }

    private static function rowDate(array $row): ?CarbonImmutable
    {
        try {
            return ! empty($row['createdAt']) ? CarbonImmutable::parse((string) $row['createdAt']) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
