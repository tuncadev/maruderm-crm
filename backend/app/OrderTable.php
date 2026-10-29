<?php

namespace App;

class OrderTable
{
    public const COLUMNS = ['number', 'customer', 'status', 'paymentMethod', 'shippingMethods', 'paymentStatus', 'source', 'itemCount', 'total', 'createdAt'];

    public function __construct(private WooCommerceOrders $orders) {}

    public function listing(array $filters): array
    {
        $rows = $this->orders->tableRows($filters['search'] ?? '');
        $statuses = OrderStatuses::options($rows);
        $rows = array_values(array_filter($rows, function (array $row) use ($filters): bool {
            if (! empty($filters['statuses']) && ! in_array($row['status'], $filters['statuses'], true)) {
                return false;
            }
            foreach ($filters['columns'] ?? [] as $column => $query) {
                $value = $row[$column];
                $value = is_array($value) ? implode(', ', $value) : (string) $value;
                $matches = in_array($column, ['status', 'paymentStatus', 'source'], true)
                    ? $value === $query : mb_stripos($value, $query ?? '') !== false;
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

            return ($comparison ?: $a['id'] <=> $b['id']) * $direction;
        });
        $size = (int) ($filters['per_page'] ?? 10);
        $total = count($rows);
        $last = max(1, (int) ceil($total / $size));
        $page = min((int) ($filters['page'] ?? 1), $last);

        return [
            'orders' => array_slice($rows, ($page - 1) * $size, $size), 'statuses' => $statuses,
            'page' => $page, 'perPage' => $size, 'total' => $total, 'lastPage' => $last,
        ];
    }
}
