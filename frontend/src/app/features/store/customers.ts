import { DataQuality } from '../../shared/data-quality';
import { StatusLabels } from '../../shared/status-labels';
import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, ElementRef, inject, signal, viewChild } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { Branding } from '../../core/branding';
import { CustomersApi, type Customer, type CustomerDetails, type CustomerPage, type CustomerQuery, type CustomerSegment, type CustomerSort } from '../../core/customers';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon, type IconName } from '../../shared/icon';
import { orderDate, orderMoney } from '../../shared/order-format';
import { ORDER_SOURCES, sourceLogo, sourceName } from '../../shared/order-sources';
import { CrmTable } from '../../shared/table';
import { ORDER_TONES, ToneBadge } from '../../shared/tone-badge';
import { UI, type Tone } from '../../shared/ui';

const SEGMENTS: readonly CustomerSegment[] = ['vip', 'atRisk', 'new', 'returning', 'oneTime'];
const SEGMENT_TONES: Record<CustomerSegment, Tone> = { vip: 'violet', atRisk: 'orange', new: 'green', returning: 'blue', oneTime: 'zinc' };
const SOURCES = ORDER_SOURCES;
/** Columns that open in descending order on their first click (largest or most recent first). */
type Filters = Required<Pick<CustomerQuery, 'search' | 'segment' | 'source' | 'sort' | 'direction'>>;
const DESC_FIRST: readonly CustomerSort[] = ['orders', 'spend', 'first', 'last'];

// Live customer directory for Root and Administrator, derived read-only from website, Prom.ua and Rozetka orders.
@Component({
  selector: 'crm-customers',
  imports: [DataQuality, Icon, CrmTable, ToneBadge],
  templateUrl: './customers.html',
  host: { class: 'block w-full' },
})
export class Customers {
  protected readonly labels = inject(StatusLabels);
  private readonly locale = inject(LocaleService);
  private readonly api = inject(CustomersApi);
  private readonly branding = inject(Branding);
  protected readonly ui = UI;
  protected readonly segments = SEGMENTS;
  protected readonly segmentTones = SEGMENT_TONES;
  protected readonly orderTones = ORDER_TONES;
  protected readonly sources = SOURCES;
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly admin = computed(() => TRANSLATIONS[this.locale.language()].administrator);
  protected readonly text = computed(() => this.admin().customersData);
  protected readonly data = signal<CustomerPage | null>(null);
  protected readonly loading = signal(false);
  protected readonly failed = signal(false);
  protected readonly query = signal<Filters>({ search: '', segment: '', source: '', sort: 'spend', direction: 'desc' });
  protected readonly selected = signal<CustomerDetails | null>(null);
  protected readonly detailLoading = signal(false);
  protected readonly detailError = signal(false);
  private readonly drawerClose = viewChild<ElementRef<HTMLButtonElement>>('drawerClose');
  private opener: HTMLElement | null = null;
  private request = 0;
  private searchTimer: ReturnType<typeof setTimeout> | undefined;

  protected readonly kpis = computed(() => {
    const totals = this.data()?.totals;
    if (!totals) return [];
    const text = this.text().kpi;
    const share = (part: number, whole: number) => whole ? Math.round((part / whole) * 100) : 0;
    const change = totals.previousNew ? Math.round(((totals.new - totals.previousNew) / totals.previousNew) * 100) : null;
    const items: { key: string; label: string; value: string; icon: IconName; detail: string; change?: number | null }[] = [
      { key: 'customers', label: text.customers, value: this.number(totals.customers), icon: 'users', detail: text.customersDetail.replace('{count}', this.number(totals.buyers)) },
      { key: 'new', label: text.new, value: this.number(totals.new), icon: 'plus', detail: text.newDetail.replace('{count}', this.number(totals.previousNew)), change },
      { key: 'repeat', label: text.repeat, value: share(totals.repeat, totals.buyers) + '%', icon: 'refresh', detail: text.repeatDetail.replace('{count}', this.number(totals.repeat)) },
      { key: 'value', label: text.lifetimeValue, value: this.money(totals.lifetimeValue), icon: 'receipt', detail: text.lifetimeDetail },
      { key: 'frequency', label: text.frequency, value: this.decimal(totals.ordersPerCustomer), icon: 'cart', detail: text.frequencyDetail },
      { key: 'channels', label: text.multiChannel, value: this.number(totals.multiChannel), icon: 'globe', detail: text.multiChannelDetail },
    ];
    return items;
  });
  protected readonly columns = computed(() => {
    const text = this.text();
    const columns: { key: CustomerSort | null; label: string; end?: boolean }[] = [
      { key: 'name', label: text.customer }, { key: null, label: text.city }, { key: null, label: text.channel }, { key: null, label: text.segment },
      { key: 'orders', label: text.orders, end: true }, { key: 'spend', label: text.spend, end: true }, { key: 'first', label: text.firstOrder }, { key: 'last', label: text.lastOrder },
    ];
    return columns;
  });
  protected readonly monthMax = computed(() => Math.max(1, ...(this.data()?.months ?? []).map(month => month.new + month.returning)));

