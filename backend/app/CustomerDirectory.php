<?php

namespace App;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Read-only customer directory built from the orders of every source (WooCommerce, Prom, Rozetka).
 * A customer is one phone number, else one email address, else one name within a channel, so the
 * same person is joined across channels when they leave the same phone or email. Spend counts
 * value-bearing orders in one currency. Segments, in order of precedence:
 * at risk (2+ orders, none for 90 days), VIP (2+ orders and top 10% spend), new (first order in the
 * last 30 days), returning (2+ orders), one-time (everyone else).
 */
class CustomerDirectory
{
    public const SEGMENTS = ['vip', 'atRisk', 'new', 'returning', 'oneTime'];

    public const SORTS = ['name', 'orders', 'spend', 'first', 'last'];

    private const NEW_DAYS = 30;

    private const RISK_DAYS = 90;

    public function __construct(private OrderRows $source) {}

    /** Summary figures, charts and one page of the filtered customer list. */
    public function listing(array $filters, string $currency): array
    {
        $data = $this->build($currency);
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        $digits = preg_replace('/\D/', '', $search);
        $customers = array_values(array_filter($data['customers'], function (array $customer) use ($filters, $search, $digits): bool {
            if (! empty($filters['segment']) && $customer['segment'] !== $filters['segment']) {
                return false;
            }
            if (! empty($filters['source']) && ! in_array($filters['source'], $customer['sources'], true)) {
                return false;
            }

            return $search === '' || mb_stripos(implode(' ', [$customer['name'], $customer['email'], $customer['city']]), $search) !== false
                || (strlen($digits) >= 3 && str_contains(preg_replace('/\D/', '', $customer['phone']), $digits));
        }));
        $sort = $filters['sort'] ?? 'spend';
        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 1 : -1;
        usort($customers, fn (array $a, array $b): int => ($sort === 'name' ? strnatcasecmp($a['name'], $b['name'])
            : ($sort === 'spend' ? (float) $a['spend'] <=> (float) $b['spend'] : $a[$sort] <=> $b[$sort])) * $direction ?: strcmp($a['id'], $b['id']));
        $size = (int) ($filters['per_page'] ?? 20);
        $total = count($customers);
        $last = max(1, (int) ceil($total / $size));
        $page = min((int) ($filters['page'] ?? 1), $last);

        return [...$data['summary'], 'customers' => array_map(fn (array $customer): array => array_diff_key($customer, ['orderList' => true]),
            array_slice($customers, ($page - 1) * $size, $size)), 'page' => $page, 'perPage' => $size, 'total' => $total, 'lastPage' => $last];
    }

    /** One customer with every order, newest first, and the products they buy most. */
    public function find(string $id, string $currency): ?array
    {
        foreach ($this->build($currency)['customers'] as $customer) {
            if ($customer['id'] === $id) {
                $products = [];
                foreach ($customer['orderList'] as $order) {
                    foreach ($order['products'] as $line) {
                        $key = $line['sku'] !== '' ? 'sku:'.$line['sku'] : 'name:'.mb_strtolower($line['name']);
                        $products[$key] ??= ['name' => $line['name'], 'sku' => $line['sku'], 'quantity' => 0];
                        $products[$key]['quantity'] += $line['quantity'];
                    }
                }
                usort($products, fn (array $a, array $b): int => $b['quantity'] <=> $a['quantity']);
                $orders = array_map(fn (array $order): array => array_diff_key($order, ['products' => true]), $customer['orderList']);

                return [...array_diff_key($customer, ['orderList' => true]), 'orders' => $orders, 'products' => array_slice($products, 0, 5)];
            }
        }

        return null;
    }

