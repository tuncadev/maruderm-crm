import { INTEGRATION_BRANDS } from './integration-brands';

/** Every sales channel the backend can return (owner rule 2026-10-31: a configured integration shows up everywhere). */
export const ORDER_SOURCES = ['woocommerce', 'prom', 'rozetka', 'eva', 'kasta'] as const;
export const MARKETPLACE_SOURCES = ['prom', 'rozetka', 'eva', 'kasta'] as const;
export type MarketplaceSource = typeof MARKETPLACE_SOURCES[number];
export function isMarketplace(key: string): key is MarketplaceSource { return (MARKETPLACE_SOURCES as readonly string[]).includes(key); }

// Display helpers for an order's sales channel, shared by Overview and Reports.
export function sourceName(key: string, storeName: string): string {
  return key === 'woocommerce' ? storeName : ({ prom: 'Prom.ua', rozetka: 'Rozetka', eva: 'EVA', kasta: 'Kasta', nova_poshta: 'Nova Poshta' } as Record<string, string>)[key] ?? key;
}
export function sourceLogo(key: string): string | null {
  return key in INTEGRATION_BRANDS ? INTEGRATION_BRANDS[key as keyof typeof INTEGRATION_BRANDS].logo : null;
}
/** Brand fill for a source's bar (store in neutral zinc, as the store has no single brand colour here). */
export function sourceBar(key: string): string {
  return isMarketplace(key) ? INTEGRATION_BRANDS[key].band : 'bg-zinc-500';
}
