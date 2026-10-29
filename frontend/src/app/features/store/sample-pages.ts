import { DOCUMENT } from '@angular/common';
import { Component, computed, Directive, effect, inject, signal } from '@angular/core';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { CrmTable } from '../../shared/table';
import { ToneBadge } from '../../shared/tone-badge';
import { UI, TONES } from '../../shared/ui';
import { UserLabel } from '../../shared/user-label';
import {
  money, SAMPLE_AUDIT, SAMPLE_CUSTOMERS, SAMPLE_PRODUCTS, SEGMENT_TONES, stockPercent, stockState, STOCK_BARS, STOCK_TONES, type Segment,
} from '../../shared/sample-data';

// Static design screens for modules that are not connected yet. Every one is labelled as sample data.
@Directive()
abstract class SamplePage {
  protected readonly locale = inject(LocaleService);
  protected readonly ui = UI;
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected price(value: number): string { return money(value, this.locale.language()); }
  protected title(key: 'customers' | 'products' | 'audit' | 'integrations'): void {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { document.title = `${this.copy().nav[key]} | ${branding.name()} CRM`; });
  }
}

const SAMPLE_NOTE = `<p class="mt-4 flex items-center gap-2 text-sm text-amber-900 dark:text-amber-200"><span [class]="ui.sampleBadge">{{ copy().sample.badge }}</span>{{ copy().sample.note }}</p>`;

@Component({
  selector: 'crm-sample-customers', imports: [CrmTable, ToneBadge], host: { class: 'mx-auto block max-w-7xl' },
  template: `
    <h1 [class]="ui.h1">{{ copy().nav.customers }}</h1><p [class]="ui.muted">{{ copy().customers.intro }}</p>${SAMPLE_NOTE}
    <div class="mt-6 grid gap-4 sm:grid-cols-3">
      <div [class]="ui.card + ' p-5'"><p [class]="ui.muted">{{ copy().customers.total }}</p><p class="mt-1 text-2xl font-semibold">1 284</p><p class="mt-1 text-xs text-green-800 dark:text-green-400">{{ copy().customers.newThisMonth.replace('{count}', '46') }}</p></div>
      <div [class]="ui.card + ' p-5'"><p [class]="ui.muted">{{ copy().customers.returning }}</p><p class="mt-1 text-2xl font-semibold">38%</p><div class="mt-2 h-2 rounded-full bg-zinc-200 dark:bg-zinc-700"><div class="h-2 w-(--bar-size) rounded-full bg-blue-600 dark:bg-blue-500" style="--bar-size: 38%"></div></div></div>
      <div [class]="ui.card + ' p-5'"><p [class]="ui.muted">{{ copy().customers.lifetime }}</p><p class="mt-1 text-2xl font-semibold">{{ price(4860) }}</p><p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">{{ copy().customers.allChannels }}</p></div>
    </div>
    <section [class]="ui.card + ' mt-4 overflow-hidden'">
      <div class="flex flex-wrap gap-2 border-b border-zinc-200 p-4 dark:border-zinc-800" role="group" [attr.aria-label]="copy().customers.segment">
        @for (value of segments; track value) { <button type="button" [class]="ui.chip" [attr.aria-pressed]="segment() === value" (click)="segment.set(value)">{{ value === 'all' ? copy().customers.all : copy().segments[value] }}</button> }
      </div>
      <div [class]="ui.tableWrap"><table crmTable [class]="ui.table">
        <thead><tr><th scope="col" [class]="ui.th">{{ copy().orders.customer }}</th><th scope="col" [class]="ui.th">{{ copy().customers.location }}</th><th scope="col" [class]="ui.th">{{ copy().customers.segment }}</th><th scope="col" [class]="ui.thEnd">{{ copy().customers.orders }}</th><th scope="col" [class]="ui.thEnd">{{ copy().customers.spend }}</th><th scope="col" [class]="ui.th">{{ copy().customers.lastOrder }}</th></tr></thead>
        <tbody>
          @for (customer of rows(); track customer.email) {
            <tr><td [class]="ui.td"><span class="block font-medium">{{ customer.name }}</span><span class="block text-xs text-zinc-600 dark:text-zinc-400">{{ customer.email }}</span></td><td [class]="ui.td">{{ customer.city }}</td><td [class]="ui.td"><crm-tone-badge [label]="copy().segments[customer.segment]" [tone]="segmentTones[customer.segment]" [dot]="false" /></td><td [class]="ui.tdEnd">{{ customer.orders }}</td><td [class]="ui.tdEnd + ' font-medium'">{{ price(customer.spend) }}</td><td [class]="ui.td + ' text-zinc-600 dark:text-zinc-400'">{{ customer.last }}</td></tr>
          }
        </tbody>
      </table></div>
    </section>`,
})
export class SampleCustomers extends SamplePage {
  protected readonly segments = ['all', 'vip', 'returning', 'new', 'atRisk'] as const;
  protected readonly segmentTones = SEGMENT_TONES;
  protected readonly segment = signal<'all' | Segment>('all');
  protected readonly rows = computed(() => SAMPLE_CUSTOMERS.filter(customer => this.segment() === 'all' || customer.segment === this.segment()));
  constructor() { super(); this.title('customers'); }
}

