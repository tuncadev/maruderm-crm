import { DOCUMENT, NgComponentOutlet } from '@angular/common';
import { Component, computed, effect, inject, signal, type Type } from '@angular/core';
import { Branding } from '../../core/branding';
import { ConnectionsHealth, type ConnectionHealth, type ConnectionKey } from '../../core/connections';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { CONNECTION_TONES } from '../../shared/tone-badge';
import { INTEGRATION_BRANDS, INTEGRATION_GROUPS, integrationGroup, type IntegrationGroup } from '../../shared/integration-brands';
import { DOTS, UI } from '../../shared/ui';

const service = () => import('./service-integration').then(m => m.ServiceIntegrationSettings);
const keyed = () => import('../marketplaces/key-marketplace').then(m => m.KeyMarketplaceSettings);
const ai = () => import('../ai/provider-settings').then(m => m.AiProviderSettings);
/** Settings component per provider; `provider` marks shared components that take the provider key as an input. */
const SETTINGS: Partial<Record<ConnectionKey, { load: () => Promise<Type<unknown>>; provider?: true }>> = {
  woocommerce: { load: () => import('./woocommerce').then(m => m.WooCommerceSettings) },
  prom: { load: () => import('../marketplaces/prom').then(m => m.PromSettings) },
  rozetka: { load: () => import('../marketplaces/rozetka').then(m => m.RozetkaSettings) },
  eva: { load: keyed, provider: true }, kasta: { load: keyed, provider: true },
  nova_poshta: { load: () => import('./nova-poshta').then(m => m.NovaPoshtaSettings) },
  meest: { load: service, provider: true }, ukrposhta: { load: service, provider: true },
  checkbox: { load: service, provider: true }, vchasno: { load: service, provider: true },
  turbosms: { load: service, provider: true },
  openai: { load: ai, provider: true }, anthropic: { load: ai, provider: true }, gemini: { load: ai, provider: true },
};

