<?php

namespace App;

use Carbon\CarbonImmutable;
use RuntimeException;
use Throwable;

/** Shared helpers for marketplace order readers: search, overview rows and value parsing. */
class MarketplaceRows
{
    public static function search(array $rows, string $search): array
    {
        $search = trim($search);

        return $search === '' ? $rows : array_values(array_filter($rows, fn (array $row): bool => mb_stripos(implode(' ', [
            $row['number'], $row['customer'], (string) $row['trackingNumber'], ...array_column($row['products'], 'name'), ...array_column($row['products'], 'sku'),
        ]), $search) !== false));
    }

    /** Table rows reshaped like the WooCommerce overview fields, limited to the period. */
    public static function overview(array $rows, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $result = [];
        foreach ($rows as $row) {
            $created = CarbonImmutable::parse($row['createdAt']);
            if ($created->lt($start) || $created->gt($end)) {
                continue;
            }
            $paid = $row['paymentStatus'] === 'paid';
            $result[] = ['status' => $row['status'], 'currency' => $row['currency'], 'total' => $row['total'],
                'date_created_gmt' => $created->utc()->format('Y-m-d\TH:i:s'),
                'date_paid_gmt' => $paid ? $created->utc()->format('Y-m-d\TH:i:s') : null, 'paid' => $paid];
        }

        return $result;
    }

    /** Display text from an API value: a scalar, or a nested object's name/title/description; anything else is empty. */
    public static function text(mixed $value): string
    {
        if (is_array($value)) {
            $value = $value['name'] ?? $value['title'] ?? $value['description'] ?? $value['value'] ?? null;
        }

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** ISO dates; values without an offset are Kyiv time. */
    public static function date(mixed $value): string
    {
        if (! is_string($value) || trim($value) === '') {
            throw new RuntimeException('Invalid marketplace date.');
        }
        try {
            return CarbonImmutable::parse($value, 'Europe/Kyiv')->utc()->toIso8601String();
        } catch (Throwable) {
            throw new RuntimeException('Invalid marketplace date.');
        }
    }

    public static function decimal(mixed $value): string
    {
        if (! is_numeric($value) || (float) $value < 0) {
            throw new RuntimeException('Invalid marketplace amount.');
        }

        return number_format((float) $value, 2, '.', '');
    }

    public static function quantity(mixed $value): int|float
    {
        if (! is_numeric($value) || (float) $value < 0 || ! is_finite((float) $value)) {
            throw new RuntimeException('Invalid marketplace quantity.');
        }

        return $value + 0;
    }
}
