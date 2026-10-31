<?php

namespace App;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Extra Administrator overview figures built from the normalized order-table rows of every source:
 * sales by source, the previous period, payment mix, top products and cities, deliveries, stuck orders,
 * an hour/weekday heatmap and connection health. Read-only; cached briefly like the overview.
 */
class OrderInsights
{
    private const TOP = 5;

    /** Stages that still wait for payment or shipping; finished and cancelled orders are never "stuck". */
    private const WAITING_PAYMENT = ['new', 'pending', 'on-hold', 'awaiting-prepayment'];

    private const OPEN_TONES = ['pending', 'processing', 'paid', 'neutral'];

    public function __construct(private WooCommerceOrders $orders, private PromOrders $prom, private RozetkaOrders $rozetka) {}

    public function get(string $period, string $currency): array
    {
        $now = CarbonImmutable::now('Europe/Kyiv');
        $start = $period === 'month' ? $now->startOfMonth() : $now->startOfDay()->subDays(6);
        // The previous period has the same length and ends where this one starts.
        $previousStart = $period === 'month' ? $start->subMonthNoOverflow() : $start->subDays(7);
        $previousEnd = $period === 'month' ? $previousStart->addSeconds($start->diffInSeconds($now)) : $start->subSecond();
        $identity = hash('sha256', (string) config('services.woocommerce.url').'|'.$this->prom->identity().'|'.$this->rozetka->identity());

        return Cache::remember("order-insights.$identity.$period.$currency.".$start->toDateString(), 60, function () use ($start, $now, $previousStart, $previousEnd, $currency): array {
            [$rows, $unavailable] = $this->rows();
            $current = $previous = ['count' => 0, 'units' => 0];
            $sources = $payments = $products = $cities = $deliveries = [];
            $heatmap = array_fill(0, 7, array_fill(0, 24, 0));
            $stuck = [];
            foreach ($rows as $row) {
                if (! $row['createdAt']) {
                    continue;
                }
                $created = CarbonImmutable::parse($row['createdAt'])->setTimezone('Europe/Kyiv');
                $counted = OrderStatuses::includedInValue($row['status']) && $row['statusKey'] !== 'checkout-draft';
                $units = $row['currency'] === $currency ? $this->units($row['total']) : 0;
                if ($counted && $created->betweenIncluded($previousStart, $previousEnd)) {
                    $previous['count']++;
                    $previous['units'] += $units;
                }
                $this->collectStuck($stuck, $row, $created, $now);
                if (! $created->betweenIncluded($start, $now) || $row['statusKey'] === 'checkout-draft') {
                    continue;
                }
                $sources[$row['source']] ??= ['source' => $row['source'], 'count' => 0, 'units' => 0];
                $sources[$row['source']]['count']++;
                if ($counted) {
                    $current['count']++;
                    $current['units'] += $units;
                    $sources[$row['source']]['units'] += $units;
                }
                $method = trim((string) $row['paymentMethod']) ?: '—';
                $payments[$method] = ($payments[$method] ?? 0) + 1;
                $city = trim((string) $row['city']);
                if ($city !== '') {
                    $key = mb_strtolower($city);
                    $cities[$key] ??= ['city' => $city, 'count' => 0];
                    $cities[$key]['count']++;
                }
                foreach ($row['products'] as $line) {
                    $key = $line['sku'] !== '' ? 'sku:'.$line['sku'] : 'name:'.mb_strtolower($line['name']);
                    $products[$key] ??= ['name' => $line['name'], 'sku' => $line['sku'], 'quantity' => 0, 'orders' => 0];
                    $products[$key]['quantity'] += $line['quantity'];
                    $products[$key]['orders']++;
                }
                if ($row['carrier'] !== 'none' && $row['deliveryStatus']) {
                    $deliveries[$row['deliveryStatus']] = ($deliveries[$row['deliveryStatus']] ?? 0) + 1;
                }
                $heatmap[$created->dayOfWeekIso - 1][$created->hour]++;
            }
            usort($stuck, fn (array $a, array $b): int => $b['days'] <=> $a['days']);

            return [
                'currency' => $currency,
                'current' => ['count' => $current['count'], 'value' => $this->decimal($current['units'])],
                'previous' => ['count' => $previous['count'], 'value' => $this->decimal($previous['units'])],
                'sources' => array_values(array_map(fn (array $item): array => ['source' => $item['source'], 'count' => $item['count'], 'value' => $this->decimal($item['units'])], $sources)),
                'payments' => $this->top(array_map(fn (string $method, int $count): array => ['method' => $method, 'count' => $count], array_keys($payments), $payments), 'count'),
                'products' => $this->top(array_values($products), 'quantity'),
                'cities' => $this->top(array_values($cities), 'count'),
                'deliveries' => $deliveries,
                'stuck' => ['count' => count($stuck), 'orders' => array_slice($stuck, 0, self::TOP)],
                'heatmap' => $heatmap,
                'health' => $this->health($unavailable),
                'unavailableSources' => $unavailable,
            ];
        });
    }

