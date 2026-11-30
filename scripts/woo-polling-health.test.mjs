import assert from 'node:assert/strict';
import test from 'node:test';
import { loadWooPollingHealth, WOO_HEALTH_PATH } from '../frontend/src/app/core/woo-polling-health.ts';

const receipt = {
  scope: 'woocommerce_polling',
  checkedAt: '2026-11-30T12:00:00Z',
  state: 'unknown',
  reasons: ['monitor_missing', 'source_watermark_stale', 'recorded_unclassified_failure', 'latest_outcome_unproven'],
  evidence: {
    monitorObservedAt: null, lastAttemptAt: '2026-11-30T11:59:32Z', lastSuccessAt: '2026-11-30T11:51:35Z',
    sourceWatermarkAt: '2026-11-30T11:50:00Z', recordedFailure: 'unclassified_failure',
    latestOutcome: null, sourceCoverageComplete: true,
  },
};

test('makes only the authorized no-store endpoint request and preserves monitor gap, stale evidence and recorded failure', async () => {
  const calls = [];
  const result = await loadWooPollingHealth(async (...args) => { calls.push(args); return receipt; });
  assert.deepEqual(calls, [[WOO_HEALTH_PATH, { cache: 'no-store', headers: { 'Cache-Control': 'no-store' } }]]);
  assert.deepEqual(result, { kind: 'stored', state: 'unknown',
    reasons: ['monitorMissing', 'sourceStale', 'recordedFailure', 'outcomeUnproven'],
    checkedAt: receipt.checkedAt, lastAttemptAt: receipt.evidence.lastAttemptAt,
    lastSuccessAt: receipt.evidence.lastSuccessAt, sourceWatermarkAt: receipt.evidence.sourceWatermarkAt });
});

test('does not show healthy from HTTP data missing independent monitoring', async () => {
  const result = await loadWooPollingHealth(async () => ({
    ...receipt, state: 'healthy', reasons: [], evidence: { ...receipt.evidence, latestOutcome: 'verified_success', recordedFailure: null },
  }));
  assert.equal(result.state, 'unknown');
  assert.deepEqual(result.reasons, ['monitorMissing']);
});

test('returns a distinct unavailable state on denied, failed or invalid response', async () => {
  for (const code of [401, 403, 404, 503]) {
    assert.deepEqual(await loadWooPollingHealth(async () => { throw { status: code, message: 'never show raw' }; }), { kind: 'unavailable' });
  }
  assert.deepEqual(await loadWooPollingHealth(async () => ({ status: 'ok' })), { kind: 'unavailable' });
});

test('only allows safe reason codes and timestamps; disabled is distinct from missing monitoring', async () => {
  const result = await loadWooPollingHealth(async () => ({ ...receipt, reasons: ['arbitrary private token', '__proto__'],
    evidence: { ...receipt.evidence, lastAttemptAt: 'raw metadata' } }));
  assert.equal(result.lastAttemptAt, null);
  assert.deepEqual(result.reasons, ['inconsistent', 'monitorMissing']);
  assert.equal(JSON.stringify(result).includes('private token'), false);
  const disabled = await loadWooPollingHealth(async () => ({ ...receipt, state: 'disabled', reasons: ['worker_disabled'] }));
  assert.equal(disabled.state, 'disabled');
  assert.deepEqual(disabled.reasons, ['workerDisabled']);
});