    private function build(string $currency): array
    {
        $now = CarbonImmutable::now('Europe/Kyiv');

        return Cache::remember('customers.'.$this->source->identity().".$currency.".$now->toDateString(), 60, function () use ($currency, $now): array {
            [$rows, $unavailable] = $this->source->all();
            usort($rows, fn (array $a, array $b): int => strcmp((string) $a['createdAt'], (string) $b['createdAt']));
            $customers = [];
            foreach ($rows as $row) {
                $key = $this->key($row);
                if (! $row['createdAt'] || $row['statusKey'] === 'checkout-draft' || $key === null) {
                    continue;
                }
                $created = CarbonImmutable::parse($row['createdAt'])->setTimezone('Europe/Kyiv');
                $counted = OrderStatuses::includedInValue($row['status']);
                $customer = &$customers[$key];
                $customer ??= ['id' => substr(hash('sha256', $key), 0, 16), 'name' => '', 'email' => '', 'phone' => '', 'city' => '',
                    'sources' => [], 'orders' => 0, 'purchases' => 0, 'units' => 0, 'first' => $created, 'last' => $created, 'orderList' => []];
                // Rows are oldest first, so the latest non-empty contact details win.
                foreach (['name' => $row['customer'], 'email' => $row['contact']['email'] ?? '', 'phone' => $row['contact']['phone'] ?? '', 'city' => $row['city']] as $field => $value) {
                    if (trim((string) $value) !== '') {
                        $customer[$field] = trim((string) $value);
                    }
                }
                $customer['sources'] = array_values(array_unique([...$customer['sources'], $row['source']]));
                $customer['orders']++;
                $customer['last'] = $created;
                if ($counted) {
                    $customer['purchases']++;
                    $customer['units'] += $row['currency'] === $currency ? $this->units($row['total']) : 0;
                }
                array_unshift($customer['orderList'], ['source' => $row['source'], 'id' => $row['id'], 'account' => $row['account'] ?? null,
                    'number' => $row['number'], 'createdAt' => $row['createdAt'], 'statusKey' => $row['statusKey'], 'statusTone' => $row['statusTone'],
                    'total' => $row['total'], 'currency' => $row['currency'], 'itemCount' => $row['itemCount'], 'products' => $row['products']]);
                unset($customer);
            }

            return $this->summarize(array_values($customers), $unavailable, $currency, $now);
        });
    }

