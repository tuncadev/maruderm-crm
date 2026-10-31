<?php

namespace App;

use Throwable;

class OrderTable
{
    /** Exact-match columns; a filter may list several values separated by commas (toggle chips). */
    private const CHOICES = ['status', 'paymentStatus', 'source', 'carrier', 'deliveryStatus'];

    public const COLUMNS = ['number', 'customer', 'status', 'paymentMethod', 'shippingMethods', 'paymentStatus', 'source', 'carrier', 'deliveryStatus', 'itemCount', 'total', 'createdAt'];

    public function __construct(private WooCommerceOrders $orders, private PromOrders $prom, private RozetkaOrders $rozetka) {}

    /** WooCommerce stays required; an unreachable marketplace is reported in unavailableSources instead of hiding the store. */
    public function listing(array $filters): array
    {
        $rows = $this->orders->tableRows($filters['search'] ?? '');
        $unavailable = [];
        try {
            $rows = [...$rows, ...$this->prom->tableRows($filters['search'] ?? '')];
        } catch (Throwable) {
            $unavailable[] = 'prom';
        }
        try {
            $rows = [...$rows, ...$this->rozetka->tableRows($filters['search'] ?? '')];
        } catch (Throwable) {
            $unavailable[] = 'rozetka';
        }

        return [...$this->listingRows($rows, $filters), 'unavailableSources' => $unavailable];
    }

    public function listingRows(array $rows, array $filters): array
    {
        $statuses = OrderStatuses::options($rows);
        $counts = $this->counts($rows);
        $rows = array_values(array_filter($rows, function (array $row) use ($filters): bool {
            if (! empty($filters['statuses']) && ! in_array($row['status'], $filters['statuses'], true)) {
                return false;
            }
            foreach ($filters['columns'] ?? [] as $column => $query) {
                $value = $row[$column];
                $value = is_array($value) ? implode(', ', $value) : (string) $value;
                $matches = in_array($column, self::CHOICES, true)
                    ? in_array($value, explode(',', (string) $query), true) : mb_stripos($value, $query ?? '') !== false;
                if ($query !== null && $query !== '' && ! $matches) {
                    return false;
                }
            }

            return true;
        }));
        $sort = $filters['sort'] ?? 'createdAt';
        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 1 : -1;
        usort($rows, function (array $a, array $b) use ($sort, $direction): int {
            $left = is_array($a[$sort]) ? implode(', ', $a[$sort]) : $a[$sort];
            $right = is_array($b[$sort]) ? implode(', ', $b[$sort]) : $b[$sort];
            $comparison = in_array($sort, ['itemCount', 'total'], true)
                ? (float) $left <=> (float) $right
                : strnatcasecmp((string) $left, (string) $right);

            return ($comparison ?: [$a['source'], $a['id']] <=> [$b['source'], $b['id']]) * $direction;
        });
        $size = (int) ($filters['per_page'] ?? 10);
        $total = count($rows);
        $last = max(1, (int) ceil($total / $size));
        $page = min((int) ($filters['page'] ?? 1), $last);

        return [
            // Customer contacts feed the Customers directory only; the order list shows them in each order's details.
            'orders' => array_map(fn (array $row): array => array_diff_key($row, ['contact' => true]), array_slice($rows, ($page - 1) * $size, $size)), 'statuses' => $statuses, 'counts' => $counts,
            'page' => $page, 'perPage' => $size, 'total' => $total, 'lastPage' => $last,
        ];
    }

    /** Orders per stage, source, carrier and payment state among the search results, shown on the filter chips. */
    private function counts(array $rows): array
    {
        $counts = ['statusKey' => [], 'source' => [], 'carrier' => [], 'paymentStatus' => []];
        foreach ($rows as $row) {
            foreach (array_keys($counts) as $column) {
                $key = (string) ($row[$column] ?? '');
                $counts[$column][$key] = ($counts[$column][$key] ?? 0) + 1;
            }
        }

        return $counts;
    }
}
