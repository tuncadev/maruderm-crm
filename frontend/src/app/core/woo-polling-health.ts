export const WOO_HEALTH_PATH = '/api/v1/orders/sources/woocommerce/polling-health';
const WOO_HEALTH_OPTIONS = { cache: 'no-store', headers: { 'Cache-Control': 'no-store' } } as const;

const REASON_KEYS = {
  monitor_missing: 'monitorMissing', monitor_stale: 'monitorStale',
  worker_heartbeat_stale: 'workerStale', worker_heartbeat_missing: 'evidenceMissing',
  verified_success_stale: 'successStale', verified_success_missing: 'evidenceMissing',
  source_watermark_stale: 'sourceStale', source_watermark_missing: 'evidenceMissing',
  source_coverage_incomplete: 'coverageIncomplete', latest_outcome_unproven: 'outcomeUnproven',
  recorded_upstream_unavailable: 'recordedFailure', recorded_unclassified_failure: 'recordedFailure',
  recorded_authentication_rejected: 'authenticationRejected', recorded_rate_limited: 'rateLimited',
  recorded_malformed_contract: 'malformedContract', authentication_rejected: 'authenticationRejected',
  rate_limited: 'rateLimited', malformed_contract: 'malformedContract',
  upstream_unavailable: 'recordedFailure', unclassified_failure: 'recordedFailure',
  inconsistent_evidence: 'inconsistent', worker_disabled: 'workerDisabled',
} as const;

type Reason = typeof REASON_KEYS[keyof typeof REASON_KEYS];
export type WooHealthReading =
  | { kind: 'unavailable' }
  | { kind: 'stored'; state: 'unknown' | 'degraded' | 'disabled' | 'verified'; reasons: Reason[];
      checkedAt: string | null; lastAttemptAt: string | null; lastSuccessAt: string | null; sourceWatermarkAt: string | null };

function record(value: unknown): Record<string, unknown> | null {
  return typeof value === 'object' && value !== null && !Array.isArray(value) ? value as Record<string, unknown> : null;
}

function timestamp(value: unknown): string | null {
  return typeof value === 'string' && /^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/.test(value) && Number.isFinite(Date.parse(value)) ? value : null;
}

function normalize(value: unknown): WooHealthReading {
  const payload = record(value);
  const fields = record(payload?.['evidence']);
  const rawReasons = payload?.['reasons'];
  const state = payload?.['state'];
  if (payload?.['scope'] !== 'woocommerce_polling' || !fields || !Array.isArray(rawReasons)
      || (state !== 'unknown' && state !== 'degraded' && state !== 'disabled' && state !== 'healthy')) {
    return { kind: 'unavailable' };
  }
  const monitor = timestamp(fields['monitorObservedAt']);
  const checkedAt = timestamp(payload['checkedAt']);
  const lastAttemptAt = timestamp(fields['lastAttemptAt']);
  const lastSuccessAt = timestamp(fields['lastSuccessAt']);
  const sourceWatermarkAt = timestamp(fields['sourceWatermarkAt']);
  const reasons = new Set<Reason>(rawReasons.map(reason => typeof reason === 'string' && Object.hasOwn(REASON_KEYS, reason)
    ? REASON_KEYS[reason as keyof typeof REASON_KEYS] : 'inconsistent'));
  if (state !== 'disabled' && !monitor) reasons.add('monitorMissing');
  const verified = state === 'healthy' && reasons.size === 0 && checkedAt && monitor && lastAttemptAt
    && lastSuccessAt && sourceWatermarkAt && fields['latestOutcome'] === 'verified_success'
    && fields['sourceCoverageComplete'] === true && fields['recordedFailure'] === null;
  if (state === 'healthy' && !verified && reasons.size === 0) reasons.add('inconsistent');
  return { kind: 'stored', state: state === 'healthy' ? (verified ? 'verified' : 'unknown') : state,
    reasons: [...reasons], checkedAt, lastAttemptAt, lastSuccessAt, sourceWatermarkAt };
}

/** Uses a session-backed, same-origin GET only; never renders raw provider/status text. */
export async function loadWooPollingHealth(request: (path: string, options: typeof WOO_HEALTH_OPTIONS) => Promise<unknown>): Promise<WooHealthReading> {
  try {
    return normalize(await request(WOO_HEALTH_PATH, WOO_HEALTH_OPTIONS));
  } catch {
    return { kind: 'unavailable' };
  }
}
