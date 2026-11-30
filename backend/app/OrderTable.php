<?php

namespace App;

class OrderTable
{
    /** Exact-match columns; a filter may list several values separated by commas (toggle chips). */
    private const CHOICES = ['status', 'paymentStatus', 'source', 'carrier', 'deliveryStatus', 'fiscal'];

    public const COLUMNS = ['number', 'customer', 'status', 'paymentMethod', 'shippingMethods', 'paymentStatus', 'source', 'carrier', 'deliveryStatus', 'fiscal', 'itemCount', 'total', 'createdAt'];

    public function __construct(private OrderSources $sources, private OrderFiscalisation $fiscalisation) {}

    /** WooCommerce stays required; an unreachable marketplace is reported in unavailableSources instead of hiding the store. */
    public function listing(array $filters): array
    {
        [$rows, $unavailable] = $this->sources->tableRows($filters['search'] ?? '');

        $fiscal = $this->fiscalisation->annotate($rows);

        $complete = ! array_any($fiscal, fn (array $row): bool => ($row['fiscalComplete'] ?? null) === false);

        return [
            ...$this->listingRows($fiscal, $filters),
            'unavailableSources' => $unavailable,
            'snapshot' => $this->sources->metadata(),
            'fiscalComplete' => $complete,
            'fiscalisation' => ! $complete || array_any($fiscal, fn (array $row): bool => $row['fiscal'] !== null) || $this->fiscalisation->configured(),
        ];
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
                $value = $row[$column] ?? '';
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
        $query = mb_strtolower(ltrim(trim($filters['search'] ?? ''), '#'));
        usort($rows, function (array $a, array $b) use ($sort, $direction, $query): int {
            if ($sort === 'relevance') {
                $rank = function (array $row) use ($query): int {
                    $number = mb_strtolower((string) $row['number']);

                    return $number === $query ? 0 : (str_starts_with($number, $query) ? 1 : (str_contains($number, $query) ? 2 : 3));
                };

                return ($rank($a) <=> $rank($b))
                    ?: strnatcasecmp((string) $b['createdAt'], (string) $a['createdAt'])
                    ?: [$a['source'], $a['id']] <=> [$b['source'], $b['id']];
            }
            $left = is_array($a[$sort] ?? null) ? implode(', ', $a[$sort]) : ($a[$sort] ?? '');
            $right = is_array($b[$sort] ?? null) ? implode(', ', $b[$sort]) : ($b[$sort] ?? '');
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
        $counts = ['statusKey' => [], 'source' => [], 'carrier' => [], 'paymentStatus' => [], 'fiscal' => []];
        foreach ($rows as $row) {
            foreach (array_keys($counts) as $column) {
                $key = (string) ($row[$column] ?? '');
                $counts[$column][$key] = ($counts[$column][$key] ?? 0) + 1;
            }
        }

        return $counts;
    }
}
