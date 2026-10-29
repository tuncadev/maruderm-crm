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
import { SalesChart } from '../../shared/sales-chart';
import {
  money, SAMPLE_AUDIT, SAMPLE_SALES, SAMPLE_CUSTOMERS, SAMPLE_PRODUCTS, SEGMENT_TONES, stockPercent, stockState, STOCK_BARS, STOCK_TONES, type Segment,
} from '../../shared/sample-data';

// Static design screens for modules that are not connected yet. Every one is labelled as sample data.
@Directive()
abstract class SamplePage {
  protected readonly locale = inject(LocaleService);
  protected readonly ui = UI;
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected price(value: number): string { return money(value, this.locale.language()); }
  protected title(key: 'customers' | 'products' | 'audit' | 'reports'): void {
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
  selector: 'crm-sample-reports', imports: [CrmTable, SalesChart], host: { class: 'mx-auto block max-w-7xl' },
  template: `
    <h1 [class]="ui.h1">{{ copy().nav.reports }}</h1><p [class]="ui.muted">{{ copy().reports.intro }}</p>${SAMPLE_NOTE}
    <section [class]="ui.card + ' mt-6 p-5'" aria-labelledby="report-sales">
      <h2 id="report-sales" [class]="ui.h2">{{ copy().overview.salesTitle }}</h2><p [class]="ui.muted">{{ copy().overview.salesHint }}</p>
      <crm-sales-chart class="mt-4" [days]="sales.days" [current]="sales.current" [previous]="sales.previous" [label]="copy().overview.salesChartLabel" [currentLabel]="copy().overview.thisPeriod" [previousLabel]="copy().overview.previousPeriod" />
    </section>
    <section [class]="ui.card + ' mt-4 overflow-hidden'" aria-labelledby="report-products">
      <h2 id="report-products" [class]="ui.h2 + ' p-5 pb-3'">{{ copy().reports.topProducts }}</h2>
      <div [class]="ui.tableWrap"><table crmTable [class]="ui.table">
        <thead><tr><th scope="col" [class]="ui.th">{{ copy().products.product }}</th><th scope="col" [class]="ui.th">{{ copy().products.category }}</th><th scope="col" [class]="ui.thEnd">{{ copy().reports.sold }}</th><th scope="col" [class]="ui.thEnd">{{ copy().reports.revenue }}</th></tr></thead>
        <tbody>@for (product of top; track product.sku) { <tr><td [class]="ui.td + ' font-medium'">{{ product.name }}</td><td [class]="ui.td">{{ product.category }}</td><td [class]="ui.tdEnd">{{ product.sold }}</td><td [class]="ui.tdEnd + ' font-medium'">{{ price(product.sold * product.price) }}</td></tr> }</tbody>
      </table></div>
    </section>`,
})
export class SampleReports extends SamplePage {
  protected readonly sales = SAMPLE_SALES;
  protected readonly top = [...SAMPLE_PRODUCTS].sort((a, b) => b.sold * b.price - a.sold * a.price).slice(0, 5);
  constructor() { super(); this.title('reports'); }
}
