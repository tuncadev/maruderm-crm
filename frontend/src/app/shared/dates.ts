// Locale-aware date and greeting helpers for page headings.
export function longDate(locale: string, date = new Date()): string {
  const text = new Intl.DateTimeFormat(locale, { weekday: 'long', day: 'numeric', month: 'long' }).format(date);
  return text.charAt(0).toLocaleUpperCase(locale) + text.slice(1);
}

export function greeting(copy: { morning: string; afternoon: string; evening: string }, name: string, date = new Date()): string {
  const hour = date.getHours();
  const template = hour < 12 ? copy.morning : hour < 18 ? copy.afternoon : copy.evening;
  return template.replace('{name}', name);
}
