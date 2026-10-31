import { INTEGRATION_BRANDS } from './integration-brands';

// Display helpers for an order's sales channel, shared by Overview and Reports.
export function sourceName(key: string, storeName: string): string {
  return key === 'woocommerce' ? storeName : ({ prom: 'Prom.ua', rozetka: 'Rozetka', nova_poshta: 'Nova Poshta' } as Record<string, string>)[key] ?? key;
}
export function sourceLogo(key: string): string | null {
  return key in INTEGRATION_BRANDS ? INTEGRATION_BRANDS[key as keyof typeof INTEGRATION_BRANDS].logo : null;
}
/** Brand fill for a source's bar (store in neutral zinc, as the store has no single brand colour here). */
export function sourceBar(key: string): string {
  return key === 'prom' || key === 'rozetka' ? INTEGRATION_BRANDS[key].band : 'bg-zinc-500';
}