  constructor() {
    const document = inject(DOCUMENT);
    effect(() => { document.title = `${this.copy().nav.customers} | ${this.branding.name()} CRM`; });
    effect(() => { if (this.selected()) this.drawerClose()?.nativeElement.focus(); });
    void this.load(1);
  }

  protected async load(page = this.data()?.page ?? 1): Promise<void> {
    const current = ++this.request;
    this.loading.set(true);
    this.failed.set(false);
    try {
      const data = await firstValueFrom(this.api.list({ ...this.query(), page }));
      if (current === this.request) this.data.set(data);
    } catch {
      if (current === this.request) this.failed.set(true);
    } finally {
      if (current === this.request) this.loading.set(false);
    }
  }
  protected update(change: Partial<Filters>): void { this.query.update(query => ({ ...query, ...change })); void this.load(1); }
  /** Search waits for a short pause in typing before asking the server. */
  protected search(value: string): void {
    clearTimeout(this.searchTimer);
    this.searchTimer = setTimeout(() => this.update({ search: value }), 300);
  }
  protected sortBy(column: CustomerSort): void {
    const current = this.query();
    this.update(current.sort === column ? { direction: current.direction === 'asc' ? 'desc' : 'asc' } : { sort: column, direction: DESC_FIRST.includes(column) ? 'desc' : 'asc' });
  }
  protected ariaSort(column: CustomerSort): 'ascending' | 'descending' | 'none' {
    const current = this.query();
    return current.sort !== column ? 'none' : current.direction === 'asc' ? 'ascending' : 'descending';
  }
  protected async open(customer: Pick<Customer, 'id'>, event: Event): Promise<void> {
    this.opener = event.currentTarget as HTMLElement;
    this.detailError.set(false);
    this.detailLoading.set(true);
    try { this.selected.set(await firstValueFrom(this.api.get(customer.id))); }
    catch { this.detailError.set(true); }
    finally { this.detailLoading.set(false); }
  }
  protected close(): void { this.selected.set(null); this.detailError.set(false); this.opener?.focus(); }

  protected segmentLabel(segment: CustomerSegment): string { return this.text().segments[segment]; }
  protected sourceName(key: string): string { return sourceName(key, this.branding.name()); }
  protected readonly sourceLogo = sourceLogo;
  protected channels(sources: string[]): string { return sources.map(source => this.sourceName(source)).join(', '); }
  protected status(key: string): string { return this.labels.label('order', key); }
  protected money(value: string | number, currency = this.data()?.currency || 'UAH'): string { return orderMoney(value, currency, this.locale.language()); }
  protected number(value: number): string { return new Intl.NumberFormat(this.locale.language()).format(value); }
  protected decimal(value: number): string { return new Intl.NumberFormat(this.locale.language(), { maximumFractionDigits: 1 }).format(value); }
  protected date(value: string | null): string { return orderDate(value, this.locale.language(), false); }
  protected month(value: string): string { return new Intl.DateTimeFormat(this.locale.language(), { month: 'short', timeZone: 'UTC' }).format(new Date(value + '-15T12:00:00Z')); }
  /** Bar size relative to the largest item in the list. */
  protected bar(value: number, values: number[]): string { const top = Math.max(...values, 0); return (top ? Math.max(2, Math.round((value / top) * 100)) : 0) + '%'; }
  protected counts(items: { count: number }[]): number[] { return items.map(item => item.count); }
  protected height(value: number): string { return Math.round((value / this.monthMax()) * 100) + '%'; }
  /** Average spend per counted order for the drawer. */
  protected average(customer: CustomerDetails): string { return this.money(customer.purchases ? Number(customer.spend) / customer.purchases : 0); }
}