@Component({
  selector: 'crm-sample-products', imports: [CrmTable, ToneBadge, Icon], host: { class: 'mx-auto block max-w-7xl' },
  template: `
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div><h1 [class]="ui.h1">{{ copy().nav.products }}</h1><p [class]="ui.muted">{{ copy().products.intro }}</p></div>
      <div [class]="ui.segmented" role="group" [attr.aria-label]="copy().products.layout">
        <button type="button" [class]="ui.segment + ' inline-flex items-center gap-1.5'" [attr.aria-pressed]="!asList()" (click)="asList.set(false)"><crm-icon name="grid" class="size-4" />{{ copy().products.grid }}</button>
        <button type="button" [class]="ui.segment + ' inline-flex items-center gap-1.5'" [attr.aria-pressed]="asList()" (click)="asList.set(true)"><crm-icon name="menu" class="size-4" />{{ copy().products.list }}</button>
      </div>
    </div>${SAMPLE_NOTE}
    <div class="mt-6 grid gap-4 sm:grid-cols-3">
      <div [class]="ui.card + ' flex items-center gap-4 p-5'"><span class="inline-flex size-11 items-center justify-center rounded-lg" [class]="tones.blue"><crm-icon name="box" /></span><div><p [class]="ui.muted">{{ copy().products.available }}</p><p class="text-xl font-semibold">157</p></div></div>
      <div [class]="ui.card + ' flex items-center gap-4 p-5'"><span class="inline-flex size-11 items-center justify-center rounded-lg" [class]="tones.amber"><crm-icon name="alert" /></span><div><p [class]="ui.muted">{{ copy().products.belowReorder }}</p><p class="text-xl font-semibold">4</p></div></div>
      <div [class]="ui.card + ' flex items-center gap-4 p-5'"><span class="inline-flex size-11 items-center justify-center rounded-lg" [class]="tones.emerald"><crm-icon name="truck" /></span><div><p [class]="ui.muted">{{ copy().products.incoming }}</p><p class="text-xl font-semibold">60 · 30.10</p></div></div>
    </div>
    @if (asList()) {
      <section [class]="ui.card + ' mt-4 overflow-hidden'"><div [class]="ui.tableWrap"><table crmTable [class]="ui.table">
        <thead><tr><th scope="col" [class]="ui.th">{{ copy().products.product }}</th><th scope="col" [class]="ui.th">{{ copy().products.category }}</th><th scope="col" [class]="ui.thEnd">{{ copy().products.price }}</th><th scope="col" [class]="ui.th + ' min-w-48'">{{ copy().products.stock }}</th><th scope="col" [class]="ui.thEnd">{{ copy().products.availableShort }}</th><th scope="col" [class]="ui.thEnd">{{ copy().products.reserved }}</th></tr></thead>
        <tbody>
          @for (product of products; track product.sku) {
            <tr><td [class]="ui.td"><span class="block font-medium">{{ product.name }}</span><span class="block text-xs text-zinc-600 dark:text-zinc-400">{{ product.sku }}</span></td><td [class]="ui.td">{{ product.category }}</td><td [class]="ui.tdEnd">{{ price(product.price) }}</td>
              <td [class]="ui.td"><div class="h-1.5 rounded-full bg-zinc-200 dark:bg-zinc-700"><div class="h-1.5 w-(--bar-size) rounded-full" [class]="bars[state(product)]" [style.--bar-size]="percent(product)"></div></div><div class="mt-1.5"><crm-tone-badge [label]="copy().stock[state(product)]" [tone]="stockTones[state(product)]" /></div></td>
              <td [class]="ui.tdEnd + ' font-semibold'">{{ product.stock - product.reserved }}</td><td [class]="ui.tdEnd + ' text-zinc-600 dark:text-zinc-400'">{{ product.reserved }}</td></tr>
          }
        </tbody>
      </table></div></section>
    } @else {
      <ul class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @for (product of products; track product.sku) {
          <li [class]="ui.card + ' flex flex-col overflow-hidden'">
            <div class="flex h-36 items-center justify-center bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400" aria-hidden="true"><crm-icon name="flask" class="size-14" /></div>
            <div class="flex flex-1 flex-col p-4">
              <div class="flex items-start justify-between gap-2"><div><h2 class="font-semibold leading-snug">{{ product.name }}</h2><p class="text-xs text-zinc-600 dark:text-zinc-400">{{ product.sku }} · {{ product.category }}</p></div><p class="font-semibold tabular-nums">{{ price(product.price) }}</p></div>
              <div class="mt-4"><div class="mb-1 flex flex-wrap justify-between gap-1 text-xs"><crm-tone-badge [label]="copy().stock[state(product)]" [tone]="stockTones[state(product)]" /><span class="text-zinc-600 dark:text-zinc-400">{{ copy().products.availableReserved.replace('{available}', '' + (product.stock - product.reserved)).replace('{reserved}', '' + product.reserved) }}</span></div>
                <div class="h-1.5 rounded-full bg-zinc-200 dark:bg-zinc-700"><div class="h-1.5 w-(--bar-size) rounded-full" [class]="bars[state(product)]" [style.--bar-size]="percent(product)"></div></div></div>
              <p class="mt-3 text-xs text-zinc-600 dark:text-zinc-400">{{ copy().products.sold.replace('{count}', '' + product.sold) }}</p>
            </div>
          </li>
        }
      </ul>
    }`,
})
export class SampleProducts extends SamplePage {
  protected readonly products = SAMPLE_PRODUCTS;
  protected readonly tones = TONES;
  protected readonly bars = STOCK_BARS;
  protected readonly stockTones = STOCK_TONES;
  protected readonly asList = signal(false);
  protected readonly state = stockState;
  protected readonly percent = stockPercent;
  constructor() { super(); this.title('products'); }
}

