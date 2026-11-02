import { StatusLabels } from './status-labels';
import { NgTemplateOutlet } from '@angular/common';
import { Component, computed, effect, inject, input, signal, untracked } from '@angular/core';
import { ConnectionsHealth } from '../core/connections';
import { RouterLink } from '@angular/router';
import { LocaleService } from '../core/locale';
import { OrdersApi, type SourceKey, type SourceStatus } from '../core/orders';
import { TRANSLATIONS } from '../../i18n/catalog';

type CardKey = SourceKey;
type Category = 'marketplace' | 'delivery' | 'finance' | 'communications';
// Owner request 2026-10-31: grouped under small category labels. Since 2026-11-01 Meest, Ukrposhta, Checkbox and
// Vchasno are real sources with Root settings; a source missing from the backend list still shows gray.
const CATEGORIES: { key: Category; items: CardKey[] }[] = [
  { key: 'marketplace', items: ['woocommerce', 'prom', 'rozetka', 'kasta', 'eva'] },
  { key: 'delivery', items: ['nova_poshta', 'meest', 'ukrposhta'] },
  { key: 'finance', items: ['checkbox', 'vchasno'] },
  { key: 'communications', items: ['turbosms'] },
];
const NAMES: Record<CardKey, string> = {
  woocommerce: 'WooCommerce', prom: 'Prom.ua', rozetka: 'Rozetka', nova_poshta: 'Nova Poshta', kasta: 'Kasta', eva: 'EVA', meest: 'Meest', ukrposhta: 'Ukrposhta', checkbox: 'Checkbox', vchasno: 'Vchasno',
  turbosms: 'TurboSMS',
};
const ROUTES: Record<SourceKey, string> = {
  woocommerce: '/root/integrations/woocommerce', prom: '/root/marketplace-integrations/prom',
  rozetka: '/root/marketplace-integrations/rozetka', eva: '/root/marketplace-integrations/eva',
  kasta: '/root/marketplace-integrations/kasta', nova_poshta: '/root/integrations/nova-poshta',
  meest: '/root/integrations/meest', ukrposhta: '/root/integrations/ukrposhta', checkbox: '/root/integrations/checkbox', vchasno: '/root/integrations/vchasno',
  turbosms: '/root/integrations/turbosms',
};
// Owner colours (2026-10-31): green connected, brown issue, red not connected, gray disabled.
type Level = 'connected' | 'issue' | 'down' | 'disabled' | 'unavailable';
const LEVEL_DOTS: Record<Level, string> = { connected: 'bg-green-500', issue: 'bg-amber-800 dark:bg-amber-700', down: 'bg-red-600', disabled: 'bg-zinc-400', unavailable: 'bg-zinc-400' };
function level(item: SourceStatus): Level {
  return item.state === 'online' ? 'connected' : item.state === 'off' ? 'disabled'
    : item.reason === 'rejected' || item.reason === 'unavailable' ? 'down' : 'issue';
}
// Wordmarks with light/dark variants. Nova Poshta, Kasta, EVA, Meest and Ukrposhta are public-domain marks from
// Wikimedia Commons; Checkbox and Vchasno come from their own sites.
const LOGOS: Record<CardKey, { light: string; dark: string }> = {
  woocommerce: { light: '/assets/integrations/woocommerce.svg', dark: '/assets/integrations/woocommerce.svg' },
  prom: { light: '/assets/integrations/prom-wordmark.png', dark: '/assets/integrations/prom-wordmark-dark.png' },
  rozetka: { light: '/assets/integrations/rozetka-wordmark.png', dark: '/assets/integrations/rozetka-wordmark-dark.png' },
  nova_poshta: { light: '/assets/integrations/nova-poshta-wordmark.svg', dark: '/assets/integrations/nova-poshta-wordmark.svg' },
  kasta: { light: '/assets/integrations/kasta.svg', dark: '/assets/integrations/kasta-dark.svg' },
  eva: { light: '/assets/integrations/eva.svg', dark: '/assets/integrations/eva.svg' },
  meest: { light: '/assets/integrations/meest-wordmark.svg', dark: '/assets/integrations/meest-wordmark.svg' },
  ukrposhta: { light: '/assets/integrations/ukrposhta-wordmark.svg', dark: '/assets/integrations/ukrposhta-wordmark-dark.svg' },
  checkbox: { light: '/assets/integrations/checkbox.svg', dark: '/assets/integrations/checkbox-dark.svg' },
  vchasno: { light: '/assets/integrations/vchasno.svg', dark: '/assets/integrations/vchasno-dark.svg' },
  turbosms: { light: '/assets/integrations/turbosms.png', dark: '/assets/integrations/turbosms.png' },
};
const CARD = 'block rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-900 in-[.crm-glass]:bg-white/50 dark:in-[.crm-glass]:bg-zinc-900/50';

