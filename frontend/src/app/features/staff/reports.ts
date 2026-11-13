import { DataQuality } from '../../shared/data-quality';
import { StatusLabels } from '../../shared/status-labels';
import { DOCUMENT } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { OrdersApi, type OrderReport, type ReportTotals } from '../../core/orders';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon, type IconName } from '../../shared/icon';
import { orderMoney } from '../../shared/order-format';
import { sourceBar, sourceLogo, sourceName } from '../../shared/order-sources';
import { SalesChart } from '../../shared/sales-chart';
import { CrmTable } from '../../shared/table';
import { ORDER_TONES, ToneBadge } from '../../shared/tone-badge';
import { UI } from '../../shared/ui';

type Preset = 7 | 30 | 90 | 365;
type Kpi = 'sales' | 'orders' | 'average' | 'items' | 'paid' | 'lost';
const PRESETS: readonly Preset[] = [7, 30, 90, 365];
const WEEKDAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;
/** Today's calendar date in Kyiv, the timezone every order date is reported in. */
const kyivToday = (): string => new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Kyiv' }).format(new Date());
const shiftDate = (date: string, days: number): string => new Date(Date.parse(date + 'T12:00:00Z') + days * 86_400_000).toISOString().slice(0, 10);

// Live Administrator Reports over WooCommerce, Prom.ua and Rozetka orders (read-only), for any range up to a year,
// each figure compared with the range of the same length just before it.
@Component({
  selector: 'crm-staff-reports',
  imports: [DataQuality, Icon, SalesChart, CrmTable, ToneBadge],
  templateUrl: './reports.html',
  host: { class: 'block w-full' },
})
export class StaffReports {
  protected paymentMethod(value: string): string { return this.labels.label('method', value); }
  protected readonly labels = inject(StatusLabels);
  private readonly locale = inject(LocaleService);
  private readonly orders = inject(OrdersApi);
  private readonly branding = inject(Branding);
  protected readonly ui = UI;
  protected readonly orderTones = ORDER_TONES;
  protected readonly presets = PRESETS;
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly admin = computed(() => TRANSLATIONS[this.locale.language()].administrator);
  protected readonly text = computed(() => this.admin().reportsData);
  protected readonly preset = signal<Preset | null>(30);
  protected readonly from = signal(shiftDate(kyivToday(), -29));
  protected readonly to = signal(kyivToday());
  protected readonly today = kyivToday();
  protected readonly currency = signal('UAH');
  protected readonly report = signal<OrderReport | null>(null);
  protected readonly loading = signal(false);
  protected readonly failed = signal(false);
  protected readonly rangeError = signal('');
  private request = 0;

  protected readonly range = computed(() => {
    const data = this.report();
    if (!data) return { current: '', previous: '' };
    const format = new Intl.DateTimeFormat(this.locale.language(), { dateStyle: 'medium', timeZone: data.timezone });
    const span = (from: string, until: string) => `${format.format(new Date(from))} – ${format.format(new Date(until))}`;
    return { current: span(data.from, data.until), previous: span(data.previousFrom, data.previousUntil) };
  });
  protected readonly kpis = computed(() => {
    const data = this.report();
    const text = this.text().kpi;
    if (!data) return [];
    const { current: now, previous: before } = data;
    const share = (part: number, whole: number) => whole ? Math.round((part / whole) * 100) : 0;
    const items: { key: Kpi; label: string; value: string; icon: IconName; change: number | null; detail: string; lowerIsBetter?: boolean }[] = [
      { key: 'sales', label: text.sales, value: this.money(now.value), icon: 'trend', change: this.change(Number(now.value), Number(before.value)), detail: this.text().salesBasis },
      { key: 'orders', label: text.orders, value: this.number(now.orders), icon: 'cart', change: this.change(now.orders, before.orders), detail: text.ordersDetail.replace('{count}', this.number(now.sales)) },
      { key: 'average', label: text.average, value: this.money(now.average), icon: 'receipt', change: this.change(Number(now.average), Number(before.average)), detail: text.averageDetail },
      { key: 'items', label: text.items, value: this.number(now.items), icon: 'box', change: this.change(now.items, before.items), detail: text.itemsDetail.replace('{count}', this.perOrder(now)) },
      { key: 'paid', label: text.paid, value: share(now.paid, now.sales) + '%', icon: 'card', change: null, detail: text.paidDetail.replace('{paid}', this.number(now.paid)).replace('{count}', this.number(now.sales)) },
      { key: 'lost', label: text.lost, value: share(now.lost, now.orders) + '%', icon: 'alert', change: null, detail: text.lostDetail.replace('{lost}', this.number(now.lost)).replace('{count}', this.number(now.orders)), lowerIsBetter: true },
    ];
    return items;
  });
  /** Daily values with a date label on about seven ticks, so long ranges stay readable. */
  protected readonly chart = computed(() => {
    const daily = this.report()?.daily ?? [];
    const format = new Intl.DateTimeFormat(this.locale.language(), { day: 'numeric', month: 'short', timeZone: 'UTC' });
    const step = Math.max(1, Math.ceil(daily.length / 7));
    return {
      days: daily.map((point, index) => index % step === 0 || index === daily.length - 1 ? format.format(new Date(point.date + 'T12:00:00Z')) : ''),
      current: daily.map(point => Number(point.value)), previous: daily.map(point => Number(point.previous)),
      details: daily.map((point, index) => ({
        date: new Intl.DateTimeFormat(this.locale.language(), { dateStyle: 'full', timeZone: 'UTC' }).format(new Date(point.date + 'T12:00:00Z')),
        value: this.money(point.value), previous: this.money(point.previous),
        previousDate: new Intl.DateTimeFormat(this.locale.language(), { dateStyle: 'medium', timeZone: 'UTC' }).format(new Date(shiftDate(this.report()!.previousFrom.slice(0, 10), index) + 'T12:00:00Z')),
      })),
    };
  });
  protected readonly totalValue = computed(() => Number(this.report()?.current.value ?? 0));
  protected readonly weekdays = computed(() => (this.report()?.weekdays ?? []).map((day, index) => ({ ...day, label: this.admin().overviewData.insights.days[WEEKDAYS[index]] })));
  protected readonly returningShare = computed(() => {
    const customers = this.report()?.customers;
    return customers?.named ? Math.round((customers.returning / customers.named) * 100) : 0;
  });

