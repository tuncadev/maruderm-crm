<?php

namespace Tests\Fixtures;

/** Test-only worksheet shape and readiness rules; no proof verification, provider IO or cutover control. */
final class SyntheticHistoryCapabilityWorksheet
{
    public const REQUIRED = [
        'orders', 'buyers', 'catalog', 'inventory_movements', 'payments', 'refunds', 'shipments',
        'carrier_events', 'fiscal_receipts', 'custom_fields', 'notes', 'tags', 'audit_events',
        'messages', 'attachments', 'lifecycle',
    ];

    /** The required scope is provided separately from the worksheet so deleting a row cannot waive a requirement. */
    public static function blank(array $accounts): array
    {
        $rows = [];
        foreach ($accounts as $account) {
            foreach (self::REQUIRED as $family) {
                $rows[] = [
                    'account' => $account, 'family' => $family, 'status' => 'unverified',
                    'ends_at' => null, 'oldest_at' => null, 'lifetime_start_verified' => false,
                    'owner' => null, 'recovery' => null,
                    'coverage' => ['ref' => null, 'method' => null, 'observer' => null, 'count' => null, 'archive_states_verified' => false, 'original_bytes_verified' => false],
                    'control' => ['ref' => null, 'method' => null, 'observer' => null, 'count' => null, 'money' => []],
                ];
            }
        }

        return $rows;
    }

    /** Scoped metadata only. A passing synthetic result is not attestation that a real evidence reference is valid. */
    public static function blockers(array $requiredAccounts, array $rows, array $evidenceCatalog = []): array
    {
        $expected = [];
        foreach (self::blank($requiredAccounts) as $definition) {
            $expected[$definition['account']][$definition['family']] = true;
        }
        if ($expected === []) {
            return ['missing_scope'];
        }
        $seen = $issues = [];
        foreach ($rows as $entry) {
            if (! is_array($entry)) {
                $issues[] = 'unexpected_scope';

                continue;
            }
            $account = $entry['account'] ?? '';
            $family = $entry['family'] ?? '';
            if (! is_string($account) || ! is_string($family) || ! isset($expected[$account][$family])) {
                $issues[] = 'unexpected_scope';

                continue;
            }
            $scope = $account.'/'.$family;
            if (isset($seen[$scope])) {
                $issues[] = $scope.'/duplicate';

                continue;
            }
            $seen[$scope] = true;
            if (($entry['status'] ?? null) !== 'verified') {
                $issues[] = $scope.'/coverage_unresolved';

                continue;
            }

            $coverage = $entry['coverage'] ?? [];
            $control = $entry['control'] ?? [];
            if (! is_array($coverage) || ! is_array($control)) {
                $issues[] = $scope.'/independent_control_required';

                continue;
            }
            $observedCount = $coverage['count'] ?? null;
            $controlCount = $control['count'] ?? null;
            if (! self::referenceValid($coverage['ref'] ?? null) || ! self::referenceValid($control['ref'] ?? null)
                || strcasecmp($coverage['ref'], $control['ref']) === 0
                || ! in_array($coverage['method'] ?? null, ['sealed_export', 'authorized_recovery'], true)
                || ! in_array($control['method'] ?? null, ['source_statistics', 'provider_ledger', 'source_inventory'], true)
                || ! self::referenceValid($coverage['observer'] ?? null) || ! self::referenceValid($control['observer'] ?? null)
                || strcasecmp($coverage['observer'], $control['observer']) === 0
                || ! is_int($observedCount) || ! is_int($controlCount) || $observedCount < 0 || $controlCount !== $observedCount
                || ! self::evidenceMatches($evidenceCatalog, $coverage, $entry, 'coverage')
                || ! self::evidenceMatches($evidenceCatalog, $control, $entry, 'control')) {
                $issues[] = $scope.'/independent_control_required';
            }
            $oldest = $entry['oldest_at'] ?? null;
            $end = $entry['ends_at'] ?? null;
            if (($entry['lifetime_start_verified'] ?? false) !== true || ! self::dateValid($end)
                || ($observedCount === 0 ? $oldest !== null : (! self::dateValid($oldest) || $oldest > $end))
                || ($coverage['archive_states_verified'] ?? false) !== true) {
                $issues[] = $scope.'/lifetime_coverage_required';
            }
            if ($family === 'attachments' && ($coverage['original_bytes_verified'] ?? false) !== true) {
                $issues[] = $scope.'/attachment_bytes_required';
            }
            if (in_array($family, ['orders', 'payments', 'refunds', 'fiscal_receipts'], true) && is_int($controlCount) && $controlCount > 0
                && ! self::moneyValid($control['money'] ?? null)) {
                $issues[] = $scope.'/currency_controls_required';
            }
        }

        foreach ($expected as $account => $families) {
            foreach ($families as $family => $_) {
                if (! isset($seen[$account.'/'.$family])) {
                    $issues[] = $account.'/'.$family.'/missing';
                }
            }
        }
        sort($issues, SORT_STRING);

        return array_values(array_unique($issues));
    }

    private static function evidenceMatches(array $catalog, array $pointer, array $row, string $kind): bool
    {
        $evidence = $catalog[$pointer['ref']] ?? null;

        return is_array($evidence)
            && ($evidence['kind'] ?? null) === $kind
            && ($evidence['account'] ?? null) === $row['account']
            && ($evidence['family'] ?? null) === $row['family']
            && ($evidence['ends_at'] ?? null) === ($row['ends_at'] ?? null)
            && ($evidence['method'] ?? null) === $pointer['method']
            && ($evidence['observer'] ?? null) === $pointer['observer']
            && ($evidence['count'] ?? null) === $pointer['count']
            && ($kind === 'coverage'
                ? ($evidence['oldest_at'] ?? null) === ($row['oldest_at'] ?? null)
                    && ($evidence['lifetime_start_verified'] ?? false) === ($row['lifetime_start_verified'] ?? false)
                    && ($evidence['archive_states_verified'] ?? false) === ($pointer['archive_states_verified'] ?? false)
                    && ($evidence['original_bytes_verified'] ?? false) === ($pointer['original_bytes_verified'] ?? false)
                : ($evidence['money'] ?? []) === ($pointer['money'] ?? []));
    }

    private static function referenceValid(mixed $reference): bool
    {
        return is_string($reference) && preg_match('/\A[a-z0-9][a-z0-9_-]{2,80}\z/i', $reference) === 1;
    }

    private static function dateValid(mixed $value): bool
    {
        if (! is_string($value) || ! preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $date)) {
            return false;
        }

        return checkdate((int) $date[2], (int) $date[3], (int) $date[1]);
    }

    private static function moneyValid(mixed $values): bool
    {
        if (! is_array($values) || $values === []) {
            return false;
        }
        $keys = [];
        foreach ($values as $bucket) {
            if (! is_array($bucket) || ! is_string($bucket['currency'] ?? null)
                || ! preg_match('/\A[A-Z]{3}\z/', $bucket['currency'])
                || ! self::referenceValid($bucket['provider'] ?? null) || ! self::referenceValid($bucket['type'] ?? null)
                || ! is_int($bucket['scale'] ?? null) || $bucket['scale'] < 0 || $bucket['scale'] > 4
                || ! is_int($bucket['minor'] ?? null)) {
                return false;
            }
            $key = [$bucket['provider'], $bucket['type'], $bucket['currency']];
            if (in_array($key, $keys, true)) {
                return false;
            }
            $keys[] = $key;
        }

        return true;
    }
}
