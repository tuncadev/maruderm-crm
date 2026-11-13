import { Component, computed, effect, inject, input, signal } from '@angular/core';
import { LocaleService } from '../core/locale';
import type { ReportDay } from '../core/orders';
import { TRANSLATIONS } from '../../i18n/catalog';
import { orderMoney } from './order-format';
import { sourceName } from './order-sources';
import { StatusLabels } from './status-labels';

/** Calendar dates are Kyiv reporting days; UTC parsing keeps their labels stable across browser timezones. */
@Component({
  selector: 'crm-report-calendar',
  host: { class: 'relative block', '(pointerleave)': 'leave()', '(focusout)': 'blur($event)', '(keydown.escape)': 'close()' },
  template: `
    <p class="mb-4 text-xs text-zinc-600 dark:text-zinc-400">{{ text().calendarHint }}</p>
    <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
      @for (month of months(); track month.key) {
        <section [attr.aria-label]="month.label">
          <h3 class="mb-2 text-sm font-semibold">{{ month.label }}</h3>
          <div class="grid grid-cols-7 gap-1">
            @for (label of weekdays(); track $index) { <span class="py-1 text-center text-xs text-zinc-600 dark:text-zinc-400" aria-hidden="true">{{ label }}</span> }
            @for (day of month.cells; track $index) {
              @if (day) {
                <button type="button" class="flex min-h-10 min-w-6 flex-col items-center justify-center rounded-sm border text-xs outline-offset-2 focus-visible:outline-2 focus-visible:outline-blue-600" [class]="shade(day.orderCount)" [attr.aria-label]="dayLabel(day)" [attr.aria-expanded]="active()?.date === day.date" (pointerenter)="show(day, $event)" (focus)="show(day, $event)" (click)="pin(day, $event)">
                  <span>{{ day.date.slice(8) }}</span>
                  <span class="font-semibold tabular-nums">{{ day.orderCount || '·' }}</span>
                </button>
              } @else { <span aria-hidden="true"></span> }
            }
          </div>
        </section>
      }
    </div>
    <div class="mt-4 flex flex-wrap items-center gap-2 text-xs text-zinc-600 dark:text-zinc-400">
      <span>{{ text().calendarLess }}</span>
      @for (level of legend; track $index) { <span class="h-4 w-6 rounded-sm border" [class]="level" aria-hidden="true"></span> }
      <span>{{ text().calendarMore }}</span>
    </div>
    @if (active(); as day) {
      <aside data-report-popup class="absolute left-(--day-left) top-(--day-top) z-20 max-h-96 w-80 max-w-full overflow-y-auto rounded-lg border border-zinc-300 bg-white p-3 text-sm text-zinc-900 shadow-xl dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-100" [style.--day-left]="left() + 'px'" [style.--day-top]="top() + 'px'" aria-live="polite" aria-atomic="true">
        <div class="flex items-start justify-between gap-2">
          <div><p class="font-semibold">{{ date(day.date) }}</p><p class="mt-1 text-xs">{{ count(day.orderCount) }} · {{ money(day.value) }}</p></div>
          <button type="button" class="flex size-6 shrink-0 items-center justify-center rounded-sm text-lg focus-visible:outline-2 focus-visible:outline-blue-600" [attr.aria-label]="text().calendarClose" (click)="close()">×</button>
        </div>
        @if (!day.orderCount) { <p class="mt-3 text-xs text-zinc-600 dark:text-zinc-400">{{ text().calendarEmpty }}</p> }
        <ul class="mt-2 divide-y divide-zinc-200 dark:divide-zinc-700">
          @for (order of day.orders; track $index) {
            <li class="py-2">
              <div class="flex justify-between gap-2 font-medium"><span class="wrap-anywhere">#{{ order.number }}</span><span class="shrink-0 tabular-nums">{{ money(order.total) }}</span></div>
              <p class="mt-0.5 text-xs text-zinc-600 dark:text-zinc-400">{{ source(order.source) }} · {{ status(order.statusKey) }}</p>
              @for (product of order.products; track $index) { <p class="mt-1 text-xs wrap-anywhere">{{ product.quantity }} × {{ product.name }}</p> }
              @if (order.productCount > order.products.length) { <p class="mt-1 text-xs">{{ text().calendarMoreProducts.replace('{count}', '' + (order.productCount - order.products.length)) }}</p> }
            </li>
          }
        </ul>
        @if (day.orderCount > day.orders.length) { <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">{{ text().calendarPreview.replace('{shown}', '' + day.orders.length).replace('{count}', '' + day.orderCount) }}</p> }
      </aside>
    }
  `,
})
export class ReportCalendar {
  readonly days = input.required<readonly ReportDay[]>();
  readonly currency = input.required<string>();
  readonly storeName = input('');
  private readonly locale = inject(LocaleService);
  private readonly labels = inject(StatusLabels);
  protected readonly text = computed(() => TRANSLATIONS[this.locale.language()].administrator.reportsData);
  protected readonly active = signal<ReportDay | null>(null);
  protected readonly left = signal(0);
  protected readonly top = signal(0);
  private pinned = false;
  constructor() { effect(() => { this.days(); this.close(); }); }
  protected readonly legend = ['border-zinc-300 bg-transparent dark:border-zinc-600', 'border-blue-300 bg-blue-100 text-blue-950', 'border-blue-400 bg-blue-300 text-blue-950', 'border-blue-600 bg-blue-600 text-white', 'border-blue-800 bg-blue-800 text-white'];
  private readonly max = computed(() => Math.max(1, ...this.days().map(day => day.orderCount)));
  protected readonly weekdays = computed(() => {
    const format = new Intl.DateTimeFormat(this.locale.language(), { weekday: 'narrow', timeZone: 'UTC' });
    return Array.from({ length: 7 }, (_, index) => format.format(new Date(Date.UTC(2026, 0, 5 + index))));
  });
  protected readonly months = computed(() => {
    const months = new Map<string, { key: string; label: string; cells: (ReportDay | null)[] }>();
    const format = new Intl.DateTimeFormat(this.locale.language(), { month: 'long', year: 'numeric', timeZone: 'UTC' });
    for (const day of this.days()) {
      const key = day.date.slice(0, 7);
      const date = new Date(day.date + 'T12:00:00Z');
      if (!months.has(key)) months.set(key, { key, label: format.format(date), cells: Array.from({ length: (date.getUTCDay() + 6) % 7 }, () => null) });
      months.get(key)!.cells.push(day);
    }
    return [...months.values()];
  });
  protected shade(count: number): string { return this.legend[count ? Math.ceil(count / this.max() * 4) : 0]; }
  protected date(day: string): string { return new Intl.DateTimeFormat(this.locale.language(), { dateStyle: 'full', timeZone: 'UTC' }).format(new Date(day + 'T12:00:00Z')); }
  protected money(value: string): string { return orderMoney(value, this.currency(), this.locale.language()); }
  protected count(value: number): string { return this.text().ordersCount.replace('{count}', new Intl.NumberFormat(this.locale.language()).format(value)); }
  protected dayLabel(day: ReportDay): string { return `${this.date(day.date)}: ${this.count(day.orderCount)}, ${this.money(day.value)}`; }
  protected source(key: string): string { return sourceName(key, this.storeName()); }
  protected status(key: string): string { return this.labels.label('order', key); }
  protected show(day: ReportDay, event: Event): void {
    if (event.type === 'focus') this.pinned = false;
    if (this.pinned) return;
    const button = event.currentTarget as HTMLElement;
    const root = button.closest('crm-report-calendar')!.getBoundingClientRect();
    const cell = button.getBoundingClientRect();
    this.left.set(Math.max(0, Math.min(cell.left - root.left, root.width - 320)));
    this.top.set(cell.bottom - root.top + 4);
    this.active.set(day);
  }
  protected pin(day: ReportDay, event: Event): void {
    if (this.pinned && this.active()?.date === day.date) { this.close(); return; }
    this.pinned = false;
    this.show(day, event);
    this.pinned = true;
  }
  protected close(): void { this.active.set(null); this.pinned = false; }
  protected leave(): void { if (!this.pinned) this.active.set(null); }
  protected blur(event: FocusEvent): void {
    if (!(event.currentTarget as HTMLElement).contains(event.relatedTarget as Node | null)) this.close();
  }
}
