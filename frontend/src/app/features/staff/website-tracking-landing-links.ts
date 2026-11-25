const STORE_ORIGIN = 'https://www.maruderm.com.ua';
const NON_PUBLIC = /^(?:\/ru)?\/(?:account|shop-checkout|checkout|cart|login|api|wp-admin|wp-json|wholesale)(?:\/|$)/i;

export function storefrontLandingUrl(path: string): string | null {
  if (!path.startsWith('/') || path.startsWith('//') || /%2f/i.test(path)) return null;
  try {
    const decoded = decodeURIComponent(path);
    if (/[\s\\?#%\u0000-\u001f\u007f]/u.test(decoded) || /(?:^|\/)\.{1,2}(?:\/|$)/u.test(decoded) || NON_PUBLIC.test(decoded)) return null;
    const url = new URL(path, STORE_ORIGIN);
    return url.origin === STORE_ORIGIN ? url.href : null;
  } catch {
    return null;
  }
}

export const LANDING_PAGE_SIZE = 15;

export function landingPageCount(total: number): number {
  return Math.max(1, Math.ceil(total / LANDING_PAGE_SIZE));
}

export function landingPageRows<T>(rows: readonly T[], page: number): readonly T[] {
  const index = Math.min(landingPageCount(rows.length), Math.max(1, page)) - 1;
  return rows.slice(index * LANDING_PAGE_SIZE, (index + 1) * LANDING_PAGE_SIZE);
}
