<?php

namespace App;

/** Conservative review candidates only. Never hides rows, merges customers or subtracts money. */
class OrderDuplicates
{
    public static function annotate(array $rows): array
    {
        $groups = [];
        foreach ($rows as $index => $row) {
            $person = CustomerIdentity::key($row);
            if ($person === null || str_starts_with($person, 'name:') || empty($row['createdAt']) || empty($row['products'])) {
                continue;
            }
            $products = [];
            foreach ($row['products'] as $product) {
                if (empty($product['sku'])) {
                    continue 2;
                }
                $products[] = $product['sku'].':'.$product['quantity'];
            }
            sort($products);
            $key = hash('sha256', json_encode([$person, $row['currency'], number_format((float) $row['total'], 4, '.', ''), substr($row['createdAt'], 0, 10), $products]));
            $groups[$key][] = $index;
        }
        foreach ($groups as $key => $indices) {
            if (count(array_unique(array_map(fn (int $index): string => SourceIdentity::account($rows[$index]), $indices))) < 2) {
                continue;
            }
            foreach ($indices as $index) {
                $rows[$index]['duplicateCandidate'] = substr($key, 0, 16);
            }
        }

        return $rows;
    }
}