// Root connection list grouped by integration type with branded cards; each provider keeps its existing settings page.
@Component({
  selector: 'crm-integrations-hub',
  imports: [NgComponentOutlet, Icon],
  host: { class: 'block w-full' },
  template: `
    <nav [class]="ui.crumb" [attr.aria-label]="copy().breadcrumb">{{ copy().navGroups.administration }} / {{ copy().nav.integrations }}</nav>
    <h1 [class]="ui.h1">{{ copy().nav.integrations }}</h1>
    <p [class]="ui.muted">{{ copy().integrations.intro }}</p>
    @if (connections.failed()) { <p role="alert" [class]="ui.error">{{ copy().shell.connectionsFailed }}</p> }
    <div class="mt-6 grid gap-6 lg:grid-cols-3">
      <div class="space-y-3">
        @for (group of groups; track group) {
          <section class="rounded-xl border border-zinc-200 bg-white/30 backdrop-blur-md dark:border-zinc-800 dark:bg-zinc-900/30">
            <h2 class="text-xs font-semibold tracking-wide text-zinc-600 uppercase dark:text-zinc-400">
              <button type="button" [id]="'group-' + group" [attr.aria-expanded]="isOpen(group)" [attr.aria-controls]="'group-panel-' + group" (click)="toggle(group)"
                class="flex min-h-11 w-full items-center gap-2 rounded-xl px-3 py-2 text-start uppercase hover:bg-zinc-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:hover:bg-zinc-800 dark:focus-visible:outline-blue-400">
                <span class="flex-1">{{ copy().integrations.groups[group] }}</span>
                <span class="flex items-center gap-1" aria-hidden="true">@for (item of inGroup(group); track item.key) { <span class="size-2 rounded-full" [class]="dots[connectionTones[item.state]]"></span> }</span>
                <span class="rounded-full bg-zinc-200 px-2 py-0.5 text-xs font-medium normal-case text-zinc-800 dark:bg-zinc-700 dark:text-zinc-100">{{ inGroup(group).length }}</span>
                <crm-icon name="chevronDown" class="size-4 shrink-0 transition-transform" [class.rotate-180]="isOpen(group)" />
              </button>
            </h2>
            @if (isOpen(group)) {
            <ul [id]="'group-panel-' + group" role="region" [attr.aria-labelledby]="'group-' + group" class="space-y-2 px-2 pb-2">
              @for (item of inGroup(group); track item.key) {
                <li><button type="button" [attr.aria-pressed]="item.key === selectedKey()" (click)="selectedKey.set(item.key)" class="group relative flex min-h-14 w-full items-center gap-3 rounded-xl border border-s-4 border-zinc-200 bg-white/30 p-3 backdrop-blur-md text-start hover:bg-zinc-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 aria-pressed:ring-2 dark:border-zinc-800 dark:bg-zinc-900/30 dark:hover:bg-zinc-800 dark:focus-visible:outline-blue-400" [class]="brands[item.key].card">
                  <span class="pointer-events-none absolute inset-0 overflow-hidden rounded-xl" [class]="brands[item.key].glow" aria-hidden="true">
                    <span class="absolute start-0 top-0 h-0.5 w-1/3 rounded-full bg-current opacity-0 shadow-md shadow-current motion-safe:group-hover:animate-integration-edge motion-safe:group-focus-visible:animate-integration-edge"></span>
                    <span class="absolute start-0 bottom-0 h-0.5 w-1/3 rounded-full bg-current opacity-0 shadow-md shadow-current motion-safe:group-hover:animate-integration-edge motion-safe:group-focus-visible:animate-integration-edge"></span>
                    <span class="absolute end-0 top-0 h-1/2 w-2 overflow-hidden">
                      <span class="absolute end-0 top-0 h-1/2 w-0.5 rounded-full bg-current opacity-0 shadow-md shadow-current motion-safe:group-hover:animate-integration-edge-down motion-safe:group-focus-visible:animate-integration-edge-down"></span>
                    </span>
                    <span class="absolute end-0 bottom-0 h-1/2 w-2 overflow-hidden">
                      <span class="absolute end-0 bottom-0 h-1/2 w-0.5 rounded-full bg-current opacity-0 shadow-md shadow-current motion-safe:group-hover:animate-integration-edge-up motion-safe:group-focus-visible:animate-integration-edge-up"></span>
                    </span>
                  </span>
                  <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg border border-zinc-200 bg-white p-1.5 dark:border-zinc-700" [class]="brands[item.key].logoBorder ?? ''"><img [src]="brands[item.key].logo" alt="" class="max-h-full max-w-full object-contain" /></span>
                  <span class="min-w-0 flex-1"><span class="block font-medium">{{ item.name }}</span><span class="block truncate text-xs text-zinc-600 dark:text-zinc-400">{{ copy().states[item.state] }}</span></span>
                  <span class="size-2.5 rounded-full" [class]="dots[connectionTones[item.state]]" aria-hidden="true"></span>
                </button></li>
              } @empty {
                <li class="rounded-xl border border-dashed border-zinc-300 p-3 text-sm text-zinc-600 dark:border-zinc-700 dark:text-zinc-400">{{ connections.items().length ? copy().integrations.groupEmpty : copy().loading }}</li>
              }
            </ul>
            }
          </section>
        }
      </div>
      @if (selected(); as item) {
        <section [class]="ui.card + ' overflow-hidden lg:col-span-2'" aria-labelledby="connection-title">
          <div class="flex flex-wrap items-center gap-4 p-6" [class]="brands[item.key].band">
            <span [class]="'inline-flex h-14 shrink-0 items-center justify-center rounded-xl bg-white p-2 shadow-sm ' + (brands[item.key].headerLogoWidth ?? 'w-14') + ' ' + (brands[item.key].logoBorder ?? '')"><img [src]="brands[item.key].logo" alt="" class="max-h-full max-w-full object-contain" /></span>
            <div class="min-w-0 flex-1"><h2 id="connection-title" class="text-lg font-semibold">{{ item.name }}</h2><p class="text-sm opacity-90">{{ copy().integrations.descriptions[item.key] }}</p></div>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-white px-2.5 py-1 text-xs font-medium text-zinc-900"><span class="size-2 rounded-full" [class]="dots[connectionTones[item.state]]" aria-hidden="true"></span>{{ copy().states[item.state] }}</span>
          </div>
          <div class="border-b border-zinc-200 p-6 dark:border-zinc-800">
            @for (key of [item.key]; track key) {
              @if (settingsComponent(); as component) { <ng-container *ngComponentOutlet="component; inputs: settingsInputs()" /> }
              @else { <p [class]="ui.muted">{{ copy().loading }}</p> }
            }
          </div>
          <div class="space-y-5 p-6">
            <ul class="space-y-2 text-sm">
              @for (point of points(item); track $index) {
                <li class="flex items-start gap-2"><crm-icon name="check" class="mt-0.5 size-4 text-green-700 dark:text-green-400" />{{ point }}</li>
              }
            </ul>
            <p [class]="ui.info"><crm-icon name="lock" class="size-4" />{{ item.kind === 'store' ? copy().integrations.storeSecurity : copy().integrations.keySecurity }}</p>
          </div>
        </section>
      }
    </div>`,
})
export class IntegrationsHub {
  private readonly locale = inject(LocaleService);
  protected readonly connections = inject(ConnectionsHealth);
  protected readonly ui = UI;
  protected readonly dots = DOTS;
  protected readonly connectionTones = CONNECTION_TONES;
  protected readonly brands = INTEGRATION_BRANDS;
  protected readonly groups = INTEGRATION_GROUPS;
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly selectedKey = signal<ConnectionKey>('woocommerce');
  protected readonly selected = computed(() => this.connections.items().find(item => item.key === this.selectedKey()));
  /** Owner request 2026-11-01: groups are accordions; the selected provider's group starts open. */
  protected readonly open = signal<ReadonlySet<IntegrationGroup>>(new Set(['marketplace']));
  /** Owner request 2026-11-01: the selected card's settings render in the panel instead of a Configure link. */
  protected readonly settingsComponent = signal<Type<unknown> | null>(null);
  protected readonly settingsInputs = computed(() => {
    const key = this.selectedKey();
    return { embedded: true, ...(SETTINGS[key]?.provider ? { provider: key } : {}) };
  });

  protected isOpen(group: IntegrationGroup): boolean { return this.open().has(group); }
  protected toggle(group: IntegrationGroup): void {
    this.open.update(current => { const next = new Set(current); if (next.has(group)) next.delete(group); else next.add(group); return next; });
  }

  protected inGroup(group: IntegrationGroup): ConnectionHealth[] {
    return this.connections.items().filter(item => integrationGroup(item.kind) === group);
  }

  /** A provider with its own notes (Rozetka's single seller login) overrides its kind's shared points. */
  protected points(item: ConnectionHealth): string[] {
    const integrations = this.copy().integrations;
    const own = (integrations.providerPoints as Partial<Record<string, Record<string, string>>>)[item.key] ?? null;
    return Object.values(own ?? integrations.points[item.kind]);
  }

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { document.title = `${this.copy().nav.integrations} | ${branding.name()} CRM`; });
    void this.connections.load();
    effect(() => {
      const key = this.selectedKey();
      this.settingsComponent.set(null);
      void SETTINGS[key]?.load().then(component => { if (this.selectedKey() === key) this.settingsComponent.set(component); });
    });
  }
}