    private function summarize(array $customers, array $unavailable, string $currency, CarbonImmutable $now): array
    {
        $spends = array_filter(array_column($customers, 'units'));
        rsort($spends);
        $vip = $spends ? max(1, $spends[max(0, (int) ceil(count($spends) * 0.1) - 1)]) : PHP_INT_MAX;
        $newSince = $now->startOfDay()->subDays(self::NEW_DAYS - 1);
        $previousSince = $newSince->subDays(self::NEW_DAYS);
        $months = [];
        for ($month = $now->startOfMonth()->subMonths(11); $month->lte($now); $month = $month->addMonth()) {
            $months[$month->format('Y-m')] = ['month' => $month->format('Y-m'), 'new' => 0, 'returning' => 0];
        }
        $segments = array_fill_keys(self::SEGMENTS, 0);
        $sources = $cities = [];
        $totals = ['units' => 0, 'purchases' => 0, 'buyers' => 0, 'repeat' => 0, 'new' => 0, 'previousNew' => 0, 'multiChannel' => 0];
        foreach ($customers as &$customer) {
            $customer['segment'] = match (true) {
                $customer['purchases'] >= 2 && $customer['last']->lt($now->subDays(self::RISK_DAYS)) => 'atRisk',
                $customer['purchases'] >= 2 && $customer['units'] >= $vip => 'vip',
                $customer['first']->gte($newSince) => 'new',
                $customer['purchases'] >= 2 => 'returning',
                default => 'oneTime',
            };
            $segments[$customer['segment']]++;
            $totals['units'] += $customer['units'];
            $totals['purchases'] += $customer['purchases'];
            $totals['buyers'] += (int) ($customer['purchases'] > 0);
            $totals['repeat'] += (int) ($customer['purchases'] >= 2);
            $totals['new'] += (int) $customer['first']->gte($newSince);
            $totals['previousNew'] += (int) $customer['first']->betweenIncluded($previousSince, $newSince->subSecond());
            $totals['multiChannel'] += (int) (count($customer['sources']) > 1);
            foreach ($customer['sources'] as $source) {
                $sources[$source] = ($sources[$source] ?? 0) + 1;
            }
            if ($customer['city'] !== '') {
                $city = mb_strtolower($customer['city']);
                $cities[$city] ??= ['city' => $customer['city'], 'count' => 0];
                $cities[$city]['count']++;
            }
            // A customer counts once per month: new in the month of their first order, returning in later months they order.
            $seen = [];
            foreach ($customer['orderList'] as $order) {
                $month = CarbonImmutable::parse($order['createdAt'])->setTimezone('Europe/Kyiv')->format('Y-m');
                if (isset($months[$month]) && ! isset($seen[$month])) {
                    $seen[$month] = true;
                    $months[$month][$month === $customer['first']->format('Y-m') ? 'new' : 'returning']++;
                }
            }
            $customer['spend'] = $this->decimal($customer['units']);
            $customer['first'] = $customer['first']->utc()->toIso8601String();
            $customer['last'] = $customer['last']->utc()->toIso8601String();
            unset($customer['units']);
        }
        unset($customer);
        arsort($sources);
        usort($cities, fn (array $a, array $b): int => $b['count'] <=> $a['count']);
        $top = $customers;
        usort($top, fn (array $a, array $b): int => (float) $b['spend'] <=> (float) $a['spend']);

        return ['customers' => $customers, 'summary' => [
            'currency' => $currency, 'updatedAt' => $now->utc()->toIso8601String(), 'unavailableSources' => $unavailable,
            'totals' => ['customers' => count($customers), 'buyers' => $totals['buyers'], 'repeat' => $totals['repeat'],
                'new' => $totals['new'], 'previousNew' => $totals['previousNew'], 'multiChannel' => $totals['multiChannel'],
                'spend' => $this->decimal($totals['units']),
                'lifetimeValue' => $this->decimal($totals['buyers'] ? intdiv($totals['units'], $totals['buyers']) : 0),
                'ordersPerCustomer' => $totals['buyers'] ? round($totals['purchases'] / $totals['buyers'], 2) : 0,
                'vipThreshold' => $this->decimal($vip === PHP_INT_MAX ? 0 : $vip)],
            'segments' => $segments,
            'months' => array_values($months),
            'sources' => array_map(fn (string $source, int $count): array => ['source' => $source, 'count' => $count], array_keys($sources), $sources),
            'cities' => array_slice($cities, 0, 8),
            'top' => array_map(fn (array $customer): array => array_intersect_key($customer, array_flip(['id', 'name', 'sources', 'purchases', 'spend', 'segment'])),
                array_slice(array_filter($top, fn (array $customer): bool => (float) $customer['spend'] > 0), 0, 5)),
        ]];
    }

    /** Phone (last nine digits, so +380 and 0 prefixes match), else email, else name within the channel. */
    private function key(array $row): ?string
    {
        $phone = preg_replace('/\D/', '', (string) ($row['contact']['phone'] ?? ''));
        if (strlen($phone) >= 9) {
            return 'phone:'.substr($phone, -9);
        }
        $email = mb_strtolower(trim((string) ($row['contact']['email'] ?? '')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'email:'.$email;
        }
        $name = mb_strtolower(trim((string) $row['customer']));

        return $name === '' ? null : 'name:'.$row['source'].':'.$name;
    }

    private function units(string $amount): int
    {
        if (! preg_match('/^(-?)(\d{1,10})(?:\.(\d{1,4}))?/', $amount, $parts)) {
            return 0;
        }

        return ((int) $parts[2] * 10000 + (int) str_pad(substr($parts[3] ?? '', 0, 4), 4, '0')) * ($parts[1] === '-' ? -1 : 1);
    }

    private function decimal(int $units): string
    {
        return ($units < 0 ? '-' : '').intdiv(abs($units), 10000).'.'.str_pad((string) (abs($units) % 10000), 4, '0', STR_PAD_LEFT);
    }
}
