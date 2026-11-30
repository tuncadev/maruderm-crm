<?php

namespace App;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class IntegrationHealth
{
    public function __construct(
        private int $maximumMonitorAge,
        private int $maximumHeartbeatAge,
        private int $maximumSuccessAge,
        private int $maximumWatermarkAge,
    ) {
        if (min($maximumMonitorAge, $maximumHeartbeatAge, $maximumSuccessAge, $maximumWatermarkAge) < 1) {
            throw new InvalidArgumentException('Integration freshness windows must be positive seconds.');
        }
    }

    /**
     * This receipt describes already persisted evidence. It does not schedule checks, call providers or trigger recovery.
     *
     * @return array{state: 'healthy'|'degraded'|'unknown'|'disabled', reasons: list<string>,
     *     checkedAt: string, evidence: array<string, string|bool|null>}
     */
    public function classify(IntegrationHealthEvidence $evidence, DateTimeImmutable $now): array
    {
        $timestamps = [
            'monitorObservedAt' => $evidence->monitorObservedAt,
            'workerHeartbeatAt' => $evidence->workerHeartbeatAt,
            'lastAttemptAt' => $evidence->lastAttemptAt,
            'lastSuccessAt' => $evidence->lastSuccessAt,
            'sourceWatermarkAt' => $evidence->sourceWatermarkAt,
        ];
        $receipt = [
            'checkedAt' => self::utc($now),
            'evidence' => [
                ...array_map(self::utc(...), $timestamps),
                'latestOutcome' => $evidence->latestOutcome?->value,
                'recordedFailure' => $evidence->recordedFailure?->value,
                'sourceCoverageComplete' => $evidence->sourceCoverageComplete,
            ],
        ];
        if (! $evidence->enabled) {
            return ['state' => 'disabled', 'reasons' => ['worker_disabled'], ...$receipt];
        }
        if (array_any($timestamps, static fn (?DateTimeImmutable $timestamp): bool => $timestamp !== null && $timestamp > $now)
            || ($evidence->lastSuccessAt !== null && $evidence->sourceWatermarkAt !== null && $evidence->sourceWatermarkAt > $evidence->lastSuccessAt)
            || ($evidence->latestOutcome !== null && $evidence->lastAttemptAt === null)
            || $evidence->recordedFailure === IntegrationHealthOutcome::VerifiedSuccess
            || ($evidence->latestOutcome === IntegrationHealthOutcome::VerifiedSuccess
                && ($evidence->lastSuccessAt === null || $evidence->lastSuccessAt < $evidence->lastAttemptAt))) {
            return ['state' => 'unknown', 'reasons' => ['inconsistent_evidence'], ...$receipt];
        }

        $monitor = self::freshness($evidence->monitorObservedAt, $now, $this->maximumMonitorAge, 'monitor');
        $heartbeat = self::freshness($evidence->workerHeartbeatAt, $now, $this->maximumHeartbeatAge, 'worker_heartbeat');
        $success = self::freshness($evidence->lastSuccessAt, $now, $this->maximumSuccessAge, 'verified_success');
        $source = self::freshness($evidence->sourceWatermarkAt, $now, $this->maximumWatermarkAge, 'source_watermark');
        $failure = $evidence->latestOutcome !== null && $evidence->latestOutcome !== IntegrationHealthOutcome::VerifiedSuccess;
        $reasons = array_values(array_filter([
            $monitor, $failure ? $evidence->latestOutcome->value : null,
            $evidence->recordedFailure !== null ? 'recorded_'.$evidence->recordedFailure->value : null,
            $heartbeat, $success, $source,
            $evidence->sourceCoverageComplete ? null : 'source_coverage_incomplete',
            $evidence->latestOutcome === null ? 'latest_outcome_unproven' : null,
        ]));
        $state = match (true) {
            $monitor !== null => 'unknown',
            $failure || $evidence->recordedFailure !== null || in_array('worker_heartbeat_stale', $reasons, true)
                || in_array('verified_success_stale', $reasons, true)
                || in_array('source_watermark_stale', $reasons, true) => 'degraded',
            $reasons !== [] => 'unknown',
            default => 'healthy',
        };

        return ['state' => $state, 'reasons' => $reasons, ...$receipt];
    }

    private static function freshness(?DateTimeImmutable $at, DateTimeImmutable $now, int $maximumAge, string $name): ?string
    {
        if ($at === null) {
            return $name.'_missing';
        }

        return $now->getTimestamp() - $at->getTimestamp() > $maximumAge ? $name.'_stale' : null;
    }

    private static function utc(?DateTimeImmutable $at): ?string
    {
        return $at?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