  constructor() {
    const document = inject(DOCUMENT);
    effect(() => { document.title = `${this.copy().nav.reports} | ${this.branding.name()} CRM`; });
    void this.load();
  }

  protected choose(preset: Preset): void {
    this.preset.set(preset);
    this.to.set(kyivToday());
    this.from.set(shiftDate(kyivToday(), 1 - preset));
    void this.load();
  }
  /** Custom range: From on or before To, no future dates, at most a year. */
  protected applyRange(from: string, to: string): void {
    const longest = shiftDate(to, -365);
    if (!from || !to || from > to || to > kyivToday()) { this.rangeError.set(this.admin().rangeInvalid); return; }
    if (from < longest) { this.rangeError.set(this.text().rangeTooLong); return; }
    this.rangeError.set('');
    this.preset.set(null);
    this.from.set(from);
    this.to.set(to);
    void this.load();
  }
  protected setCurrency(currency: string): void { this.currency.set(currency); void this.load(); }

  /** Pan the loaded interval, keeping its length and clamping its end to today. */
  protected shiftChart(days: number): void {
    const data = this.report();
    if (!data || this.loading()) return;
    const from = data.from.slice(0, 10);
    const to = data.until.slice(0, 10);
    const available = Math.round((Date.parse(kyivToday()) - Date.parse(to)) / 86_400_000);
    const shift = Math.min(days, available);
    if (shift) this.applyRange(shiftDate(from, shift), shiftDate(to, shift));
  }
  protected chartStep(): number { return Math.max(1, Math.round((this.report()?.daily.length ?? 1) / 4)); }
  protected chartAtToday(): boolean { return (this.report()?.until.slice(0, 10) ?? '') >= kyivToday(); }

  protected async load(): Promise<void> {
    const current = ++this.request;
    this.loading.set(true);
    this.failed.set(false);
    try {
      const data = await firstValueFrom(this.orders.report(this.from(), this.to(), this.currency()));
      if (current === this.request) this.report.set(data);
    } catch (error) {
      if (current !== this.request) return;
      this.report.set(null);
      if (error instanceof HttpErrorResponse && error.status === 422) this.rangeError.set(this.text().rangeTooLong);
      else this.failed.set(true);
    } finally {
      if (current === this.request) this.loading.set(false);
    }
  }

  protected sourceName(key: string): string { return sourceName(key, this.branding.name()); }
  protected readonly sourceLogo = sourceLogo;
  protected readonly sourceBar = sourceBar;
  protected status(key: string): string { return this.labels.label('order', key); }
  protected money(value: string | number): string { return orderMoney(value, this.report()?.currency || this.currency(), this.locale.language()); }
  protected number(value: number): string { return new Intl.NumberFormat(this.locale.language()).format(value); }
  /** Share of this period's total sales, as a whole percentage. */
  protected share(value: string | number): string { const total = this.totalValue(); return (total ? Math.round((Number(value) / total) * 100) : 0) + '%'; }
  protected average(value: string, count: number): string { return this.money(count ? Number(value) / count : 0); }
  /** Bar width relative to the largest item in the list. */
  protected bar(value: string | number, values: number[]): string { const top = Math.max(...values, 0); return (top ? Math.max(2, Math.round((Number(value) / top) * 100)) : 0) + '%'; }
  protected values(items: { value: string }[]): number[] { return items.map(item => Number(item.value)); }
  /** Signed change label, such as "+12%"; null when the previous period has nothing to compare with. */
  protected changeLabel(change: number): string { return (change > 0 ? '+' : '') + this.number(change) + '%'; }
  private change(now: number, before: number): number | null { return before > 0 ? Math.round(((now - before) / before) * 100) : null; }
  private perOrder(totals: ReportTotals): string { return new Intl.NumberFormat(this.locale.language(), { maximumFractionDigits: 1 }).format(totals.sales ? totals.items / totals.sales : 0); }
}
