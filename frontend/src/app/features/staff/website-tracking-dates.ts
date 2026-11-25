export const PRESETS = ['thisWeek', 'lastWeek', 'twoWeeks', 'threeWeeks', 'oneMonth', 'threeMonths', 'sixMonths', 'nineMonths', 'twelveMonths'] as const;
export type TrackingPreset = typeof PRESETS[number];
const DAY = 86_400_000;

function parse(day: string): Date { return new Date(day + 'T12:00:00Z'); }
function key(date: Date): string { return date.toISOString().slice(0, 10); }
export function shiftDay(day: string, offset: number): string { return key(new Date(parse(day).getTime() + offset * DAY)); }
export function shiftMonth(day: string, offset: number): string {
  const date = parse(day);
  const dayOfMonth = date.getUTCDate();
  date.setUTCDate(1);
  date.setUTCMonth(date.getUTCMonth() + offset);
  const following = new Date(date);
  following.setUTCMonth(following.getUTCMonth() + 1, 0);
  date.setUTCDate(Math.min(dayOfMonth, following.getUTCDate()));
  return key(date);
}
export function monday(day: string): string { return shiftDay(day, -((parse(day).getUTCDay() + 6) % 7)); }

export function presetDates(preset: TrackingPreset, today: string): { from: string; to: string } {
  switch (preset) {
    case 'thisWeek': return { from: monday(today), to: today };
    case 'lastWeek': return { from: shiftDay(monday(today), -7), to: shiftDay(monday(today), -1) };
    case 'twoWeeks': return { from: shiftDay(today, -13), to: today };
    case 'threeWeeks': return { from: shiftDay(today, -20), to: today };
    default: {
      const months = { oneMonth: 1, threeMonths: 3, sixMonths: 6, nineMonths: 9, twelveMonths: 12 }[preset];
      return { from: shiftDay(shiftMonth(today, -months), 1), to: today };
    }
  }
}

export function validDateRange(from: string, to: string, today: string): boolean {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(from) || !/^\d{4}-\d{2}-\d{2}$/.test(to)) return false;
  const start = parse(from);
  const end = parse(to);
  const length = (end.getTime() - start.getTime()) / DAY + 1;
  return length >= 1 && length <= 366 && from >= '2000-01-01' && to <= today && key(start) === from && key(end) === to;
}
