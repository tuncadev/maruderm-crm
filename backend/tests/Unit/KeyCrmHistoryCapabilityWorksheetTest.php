<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Fixtures\SyntheticHistoryCapabilityWorksheet as Worksheet;

class KeyCrmHistoryCapabilityWorksheetTest extends TestCase
{
    public function test_blank_worksheet_and_missing_required_scope_never_pass(): void
    {
        $blank = Worksheet::blank(['alpha', 'beta']);
        $this->assertCount(32, Worksheet::blockers(['alpha', 'beta'], $blank));
        $this->assertSame(['missing_scope'], Worksheet::blockers([], []));
        $this->assertContains('beta/attachments/missing', Worksheet::blockers(['alpha', 'beta'], array_values(array_filter(
            $blank, static fn (array $row): bool => $row['account'] !== 'beta' || $row['family'] !== 'attachments',
        ))));
    }

    public function test_every_synthetic_required_family_can_pass_only_with_coverage_and_independent_controls(): void
    {
        [$rows, $catalog] = $this->verifiedFixture();
        $this->assertSame([], Worksheet::blockers(['alpha'], $rows, $catalog));
        $this->assertCount(16, Worksheet::blockers(['alpha'], $rows));
        $catalog['ctrl-orders']['account'] = 'beta';
        $this->assertSame(['alpha/orders/independent_control_required'], Worksheet::blockers(['alpha'], $rows, $catalog));
    }

    public function test_duplicate_same_observer_mismatched_count_and_amounts_block(): void
    {
        [$rows, $catalog] = $this->verifiedFixture();
        $index = array_search('orders', Worksheet::REQUIRED, true);
        $rows[$index]['control']['observer'] = 'coverage-fixture';
        $rows[$index]['control']['count'] = 2;
        $rows[$index]['control']['money'][] = ['currency' => 'UAH', 'provider' => 'cash-fixture', 'type' => 'orders', 'scale' => 2, 'minor' => 500];
        $rows[] = $rows[$index];

        $this->assertSame([
            'alpha/orders/currency_controls_required', 'alpha/orders/duplicate', 'alpha/orders/independent_control_required',
        ], Worksheet::blockers(['alpha'], $rows, $catalog));
    }

    public function test_recent_only_and_metadata_only_attachments_remain_blocked(): void
    {
        [$rows, $catalog] = $this->verifiedFixture();
        $index = array_search('attachments', Worksheet::REQUIRED, true);
        $rows[$index]['lifetime_start_verified'] = false;
        $rows[$index]['coverage']['original_bytes_verified'] = false;
        $catalog['export-attachments']['lifetime_start_verified'] = false;
        $catalog['export-attachments']['original_bytes_verified'] = false;
        $this->assertSame([
            'alpha/attachments/attachment_bytes_required', 'alpha/attachments/lifetime_coverage_required',
        ], Worksheet::blockers(['alpha'], $rows, $catalog));
    }

    private function verifiedFixture(): array
    {
        $rows = Worksheet::blank(['alpha']);
        $catalog = [];
        foreach ($rows as &$row) {
            $family = $row['family'];
            $row = [...$row, 'status' => 'verified', 'ends_at' => '2026-11-30', 'oldest_at' => '2017-01-01', 'lifetime_start_verified' => true];
            $row['coverage'] = ['ref' => 'export-'.$family, 'method' => 'sealed_export', 'observer' => 'coverage-fixture', 'count' => 1,
                'archive_states_verified' => true, 'original_bytes_verified' => true];
            $row['control'] = ['ref' => 'ctrl-'.$family, 'method' => 'source_statistics', 'observer' => 'control-fixture', 'count' => 1,
                'money' => [['currency' => 'UAH', 'provider' => 'cash-fixture', 'type' => $family, 'scale' => 2, 'minor' => 500]]];
            $scope = ['account' => 'alpha', 'family' => $family, 'ends_at' => $row['ends_at']];
            $catalog['export-'.$family] = [...$scope, ...$row['coverage'], 'kind' => 'coverage',
                'oldest_at' => $row['oldest_at'], 'lifetime_start_verified' => true];
            $catalog['ctrl-'.$family] = [...$scope, ...$row['control'], 'kind' => 'control'];
        }
        unset($row);

        return [$rows, $catalog];
    }
}
