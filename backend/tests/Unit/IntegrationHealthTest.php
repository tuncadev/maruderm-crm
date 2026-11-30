<?php

namespace Tests\Unit;

use App\IntegrationHealth;
use App\IntegrationHealthEvidence;
use App\IntegrationHealthOutcome;
use App\Models\CommerceSyncState;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IntegrationHealthTest extends TestCase
{
    public function test_health_requires_verified_outcome_monitor_heartbeat_and_committed_source_freshness(): void
    {
        $result = $this->classify();
        $this->assertSame('healthy', $result['state']);
        $this->assertSame([], $result['reasons']);
        $this->assertSame('2026-11-30T12:00:00Z', $result['checkedAt']);
        $this->assertSame('verified_success', $result['evidence']['latestOutcome']);
        $this->assertSame('2026-11-30T11:59:00Z', $result['evidence']['sourceWatermarkAt']);
    }

    public function test_positive_http_or_worker_activity_does_not_hide_a_stale_source(): void
    {
        $result = $this->classify(['sourceWatermarkAt' => new DateTimeImmutable('2026-11-30T11:54:59Z')]);
        $this->assertSame('degraded', $result['state']);
        $this->assertSame(['source_watermark_stale'], $result['reasons']);
        $unknown = $this->classify(['lastSuccessAt' => null, 'latestOutcome' => null]);
        $this->assertSame('unknown', $unknown['state']);
        $this->assertContains('verified_success_missing', $unknown['reasons']);
        $this->assertContains('latest_outcome_unproven', $unknown['reasons']);
    }

    public static function failureOutcomes(): array
    {
        return [
            [IntegrationHealthOutcome::AuthenticationRejected, 'authentication_rejected'],
            [IntegrationHealthOutcome::RateLimited, 'rate_limited'],
            [IntegrationHealthOutcome::MalformedContract, 'malformed_contract'],
            [IntegrationHealthOutcome::UpstreamUnavailable, 'upstream_unavailable'],
        ];
    }

    #[DataProvider('failureOutcomes')]
    public function test_latest_failure_not_masked_by_last_good_success(IntegrationHealthOutcome $outcome, string $reason): void
    {
        $result = $this->classify(['latestOutcome' => $outcome, 'lastAttemptAt' => new DateTimeImmutable('2026-11-30T11:59:45Z')]);
        $this->assertSame('degraded', $result['state']);
        $this->assertSame([$reason], $result['reasons']);
        $this->assertSame('2026-11-30T11:59:35Z', $result['evidence']['lastSuccessAt']);
    }

    public function test_missing_stale_or_disabled_monitoring_never_claims_current_health(): void
    {
        $missing = $this->classify(['monitorObservedAt' => null]);
        $this->assertSame(['monitor_missing'], $missing['reasons']);
        $this->assertSame('unknown', $missing['state']);
        $stale = $this->classify([
            'monitorObservedAt' => new DateTimeImmutable('2026-11-30T11:59:29Z'),
            'latestOutcome' => IntegrationHealthOutcome::RateLimited,
        ]);
        $this->assertSame('unknown', $stale['state']);
        $this->assertSame(['monitor_stale', 'rate_limited'], $stale['reasons']);
        $disabled = $this->classify(['enabled' => false]);
        $this->assertSame('disabled', $disabled['state']);
        $this->assertSame(['worker_disabled'], $disabled['reasons']);
    }

    public function test_stale_worker_incomplete_backfill_and_future_clock_are_not_healthy(): void
    {
        $stale = $this->classify(['workerHeartbeatAt' => new DateTimeImmutable('2026-11-30T11:57:59Z')]);
        $this->assertSame('degraded', $stale['state']);
        $this->assertSame(['worker_heartbeat_stale'], $stale['reasons']);
        $partial = $this->classify(['sourceCoverageComplete' => false]);
        $this->assertSame('unknown', $partial['state']);
        $this->assertSame(['source_coverage_incomplete'], $partial['reasons']);
        $future = $this->classify(['sourceWatermarkAt' => new DateTimeImmutable('2026-11-30T12:00:01Z')]);
        $this->assertSame('unknown', $future['state']);
        $this->assertSame(['inconsistent_evidence'], $future['reasons']);
    }

    public function test_thresholds_are_separate_and_boundaries_are_inclusive(): void
    {
        $result = $this->classify([
            'monitorObservedAt' => new DateTimeImmutable('2026-11-30T13:59:30+02:00'),
            'workerHeartbeatAt' => new DateTimeImmutable('2026-11-30T11:58:00Z'),
            'lastAttemptAt' => new DateTimeImmutable('2026-11-30T11:58:00Z'),
            'lastSuccessAt' => new DateTimeImmutable('2026-11-30T11:58:00Z'),
            'sourceWatermarkAt' => new DateTimeImmutable('2026-11-30T11:55:00Z'),
        ]);
        $this->assertSame('healthy', $result['state']);
        $this->assertSame('2026-11-30T11:59:30Z', $result['evidence']['monitorObservedAt']);
    }

    public function test_woo_compatibility_does_not_expose_raw_fields_or_overstate_a_partial_attempt(): void
    {
        $state = new CommerceSyncState([
            'scope' => 'private-scope', 'last_attempt_at' => '2026-11-30T11:59:32Z',
            'last_success_at' => '2026-11-30T11:59:35Z', 'watermark' => '2026-11-30T11:59:00Z',
            'backfill_complete' => true,
        ]);
        $watchAt = new DateTimeImmutable('2026-11-30T11:59:40Z');
        $classifier = new IntegrationHealth(30, 120, 120, 300);
        $result = fn () => $classifier->classify(
            IntegrationHealthEvidence::fromWooSyncState(true, $state, $watchAt),
            new DateTimeImmutable('2026-11-30T12:00:00Z'),
        );

        $this->assertSame('healthy', $result()['state']);
        // A later per-order reconciliation can fail within the same run after its polling watermark committed.
        $state->last_error = 'upstream_unavailable';
        $this->assertSame(['recorded_upstream_unavailable', 'latest_outcome_unproven'], $result()['reasons']);
        $this->assertNull($result()['evidence']['latestOutcome']);

        // Updating the attempt start for a newer running attempt does not attach the old marker to that attempt.
        $state->last_attempt_at = '2026-11-30T11:59:38Z';
        $running = $result();
        $this->assertSame('degraded', $running['state']);
        $this->assertSame('2026-11-30T11:59:38Z', $running['evidence']['lastAttemptAt']);
        $this->assertSame('2026-11-30T11:59:35Z', $running['evidence']['lastSuccessAt']);
        $this->assertNull($running['evidence']['latestOutcome']);
        $this->assertSame('upstream_unavailable', $running['evidence']['recordedFailure']);

        $state->last_error = 'fixture private response https://example.test/private?token=synthetic';
        $failed = $result();
        $this->assertSame(['recorded_unclassified_failure', 'latest_outcome_unproven'], $failed['reasons']);
        $json = json_encode($failed, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('token', $json);
        $this->assertStringNotContainsString('private-scope', $json);
        $this->assertStringNotContainsString('example.test', $json);

        $state->last_error = null;
        // Woo's database timestamps have second precision, so a tie cannot prove which attempt succeeded.
        $state->last_attempt_at = $state->last_success_at;
        $this->assertSame(['latest_outcome_unproven'], $result()['reasons']);
        $state->last_attempt_at = '2026-11-30T11:59:38Z';
        $partial = $result();
        $this->assertSame('unknown', $partial['state']);
        $this->assertSame(['latest_outcome_unproven'], $partial['reasons']);
    }

    private function classify(array $override = []): array
    {
        $input = [
            'enabled' => true,
            'monitorObservedAt' => new DateTimeImmutable('2026-11-30T11:59:45Z'),
            'workerHeartbeatAt' => new DateTimeImmutable('2026-11-30T11:59:30Z'),
            'lastAttemptAt' => new DateTimeImmutable('2026-11-30T11:59:30Z'),
            'latestOutcome' => IntegrationHealthOutcome::VerifiedSuccess,
            'lastSuccessAt' => new DateTimeImmutable('2026-11-30T11:59:35Z'),
            'sourceWatermarkAt' => new DateTimeImmutable('2026-11-30T11:59:00Z'),
            'sourceCoverageComplete' => true,
        ];

        return (new IntegrationHealth(30, 120, 120, 300))->classify(
            new IntegrationHealthEvidence(...array_replace($input, $override)),
            new DateTimeImmutable('2026-11-30T12:00:00Z'),
        );
    }
}
