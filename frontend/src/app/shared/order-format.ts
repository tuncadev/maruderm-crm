// Formatting for WooCommerce decimal strings and ISO dates shown in Kyiv time.
export function orderMoney(value: string | number, currency: string, locale: string): string {
  const amount = Number(value);
  if (!Number.isFinite(amount)) return String(value);
  return currency
    ? new Intl.NumberFormat(locale, { style: 'currency', currency }).format(amount)
    : new Intl.NumberFormat(locale).format(amount);
}

export function orderDate(value: string | null, locale: string, withTime = true): string {
  if (!value) return '—';
  return new Intl.DateTimeFormat(locale, withTime ? { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/Kyiv' } : { dateStyle: 'medium', timeZone: 'Europe/Kyiv' }).format(new Date(value));
}
