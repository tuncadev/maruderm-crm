import assert from 'node:assert/strict';
import { test } from 'node:test';
import { PRESETS, presetDates, shiftMonth, validDateRange } from '../frontend/src/app/features/staff/website-tracking-dates.ts';

test('Kyiv reporting uses Monday-Sunday weeks and inclusive rolling week totals', () => {
  const today = '2026-11-25';
  assert.deepEqual(presetDates('thisWeek', today), { from: '2026-11-23', to: today });
  assert.deepEqual(presetDates('thisWeek', '2026-11-29'), { from: '2026-11-23', to: '2026-11-29' });
  assert.deepEqual(presetDates('lastWeek', '2026-11-23'), { from: '2026-11-16', to: '2026-11-22' });
  assert.deepEqual(presetDates('twoWeeks', today), { from: '2026-11-12', to: today });
  assert.deepEqual(presetDates('threeWeeks', today), { from: '2026-11-05', to: today });
});

test('rolling calendar months and leap-day dates stay valid', () => {
  const today = '2026-11-25';
  const monthStarts = ['2026-10-26','2026-08-26','2026-05-26','2026-02-26','2025-11-26'];
  assert.deepEqual(PRESETS.slice(4).map(p => presetDates(p, today).from), monthStarts);
  assert.equal(shiftMonth('2024-03-31', -1), '2024-02-29');
  assert.equal(validDateRange('2023-03-02', '2024-03-01', '2024-03-01'), true);
  assert.equal(validDateRange('2023-03-01', '2024-03-01', '2024-03-01'), false);
  assert.equal(validDateRange('2026-02-30', today, today), false);
  assert.equal(validDateRange(today, '2026-11-26', today), false);
});
