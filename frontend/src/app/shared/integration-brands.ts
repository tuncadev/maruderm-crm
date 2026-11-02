import type { ConnectionHealth, ConnectionKey } from '../core/connections';

export type IntegrationGroup = 'ai' | 'marketplace' | 'delivery' | 'payment' | 'fiscal' | 'communications';
export const INTEGRATION_GROUPS: readonly IntegrationGroup[] = ['ai', 'marketplace', 'delivery', 'payment', 'fiscal', 'communications'];

/** The store sells through the same channels as the marketplaces, so it is listed with them. */
export function integrationGroup(kind: ConnectionHealth['kind']): IntegrationGroup {
  return kind === 'ai' ? 'ai' : kind === 'shipping' ? 'delivery' : kind === 'fiscal' ? 'fiscal' : kind === 'communications' ? 'communications' : 'marketplace';
}

/** `line` is the faint top/bottom brand line for Orders rows from that channel (owner request 2026-10-30). */
export interface IntegrationBrand { logo: string; card: string; band: string; line?: string; headerLogoWidth?: string; logoBorder?: string; }

// Owner request 2026-10-30: integration cards carry each provider's brand colour and logo.
// Complete literal class strings (standard Tailwind palette) so the source scan sees every utility;
// white text on these 600–900 shades keeps at least 4.5:1 contrast.
export const INTEGRATION_BRANDS: Record<ConnectionKey, IntegrationBrand> = {
  woocommerce: { logo: '/assets/integrations/woocommerce.svg', card: 'border-s-purple-700 dark:border-s-purple-500', band: 'bg-purple-700 text-white', line: 'border-y-purple-700/20 dark:border-y-purple-500/30' },
  prom: { logo: '/assets/integrations/prom.svg', card: 'border-s-violet-600 dark:border-s-violet-400', band: 'bg-violet-700 text-white', line: 'border-y-violet-600/20 dark:border-y-violet-400/30' },
  rozetka: { logo: '/assets/integrations/rozetka.png', card: 'border-s-green-600 dark:border-s-green-500', band: 'bg-green-700 text-white', line: 'border-y-green-600/20 dark:border-y-green-500/30' },
  kasta: { logo: '/assets/integrations/kasta.svg', card: 'border-s-rose-600 dark:border-s-rose-400', band: 'bg-rose-700 text-white', line: 'border-y-rose-600/20 dark:border-y-rose-400/30' },
  eva: { logo: '/assets/integrations/eva.svg', card: 'border-s-lime-700 dark:border-s-lime-500', band: 'bg-lime-800 text-white', line: 'border-y-lime-700/20 dark:border-y-lime-500/30' },
  nova_poshta: { logo: '/assets/integrations/nova-poshta.png', card: 'border-s-red-600 dark:border-s-red-500', band: 'bg-red-600 text-white' },
  meest: { logo: '/assets/integrations/meest.png', card: 'border-s-blue-700 dark:border-s-blue-400', band: 'bg-blue-800 text-white' },
  ukrposhta: { logo: '/assets/integrations/ukrposhta.png', card: 'border-s-yellow-500 dark:border-s-yellow-400', band: 'bg-zinc-900 text-white' },
  checkbox: { logo: '/assets/integrations/checkbox.svg', card: 'border-s-emerald-600 dark:border-s-emerald-400', band: 'bg-emerald-800 text-white' },
  vchasno: { logo: '/assets/integrations/vchasno.svg', card: 'border-s-amber-600 dark:border-s-amber-400', band: 'bg-amber-800 text-white' },
  // Owner refinement 2026-11-02: exact TurboSMS header/border colour and 180px header logo wrapper.
  turbosms: { logo: '/assets/integrations/turbosms.png', card: 'border-[#2b353d] dark:border-[#2b353d]', band: 'bg-[#2b353d] text-white', headerLogoWidth: 'w-[180px]', logoBorder: 'border border-[#2b353d] dark:border-[#2b353d]' },
  openai: { logo: '/assets/integrations/openai.svg', card: 'border-s-zinc-900 dark:border-s-zinc-100', band: 'bg-zinc-900 text-white' },
  anthropic: { logo: '/assets/integrations/anthropic.svg', card: 'border-s-orange-700 dark:border-s-orange-500', band: 'bg-orange-700 text-white' },
  gemini: { logo: '/assets/integrations/gemini.svg', card: 'border-s-blue-600 dark:border-s-blue-400', band: 'bg-blue-700 text-white' },
};
