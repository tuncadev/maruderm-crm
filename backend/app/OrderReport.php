<?php

namespace App;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Administrator Reports over any date range, built from the normalized order-table rows of every source
 * (WooCommerce, Prom, Rozetka): totals against the previous range of the same length, daily sales,
 * channels, products by revenue, statuses, payment methods, cities, weekdays and repeat customers.
 * Read-only; one currency at a time; cached briefly like the overview.
 */
class OrderReport
{
    private const TOP = 10;

    /** Stage keys that count as lost sales in the cancellation rate. */
    private const LOST = ['cancelled', 'failed', 'refunded'];

    public function __construct(private OrderRows $source) {}

    public function get(string $from, string $to, string $currency): array
    {
        $now = CarbonImmutable::now('Europe/Kyiv');
        $start = CarbonImmutable::parse($from, 'Europe/Kyiv')->startOfDay();
        $end = CarbonImmutable::parse($to, 'Europe/Kyiv')->endOfDay()->min($now);
        // Whole calendar days; rounding keeps a daylight-saving change from shortening the range.
        $days = (int) round($start->diffInDays($end->startOfDay())) + 1;
        $previousStart = $start->subDays($days);
        $previousEnd = $start->subSecond();
        $identity = $this->source->identity();

        return Cache::remember("order-report.v4.$identity.$currency.".$start->toDateString().'.'.$end->toDateString(), 60,
            function () use ($start, $end, $previousStart, $previousEnd, $days, $currency, $now): array {
                [$rows, $unavailable] = $this->source->all();
                $current = $this->emptyTotals();
                $previous = $this->emptyTotals();
                $daily = $previousDaily = array_fill(0, $days, 0);
                $dailyCounts = array_fill(0, $days, 0);
                $dailyOrders = array_fill(0, $days, []);
                $heatmap = array_fill(0, 7, array_fill(0, 24, ['count' => 0, 'units' => 0, 'orders' => []]));
                $completedHeatmap = $heatmap;
                $sources = $products = $statuses = $payments = $cities = [];
                $weekdays = array_fill(0, 7, ['count' => 0, 'units' => 0]);
                $customers = [];
                $currencies = [];
                foreach ($rows as $row) {
                    if (! $row['createdAt'] || $row['statusKey'] === 'checkout-draft') {
                        continue;
                    }
                    $created = CarbonImmutable::parse($row['createdAt'])->setTimezone('Europe/Kyiv');
                    $inCurrent = $created->betweenIncluded($start, $end);
                    $inPrevious = $created->betweenIncluded($previousStart, $previousEnd);
                    if (! $inCurrent && ! $inPrevious) {
                        continue;
                    }
                    if ($inCurrent && preg_match('/^[A-Z]{3}$/', $row['currency'])) {
                        $currencies[$row['currency']] = true;
                    }
                    if ($row['currency'] !== $currency) {
                        continue;
                    }
                    $counted = OrderStatuses::includedInValue($row['status']);
                    $units = $counted ? $this->units($row['total']) : 0;
                    $index = (int) round(($inCurrent ? $start : $previousStart)->diffInDays($created->startOfDay()));
                    if ($inPrevious) {
                        $this->addTotals($previous, $row, $counted, $units);
                        $previousDaily[min($index, $days - 1)] += $units;

                        continue;
                    }
                    $this->addTotals($current, $row, $counted, $units);
                    $daily[min($index, $days - 1)] += $units;
                    $dayIndex = min($index, $days - 1);
                    $dailyCounts[$dayIndex]++;
                    $cell = &$heatmap[$created->dayOfWeekIso - 1][$created->hour];
                    $cell['count']++;
                    $cell['units'] += $units;
                    if (count($cell['orders']) < 5) {
                        $cell['orders'][] = $this->preview($row);
                    }
                    unset($cell);
                    if ($row['statusKey'] === 'completed') {
                        $completedCell = &$completedHeatmap[$created->dayOfWeekIso - 1][$created->hour];
                        $completedCell['count']++;
                        $completedCell['units'] += $units;
                        if (count($completedCell['orders']) < 5) {
                            $completedCell['orders'][] = $this->preview($row);
                        }
                        unset($completedCell);
                    }
                    // Bounded, allowlisted previews only; no customer contacts or upstream metadata.
                    if (count($dailyOrders[$dayIndex]) < 5) {
                        $dailyOrders[$dayIndex][] = $this->preview($row);
                    }
                    $statuses[$row['statusKey']] ??= ['key' => $row['statusKey'], 'tone' => $row['statusTone'], 'count' => 0];
                    $statuses[$row['statusKey']]['count']++;
                    $sources[$row['source']] ??= ['source' => $row['source'], 'count' => 0, 'units' => 0, 'items' => 0];
                    $sources[$row['source']]['count']++;
                    if (! $counted) {
                        continue;
                    }
                    $sources[$row['source']]['units'] += $units;
                    $sources[$row['source']]['items'] += (int) $row['itemCount'];
                    $method = trim((string) $row['paymentMethod']) ?: '—';
                    $payments[$method] ??= ['method' => $method, 'count' => 0, 'units' => 0];
                    $payments[$method]['count']++;
                    $payments[$method]['units'] += $units;
                    $city = trim((string) $row['city']);
                    if ($city !== '') {
                        $key = mb_strtolower($city);
                        $cities[$key] ??= ['city' => $city, 'count' => 0, 'units' => 0];
                        $cities[$key]['count']++;
                        $cities[$key]['units'] += $units;
                    }
                    $weekdays[$created->dayOfWeekIso - 1]['count']++;
                    $weekdays[$created->dayOfWeekIso - 1]['units'] += $units;
                    foreach ($row['products'] as $line) {
                        $key = $line['sku'] !== '' ? 'sku:'.$line['sku'] : 'name:'.mb_strtolower($line['name']);
                        $products[$key] ??= ['name' => $line['name'], 'sku' => $line['sku'], 'quantity' => 0, 'orders' => 0, 'units' => 0];
                        $products[$key]['quantity'] += $line['quantity'];
                        $products[$key]['orders']++;
                        $products[$key]['units'] += $this->units((string) ($line['total'] ?? '0'));
                    }
                    // Share the directory identity policy; name-only fallback stays within the originating account.
                    $customer = CustomerIdentity::key($row);
                    if ($customer !== null) {
                        $customers[$customer] = ($customers[$customer] ?? 0) + 1;
                    }
                }
                $dates = [];
                for ($index = 0; $index < $days; $index++) {
                    $dates[] = ['date' => $start->addDays($index)->toDateString(), 'value' => $this->decimal($daily[$index]), 'previous' => $this->decimal($previousDaily[$index]),
                        'orderCount' => $dailyCounts[$index], 'orders' => $dailyOrders[$index]];
                }
                $money = fn (array $item): array => [...array_diff_key($item, ['units' => 0]), 'value' => $this->decimal($item['units'])];
                usort($statuses, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

                return [
                    'from' => $start->toIso8601String(), 'until' => $end->toIso8601String(), 'days' => $days,
                    'previousFrom' => $previousStart->toIso8601String(), 'previousUntil' => $previousEnd->toIso8601String(),
                    'timezone' => 'Europe/Kyiv', 'updatedAt' => $now->utc()->toIso8601String(),
                    'currency' => $currency, 'currencies' => array_keys($currencies) ?: [$currency],
                    'current' => $this->totals($current), 'previous' => $this->totals($previous),
                    'daily' => $dates,
                    'heatmap' => array_map(fn (array $week): array => array_map($money, $week), $heatmap),
                    'completedHeatmap' => array_map(fn (array $week): array => array_map($money, $week), $completedHeatmap),
                    'sources' => array_map($money, $this->top($sources, 'units', PHP_INT_MAX)),
                    'products' => array_map($money, $this->top($products, 'units')),
                    'statuses' => array_values($statuses),
                    'payments' => array_map($money, $this->top($payments, 'units')),
                    'cities' => array_map($money, $this->top($cities, 'units')),
                    'weekdays' => array_map(fn (array $day): array => ['count' => $day['count'], 'value' => $this->decimal($day['units'])], $weekdays),
                    'customers' => ['named' => count($customers), 'returning' => count(array_filter($customers, fn (int $orders): bool => $orders > 1))],
                    'unavailableSources' => $unavailable, 'snapshot' => $this->source->metadata(),
                ];
            });
    }

    /** Bounded order summaries shared by calendar days and weekday/hour groups. */
    private function preview(array $row): array
    {
        return [
            'number' => (string) $row['number'], 'source' => $row['source'],
            'statusKey' => $row['statusKey'], 'total' => $row['total'],
            'products' => array_map(fn (array $line): array => [
                'name' => $line['name'], 'quantity' => $line['quantity'],
            ], array_slice($row['products'], 0, 3)),
            'productCount' => count($row['products']),
        ];
    }

    /** @return array{orders: int, sales: int, units: int, items: int, paid: int, lost: int} */
    private function emptyTotals(): array
    {
        return ['orders' => 0, 'sales' => 0, 'units' => 0, 'items' => 0, 'paid' => 0, 'lost' => 0];
    }

    /** Every order counts in `orders`; only value-bearing stages add to sales, revenue and items sold. */
    private function addTotals(array &$totals, array $row, bool $counted, int $units): void
    {
        $totals['orders']++;
        $totals['lost'] += (int) in_array($row['statusKey'], self::LOST, true);
        if ($counted) {
            $totals['sales']++;
            $totals['units'] += $units;
            $totals['items'] += (int) $row['itemCount'];
            $totals['paid'] += (int) ($row['paymentStatus'] === 'paid');
        }
    }

    private function totals(array $totals): array
    {
        return ['orders' => $totals['orders'], 'sales' => $totals['sales'], 'value' => $this->decimal($totals['units']),
            'average' => $this->decimal($totals['sales'] ? intdiv($totals['units'], $totals['sales']) : 0),
            'items' => $totals['items'], 'paid' => $totals['paid'], 'lost' => $totals['lost']];
    }

    private function top(array $items, string $by, int $limit = self::TOP): array
    {
        $items = array_values($items);
        usort($items, fn (array $a, array $b): int => [$b[$by], $b['count'] ?? $b['quantity'] ?? 0] <=> [$a[$by], $a['count'] ?? $a['quantity'] ?? 0]);

        return array_slice($items, 0, $limit);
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
