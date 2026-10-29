import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Branding } from '../../core/branding';
import { ConnectionsHealth, type ConnectionKey } from '../../core/connections';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { CONNECTION_TONES, ToneBadge } from '../../shared/tone-badge';
import { DOTS, TONES, UI } from '../../shared/ui';

// Root connection list and summary panel; each provider keeps its existing settings page.
@Component({
  selector: 'crm-integrations-hub',
  imports: [RouterLink, Icon, ToneBadge],
  host: { class: 'mx-auto block max-w-7xl' },
  template: `
    <nav [class]="ui.crumb" [attr.aria-label]="copy().breadcrumb">{{ copy().navGroups.administration }} / {{ copy().nav.integrations }}</nav>
    <h1 [class]="ui.h1">{{ copy().nav.integrations }}</h1>
    <p [class]="ui.muted">{{ copy().integrations.intro }}</p>
    @if (connections.failed()) { <p role="alert" [class]="ui.error">{{ copy().shell.connectionsFailed }}</p> }
    <div class="mt-6 grid gap-6 lg:grid-cols-3">
      <ul class="space-y-2" [attr.aria-label]="copy().nav.integrations">
        @for (item of connections.items(); track item.key) {
          <li><button type="button" [attr.aria-pressed]="item.key === selectedKey()" (click)="selectedKey.set(item.key)" class="flex min-h-14 w-full items-center gap-3 rounded-xl border border-zinc-200 bg-white p-3 text-start hover:border-zinc-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 aria-pressed:border-blue-600 aria-pressed:ring-1 aria-pressed:ring-blue-600 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-zinc-700 dark:aria-pressed:border-blue-500 dark:aria-pressed:ring-blue-500 dark:focus-visible:outline-blue-400">
            <span class="inline-flex size-10 items-center justify-center rounded-lg text-xs font-bold" [class]="tones[connectionTones[item.state]]" aria-hidden="true">{{ item.name.slice(0, 2) }}</span>
            <span class="min-w-0 flex-1"><span class="block font-medium">{{ item.name }}</span><span class="block truncate text-xs text-zinc-600 dark:text-zinc-400">{{ copy().kinds[item.kind] }} · {{ copy().states[item.state] }}</span></span>
            <span class="size-2.5 rounded-full" [class]="dots[connectionTones[item.state]]" aria-hidden="true"></span>
          </button></li>
        } @empty { <li [class]="ui.muted">{{ copy().loading }}</li> }
      </ul>
      @if (selected(); as item) {
        <section [class]="ui.card + ' lg:col-span-2'" aria-labelledby="connection-title">
          <div class="flex flex-wrap items-center gap-3 border-b border-zinc-200 p-6 dark:border-zinc-800">
            <span class="inline-flex size-12 items-center justify-center rounded-xl text-sm font-bold" [class]="tones[connectionTones[item.state]]" aria-hidden="true">{{ item.name.slice(0, 2) }}</span>
            <div class="min-w-0 flex-1"><h2 id="connection-title" class="text-lg font-semibold">{{ item.name }}</h2><p [class]="ui.muted">{{ copy().integrations.descriptions[item.key] }}</p></div>
            <crm-tone-badge [label]="copy().states[item.state]" [tone]="connectionTones[item.state]" />
          </div>
          <div class="space-y-5 p-6">
            <ul class="space-y-2 text-sm">
              @for (point of points(item.kind); track $index) {
                <li class="flex items-start gap-2"><crm-icon name="check" class="mt-0.5 size-4 text-green-700 dark:text-green-400" />{{ point }}</li>
              }
            </ul>
            <p [class]="ui.info"><crm-icon name="lock" class="size-4" />{{ item.kind === 'store' ? copy().integrations.storeSecurity : copy().integrations.keySecurity }}</p>
            @if (item.kind !== 'store') {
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
  protected readonly tones = TONES;
  protected readonly dots = DOTS;
  protected readonly connectionTones = CONNECTION_TONES;
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly selectedKey = signal<ConnectionKey>('woocommerce');
  protected readonly selected = computed(() => this.connections.items().find(item => item.key === this.selectedKey()));

  protected points(kind: 'store' | 'marketplace' | 'ai'): string[] {
    return Object.values(this.copy().integrations.points[kind]);
  }

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { document.title = `${this.copy().nav.integrations} | ${branding.name()} CRM`; });
    void this.connections.load();
  }
}