// Owner request 2026-10-31: one card per row with only the source's logo and a status dot.
// An issue or missing connection opens a second row with the short reason.
// The status is also the dot's accessible name and tooltip, so colour is never the only cue.
// Root's cards open the matching integration settings; other roles only see the status.
@Component({
  selector: 'crm-source-status',
  imports: [NgTemplateOutlet, RouterLink],
  template: `
    <section aria-labelledby="source-status-title">
      <h2 id="source-status-title" class="sr-only">{{ copy().title }}</h2>
      @if (groups(); as list) {
        @for (group of list; track group.key; let first = $first) {
        <h3 class="mb-1.5 px-1 text-xs font-semibold uppercase tracking-wide text-zinc-600 dark:text-zinc-400 in-[.crm-glass]:text-zinc-700 dark:in-[.crm-glass]:text-zinc-300" [class]="first ? '' : 'mt-4 border-t border-yellow-400 pt-4 dark:border-yellow-600'">{{ group.label }}</h3>
        <ul class="space-y-2">
          @for (item of group.cards; track item.key) {
            <li>
              @if (manage() && item.route) {
                <a [routerLink]="item.route" [class]="card + ' hover:border-zinc-400 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:hover:border-zinc-500 dark:focus-visible:outline-blue-400'">
                  <ng-container *ngTemplateOutlet="body; context: { $implicit: item }" />
                </a>
              } @else {
                <div [class]="card"><ng-container *ngTemplateOutlet="body; context: { $implicit: item }" /></div>
              }
            </li>
          }
        </ul>
        }
      } @else {
        <p class="px-1 text-xs text-zinc-600 dark:text-zinc-400 in-[.crm-glass]:text-zinc-700 dark:in-[.crm-glass]:text-zinc-300">{{ failed() ? copy().failed : copy().loading }}</p>
      }
    </section>
    <ng-template #body let-item>
      <span class="flex min-h-6 items-center justify-between gap-3">
         <img [src]="item.logo.light" [class.opacity-60]="item.planned" [alt]="item.name" class="h-5 w-auto max-w-32 object-contain object-left dark:hidden">
         <img [src]="item.logo.dark" [class.dark:opacity-60]="item.planned" [alt]="item.name" class="hidden h-5 w-auto max-w-32 object-contain object-left dark:block">
        <span class="size-2.5 shrink-0 rounded-full" [class]="item.dot" role="img" [attr.aria-label]="item.state" [title]="item.state"></span>
      </span>
      @if (item.request) {
        <!-- Owner request 2026-10-31: placeholder link (#) until connection requests exist. Root's cards are links already, so they keep plain text. -->
        <span class="mt-1.5 block border-t border-zinc-200 pt-1.5 dark:border-zinc-700">
          @if (manage() && item.route) { <span class="font-medium text-blue-700 dark:text-blue-400">{{ item.message }}</span> }
          @else { <a href="#" (click)="$event.preventDefault()" class="inline-flex min-h-6 items-center rounded-sm font-medium text-blue-700 underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:text-blue-400 dark:focus-visible:outline-blue-400">{{ item.message }}</a> }
        </span>
      } @else if (item.message) { <span class="mt-1.5 block border-t border-zinc-200 pt-1.5 text-zinc-700 dark:border-zinc-700 dark:text-zinc-300">{{ item.message }}</span> }
    </ng-template>
  `,
})
export class SourceStatusCards {
  private readonly labels = inject(StatusLabels);
  /** Root may open each integration's settings; everyone else gets read-only cards. */
  readonly manage = input(false);
  private readonly locale = inject(LocaleService);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier.sources);
  protected readonly items = signal<SourceStatus[] | null>(null);
  protected readonly failed = signal(false);
  protected readonly groups = computed(() => {
    const items = this.items();
    if (!items) return null;
    const copy = this.copy();
    const card = (key: CardKey) => {
      const item = items.find(entry => entry.key === key);
      const current: Level = item ? level(item) : 'unavailable';
      return {
        key, name: NAMES[key], logo: LOGOS[key], route: item ? ROUTES[item.key] : null, planned: !item,
        dot: LEVEL_DOTS[current], state: this.labels.label('source', current),
        // Owner request 2026-10-31: gray cards carry a small "Request connection" line.
        request: current === 'disabled' || current === 'unavailable',
        message: item && (current === 'issue' || current === 'down') ? this.labels.label('sourceReason', item.reason)
          : current === 'disabled' || current === 'unavailable' ? copy.requestConnection : '',
      };
    };
    return CATEGORIES.map(group => ({ key: group.key, label: copy.categories[group.key], cards: group.items.map(card) }));
  });
  protected readonly card = CARD;

  constructor() {
    const orders = inject(OrdersApi);
    const connections = inject(ConnectionsHealth);
    // Reload whenever an integration is saved or tested (ConnectionsHealth reloads), so the cards change at once.
    effect(() => {
      connections.revision();
      untracked(() => orders.sources().subscribe({ next: data => { this.items.set(data.items); this.failed.set(false); }, error: () => this.failed.set(true) }));
    });
  }
}
