import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Branding } from '../../core/branding';
import { ConnectionsHealth, type ConnectionHealth, type ConnectionKey } from '../../core/connections';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { CONNECTION_TONES } from '../../shared/tone-badge';
import { INTEGRATION_BRANDS, INTEGRATION_GROUPS, integrationGroup, type IntegrationGroup } from '../../shared/integration-brands';
import { DOTS, UI } from '../../shared/ui';

// Root connection list grouped by integration type with branded cards; each provider keeps its existing settings page.
@Component({
  selector: 'crm-integrations-hub',
  imports: [RouterLink, Icon],
  host: { class: 'block w-full' },
  template: `
    <nav [class]="ui.crumb" [attr.aria-label]="copy().breadcrumb">{{ copy().navGroups.administration }} / {{ copy().nav.integrations }}</nav>
    <h1 [class]="ui.h1">{{ copy().nav.integrations }}</h1>
    <p [class]="ui.muted">{{ copy().integrations.intro }}</p>
    @if (connections.failed()) { <p role="alert" [class]="ui.error">{{ copy().shell.connectionsFailed }}</p> }
    <div class="mt-6 grid gap-6 lg:grid-cols-3">
      <div class="space-y-6">
        @for (group of groups; track group) {
          <section [attr.aria-labelledby]="'group-' + group">
            <h2 [id]="'group-' + group" class="mb-2 text-xs font-semibold tracking-wide text-zinc-600 uppercase dark:text-zinc-400">{{ copy().integrations.groups[group] }}</h2>
            <ul class="space-y-2">
              @for (item of inGroup(group); track item.key) {
                <li><button type="button" [attr.aria-pressed]="item.key === selectedKey()" (click)="selectedKey.set(item.key)" class="flex min-h-14 w-full items-center gap-3 rounded-xl border border-s-4 border-zinc-200 bg-white/30 p-3 backdrop-blur-md text-start hover:bg-zinc-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 aria-pressed:ring-2 aria-pressed:ring-blue-600 dark:border-zinc-800 dark:bg-zinc-900/30 dark:hover:bg-zinc-800 dark:aria-pressed:ring-blue-500 dark:focus-visible:outline-blue-400" [class]="brands[item.key].card">
                  <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg border border-zinc-200 bg-white p-1.5 dark:border-zinc-700"><img [src]="brands[item.key].logo" alt="" class="max-h-full max-w-full object-contain" /></span>
                  <span class="min-w-0 flex-1"><span class="block font-medium">{{ item.name }}</span><span class="block truncate text-xs text-zinc-600 dark:text-zinc-400">{{ copy().states[item.state] }}</span></span>
                  <span class="size-2.5 rounded-full" [class]="dots[connectionTones[item.state]]" aria-hidden="true"></span>
                </button></li>
              } @empty {
                <li class="rounded-xl border border-dashed border-zinc-300 p-3 text-sm text-zinc-600 dark:border-zinc-700 dark:text-zinc-400">{{ connections.items().length ? copy().integrations.groupEmpty : copy().loading }}</li>
              }
            </ul>
          </section>
        }
      </div>
      @if (selected(); as item) {
        <section [class]="ui.card + ' overflow-hidden lg:col-span-2'" aria-labelledby="connection-title">
          <div class="flex flex-wrap items-center gap-4 p-6" [class]="brands[item.key].band">
            <span class="inline-flex size-14 shrink-0 items-center justify-center rounded-xl bg-white p-2 shadow-sm"><img [src]="brands[item.key].logo" alt="" class="max-h-full max-w-full object-contain" /></span>
            <div class="min-w-0 flex-1"><h2 id="connection-title" class="text-lg font-semibold">{{ item.name }}</h2><p class="text-sm opacity-90">{{ copy().integrations.descriptions[item.key] }}</p></div>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-white px-2.5 py-1 text-xs font-medium text-zinc-900"><span class="size-2 rounded-full" [class]="dots[connectionTones[item.state]]" aria-hidden="true"></span>{{ copy().states[item.state] }}</span>
          </div>
          <div class="space-y-5 p-6">
            <ul class="space-y-2 text-sm">
              @for (point of points(item); track $index) {
                <li class="flex items-start gap-2"><crm-icon name="check" class="mt-0.5 size-4 text-green-700 dark:text-green-400" />{{ point }}</li>
              }
            </ul>
            <p [class]="ui.info"><crm-icon name="lock" class="size-4" />{{ item.kind === 'store' ? copy().integrations.storeSecurity : copy().integrations.keySecurity }}</p>
            @if (item.route) {
              <div class="flex justify-end border-t border-zinc-200 pt-5 dark:border-zinc-800"><a [routerLink]="item.route" [class]="ui.primary"><crm-icon name="settings" class="size-4" />{{ copy().integrations.configure }}</a></div>
            }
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

  protected inGroup(group: IntegrationGroup): ConnectionHealth[] {
    return this.connections.items().filter(item => integrationGroup(item.kind) === group);
  }

  /** A provider with its own notes (Rozetka's single seller login) overrides its kind's shared points. */
  protected points(item: ConnectionHealth): string[] {
    const integrations = this.copy().integrations;
    const own = item.key === 'rozetka' || item.key === 'eva' || item.key === 'kasta' ? integrations.providerPoints[item.key] : null;
    return Object.values(own ?? integrations.points[item.kind]);
  }

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { document.title = `${this.copy().nav.integrations} | ${branding.name()} CRM`; });
    void this.connections.load();
  }
}