@Component({
  selector: 'crm-sample-audit', imports: [CrmTable, Icon, UserLabel], host: { class: 'mx-auto block max-w-7xl' },
  template: `
    <nav [class]="ui.crumb" [attr.aria-label]="copy().breadcrumb">{{ copy().navGroups.administration }} / {{ copy().nav.audit }}</nav>
    <h1 [class]="ui.h1">{{ copy().nav.audit }}</h1><p [class]="ui.muted">{{ copy().audit.intro }}</p>${SAMPLE_NOTE}
    <section [class]="ui.card + ' mt-6 overflow-hidden'"><div [class]="ui.tableWrap"><table crmTable [class]="ui.table">
      <thead><tr><th scope="col" [class]="ui.th">{{ copy().audit.when }}</th><th scope="col" [class]="ui.th">{{ copy().audit.actor }}</th><th scope="col" [class]="ui.th">{{ copy().audit.event }}</th><th scope="col" [class]="ui.th">{{ copy().audit.target }}</th></tr></thead>
      <tbody>
        @for (entry of entries; track $index) {
          <tr><td [class]="ui.td + ' whitespace-nowrap text-zinc-600 dark:text-zinc-400'">{{ entry.when }}</td><td [class]="ui.td"><crm-user-label [text]="entry.actor" [roles]="[entry.role]" /></td><td [class]="ui.td"><span class="inline-flex items-center gap-2"><span class="size-2 rounded-full" [class]="tones[entry.tone]" aria-hidden="true"></span>{{ copy().audit.events[entry.event] }}</span></td><td [class]="ui.td + ' font-medium'">{{ entry.target }}</td></tr>
        }
      </tbody>
    </table></div></section>
    <p [class]="ui.info + ' mt-4'"><crm-icon name="info" class="size-4" />{{ copy().audit.notBuilt }}</p>`,
})
export class SampleAudit extends SamplePage {
  protected readonly entries = SAMPLE_AUDIT;
  protected readonly tones = TONES;
  constructor() { super(); this.title('audit'); }
}

@Component({
  selector: 'crm-sample-integrations', imports: [Icon, ToneBadge], host: { class: 'mx-auto block max-w-7xl' },
  template: `
    <h1 [class]="ui.h1">{{ copy().nav.integrations }}</h1><p [class]="ui.muted">{{ copy().integrations.intro }}</p>${SAMPLE_NOTE}
    <ul class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      @for (item of items; track item.key) {
        <li [class]="ui.card + ' flex flex-col p-5'">
          <div class="flex items-start justify-between"><span class="inline-flex size-12 items-center justify-center rounded-xl text-base font-bold" [class]="tones[item.tone]" aria-hidden="true">{{ item.name.slice(0, 2) }}</span><crm-tone-badge [label]="copy().states[item.state]" [tone]="item.state === 'connected' ? 'green' : item.state === 'partial' ? 'amber' : 'zinc'" /></div>
          <h2 class="mt-4 font-semibold">{{ item.name }}</h2>
          <p class="text-xs font-medium uppercase tracking-wide text-zinc-600 dark:text-zinc-400">{{ copy().kinds[item.kind] }}</p>
          <p class="mt-2 flex-1 text-sm text-zinc-600 dark:text-zinc-400">{{ copy().integrations.descriptions[item.key] }}</p>
          <p class="mt-4 flex items-center gap-1.5 border-t border-zinc-100 pt-4 text-xs text-zinc-600 dark:border-zinc-800 dark:text-zinc-400"><crm-icon name="lock" class="size-3.5" />{{ copy().integrations.rootManages }}</p>
        </li>
      }
    </ul>`,
})
export class SampleIntegrations extends SamplePage {
  protected readonly tones = TONES;
  protected readonly items = [
    { key: 'woocommerce', name: 'WooCommerce', kind: 'store', state: 'connected', tone: 'violet' },
    { key: 'prom', name: 'Prom.ua', kind: 'marketplace', state: 'partial', tone: 'orange' },
    { key: 'openai', name: 'OpenAI', kind: 'ai', state: 'connected', tone: 'emerald' },
    { key: 'anthropic', name: 'Anthropic', kind: 'ai', state: 'untested', tone: 'amber' },
    { key: 'gemini', name: 'Gemini', kind: 'ai', state: 'disabled', tone: 'sky' },
  ] as const;
  constructor() { super(); this.title('integrations'); }
}
