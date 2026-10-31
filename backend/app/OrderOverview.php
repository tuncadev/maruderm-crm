<?php

namespace App;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

class OrderOverview
{
    public function __construct(private WooCommerceOrders $orders, private PromOrders $prom, private RozetkaOrders $rozetka) {}

    public function get(string $period, ?string $from = null, ?string $to = null): array
    {
        $now = CarbonImmutable::now('Europe/Kyiv');
        // The periods are rolling windows that match their labels: 7 days and 30 days, today included.
        $start = $now->startOfDay()->subDays($period === 'month' ? 29 : 6);
        $end = $now;
        if ($period === 'custom') {
            $start = CarbonImmutable::parse($from, 'Europe/Kyiv')->startOfDay();
            $end = CarbonImmutable::parse($to, 'Europe/Kyiv')->endOfDay()->min($now);
        }
        $identity = hash('sha256', (string) config('services.woocommerce.url').(string) config('services.woocommerce.key').'|'.$this->prom->identity().'|'.$this->rozetka->identity());

        return Cache::remember('order-overview.'.$identity.'.'.$period.'.'.$start->toDateString().'.'.$end->toDateString(), 30, function () use ($period, $start, $end, $now): array {
            $dates = [];
            for ($day = $start; $day->lte($end); $day = $day->addDay()) {
                $dates[$day->toDateString()] = 0;
            }
            $rows = $this->orders->overviewRows($start->utc()->toIso8601String(), $end->utc()->toIso8601String());
            $unavailable = [];
            try {
                $rows = [...$rows, ...$this->prom->overviewRows($start, $end)];
            } catch (Throwable) {
                $unavailable[] = 'prom';
            }
            try {
                $rows = [...$rows, ...$this->rozetka->overviewRows($start, $end)];
            } catch (Throwable) {
                $unavailable[] = 'rozetka';
            }
            $groups = [];
            foreach ($rows as $row) {
                if (empty($row['date_created_gmt'])) {
                    throw new RuntimeException('Missing order date.');
                }
                $created = CarbonImmutable::parse($row['date_created_gmt'].'Z')->setTimezone('Europe/Kyiv');
                if ($created->lt($start) || $created->gt($end) || OrderStatuses::describe((string) ($row['status'] ?? ''))['key'] === 'checkout-draft') {
                    continue;
                }
                $currency = (string) ($row['currency'] ?? '');
                if (! preg_match('/^[A-Z]{3}$/', $currency)) {
                    throw new RuntimeException('Invalid overview currency.');
                }
                $groups[$currency] ??= ['currency' => $currency, 'orderCount' => 0, 'valueUnits' => 0,
                    'valueCount' => 0, 'paidCount' => 0, 'awaitingPayment' => 0, 'readyToShip' => 0, 'failed' => 0,
                    'daily' => $dates, 'statuses' => []];
                $group = &$groups[$currency];
                $status = OrderStatuses::describe((string) ($row['status'] ?? ''));
                $group['orderCount']++;
                $group['statuses'][$status['key']] ??= ['key' => $status['key'], 'tone' => $status['tone'], 'count' => 0];
                $group['statuses'][$status['key']]['count']++;
                $paid = ! empty($row['date_paid_gmt']) || ! empty($row['paid']) || $status['key'] === 'paid';
                if (OrderStatuses::includedInValue($row['status'] ?? '')) {
                    $units = $this->units((string) ($row['total'] ?? '0'));
                    $group['valueUnits'] += $units;
                    $group['valueCount']++;
                    $group['paidCount'] += (int) $paid;
                    $group['daily'][$created->toDateString()] += $units;
                }
                if (! $paid && in_array($status['key'], ['new', 'pending', 'on-hold', 'awaiting-prepayment'], true)) {
                    $group['awaitingPayment']++;
                }
                $group['readyToShip'] += (int) ($status['key'] === 'ready-to-send');
                $group['failed'] += (int) ($status['key'] === 'failed');
                unset($group);
            }
            ksort($groups);
            foreach ($groups as &$group) {
                $group['orderValue'] = $this->decimal($group['valueUnits']);
                $group['averageValue'] = $this->decimal($group['valueCount'] ? intdiv($group['valueUnits'], $group['valueCount']) : 0);
                $group['daily'] = array_map(fn ($date, $units) => ['date' => $date, 'value' => $this->decimal($units)], array_keys($group['daily']), array_values($group['daily']));
                $group['statuses'] = array_values($group['statuses']);
                usort($group['statuses'], fn ($a, $b) => $b['count'] <=> $a['count']);
                unset($group['valueUnits'], $group['valueCount']);
            }
            unset($group);

            return ['period' => $period, 'timezone' => 'Europe/Kyiv', 'from' => $start->toIso8601String(),
                'until' => $end->toIso8601String(), 'updatedAt' => $now->utc()->toIso8601String(), 'groups' => array_values($groups),
                'unavailableSources' => $unavailable];
        });
    }

    private function units(string $amount): int
    {
        if (! preg_match('/^(-?)(\d{1,10})(?:\.(\d{1,4}))?$/', $amount, $parts)) {
            throw new RuntimeException('Invalid order amount.');
        }

        return ((int) $parts[2] * 10000 + (int) str_pad($parts[3] ?? '', 4, '0')) * ($parts[1] === '-' ? -1 : 1);
    }

    private function decimal(int $units): string
    {
        return ($units < 0 ? '-' : '').intdiv(abs($units), 10000).'.'.str_pad((string) (abs($units) % 10000), 4, '0', STR_PAD_LEFT);
    }
}
