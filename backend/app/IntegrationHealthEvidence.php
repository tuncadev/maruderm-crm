<?php

namespace App;

use App\Models\CommerceSyncState;
use DateTimeImmutable;

/** Fixed internal facts only; raw responses, endpoints, account IDs and exception text are not accepted. */
final readonly class IntegrationHealthEvidence
{
    public function __construct(
        public bool $enabled,
        public ?DateTimeImmutable $monitorObservedAt = null,
        public ?DateTimeImmutable $workerHeartbeatAt = null,
        public ?DateTimeImmutable $lastAttemptAt = null,
        public ?IntegrationHealthOutcome $latestOutcome = null,
        public ?DateTimeImmutable $lastSuccessAt = null,
        public ?DateTimeImmutable $sourceWatermarkAt = null,
        public bool $sourceCoverageComplete = false,
        public ?IntegrationHealthOutcome $recordedFailure = null,
    ) {}

    /** Woo polling state only. The observer timestamp is independent; webhook delivery success is not inferred. */
    public static function fromWooSyncState(bool $enabled, ?CommerceSyncState $state, ?DateTimeImmutable $monitorObservedAt): self
    {
        $attempt = $state?->last_attempt_at;
        $success = $state?->last_success_at;
        $error = $state?->last_error;
        $failure = match ($error) {
            null => null,
            'upstream_unavailable' => IntegrationHealthOutcome::UpstreamUnavailable,
            default => IntegrationHealthOutcome::UnclassifiedFailure,
        };
        // Woo's persisted error has no attempt ID or failure timestamp. A newer run may have started since it was recorded.
        $outcome = $failure === null && $attempt !== null && $success !== null && $success > $attempt
            ? IntegrationHealthOutcome::VerifiedSuccess : null;

        return new self(
            enabled: $enabled, monitorObservedAt: $monitorObservedAt, workerHeartbeatAt: $attempt,
            lastAttemptAt: $attempt, latestOutcome: $outcome, lastSuccessAt: $success,
            sourceWatermarkAt: $state?->watermark, sourceCoverageComplete: (bool) $state?->backfill_complete,
            recordedFailure: $failure,
        );
    }
}