    /** @return array{0: array, 1: string[]} store rows are required; marketplaces may be unavailable. */
    private function rows(): array
    {
        $rows = $this->orders->tableRows('');
        $unavailable = [];
        foreach (['prom' => $this->prom, 'rozetka' => $this->rozetka] as $source => $reader) {
            if ($reader->identity() === '') {
                continue;
            }
            try {
                $rows = [...$rows, ...$reader->tableRows('')];
            } catch (Throwable) {
                $unavailable[] = $source;
            }
        }

        return [$rows, $unavailable];
    }

    /** Unpaid for more than three days, or paid and still without a waybill after two days. */
    private function collectStuck(array &$stuck, array $row, CarbonImmutable $created, CarbonImmutable $now): void
    {
        if (! in_array($row['statusTone'], self::OPEN_TONES, true)) {
            return;
        }
        $days = (int) $created->diffInDays($now);
        $unpaid = $row['paymentStatus'] !== 'paid' && in_array($row['statusKey'], self::WAITING_PAYMENT, true) && $days > 3;
        $unshipped = $row['paymentStatus'] === 'paid' && ! $row['trackingNumber'] && $row['carrier'] !== 'pickup' && $days > 2;
        if ($unpaid || $unshipped) {
            $stuck[] = ['source' => $row['source'], 'id' => $row['id'], 'number' => $row['number'], 'customer' => $row['customer'],
                'days' => $days, 'reason' => $unpaid ? 'unpaid' : 'unshipped'];
        }
    }

    private function health(array $unavailable): array
    {
        $shipping = NovaPoshtaSettings::record();
        $marketplace = fn (string $key, string $identity): string => $identity === '' ? 'disabled' : (in_array($key, $unavailable, true) ? 'rejected' : 'connected');

        return [
            ['key' => 'woocommerce', 'state' => 'connected'],
            ['key' => 'prom', 'state' => $marketplace('prom', $this->prom->identity())],
            ['key' => 'rozetka', 'state' => $marketplace('rozetka', $this->rozetka->identity())],
            ['key' => 'nova_poshta', 'state' => $shipping->getRawOriginal('api_key') === null ? 'disabled'
                : match ($shipping->status) {
                    'connected' => 'connected', 'rejected' => 'rejected', 'partial' => 'partial', default => 'untested'
                }],
        ];
    }

    private function top(array $items, string $by): array
    {
        usort($items, fn (array $a, array $b): int => $b[$by] <=> $a[$by]);

        return array_slice($items, 0, self::TOP);
    }

    private function units(string $amount): int
    {
        if (! preg_match('/^(-?)(\d{1,10})(?:\.(\d{1,4}))?$/', $amount, $parts)) {
            return 0;
        }

        return ((int) $parts[2] * 10000 + (int) str_pad($parts[3] ?? '', 4, '0')) * ($parts[1] === '-' ? -1 : 1);
    }

    private function decimal(int $units): string
    {
        return ($units < 0 ? '-' : '').intdiv(abs($units), 10000).'.'.str_pad((string) (abs($units) % 10000), 4, '0', STR_PAD_LEFT);
    }
}
