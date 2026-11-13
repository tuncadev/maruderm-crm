import { Component, computed, effect, inject, input, signal } from '@angular/core';
import { LocaleService } from '../core/locale';
import type { ReportHeatCell, ReportVisits } from '../core/orders';
import { TRANSLATIONS } from '../../i18n/catalog';
import { orderMoney } from './order-format';
import { sourceName } from './order-sources';
import { StatusLabels } from './status-labels';

const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;

/** Repeated weekdays in the selected interval are grouped together, in Kyiv reporting time. */
@Component({
  selector: 'crm-report-heatmap',
  host: { class: 'relative block', '(pointerleave)': 'leave()', '(focusout)': 'blur($event)', '(keydown.escape)': 'close()' },
  template: `
    <div class="overflow-x-auto">
      <table class="w-full border-separate border-spacing-1 text-xs">
        <caption class="sr-only">{{ insight().heatmapHint }}</caption>
        <thead><tr>
          <th scope="col" class="pe-2 text-start">{{ insight().weekday }}</th>
          @for (hour of hours; track hour) { <th scope="col" class="font-normal text-zinc-600 dark:text-zinc-400">@if (hour % 3 === 0) { {{ hour }}:00 } @else { <span class="sr-only">{{ hour }}:00</span> }</th> }
          <th scope="col" class="ps-2 text-end">{{ comparison() ? text().visitsOrders : text().orders }}</th>
        </tr></thead>
        <tbody>
          @for (row of cells(); track $index; let day = $index) {
            <tr><th scope="row" class="pe-2 text-start font-medium">{{ dayLabel(day) }}</th>
              @for (cell of row; track $index; let hour = $index) {
                <td class="p-0">
                  <button type="button" class="flex w-full items-center justify-center rounded-sm border font-medium tabular-nums outline-offset-2 focus-visible:outline-2 focus-visible:outline-blue-600" [class]="comparison() ? 'h-14 min-w-16 flex-col gap-1 ' + comparisonShade(day, hour, cell.count) : 'h-7 min-w-6 ' + shade(cell.count)" [attr.aria-label]="cellLabel(day, hour, cell)" [attr.aria-expanded]="active()?.day === day && active()?.hour === hour" (pointerenter)="show(day, hour, cell, $event)" (focus)="show(day, hour, cell, $event)" (click)="pin(day, hour, cell, $event)">
                    @if (comparison()) { <span aria-hidden="true">{{ text().visits }} {{ visitsAt(day, hour) === null ? '—' : number(visitsAt(day, hour)!) }}</span><span aria-hidden="true">{{ text().orders }} {{ number(cell.count) }}</span> }
                    @else { <span aria-hidden="true">{{ cell.count ? number(cell.count) : '' }}</span> }
                  </button>
                </td>
              }
              <td class="ps-2 text-end font-semibold tabular-nums">@if (comparison()) { <span class="block">{{ visitTotals() ? number(visitTotals()![day]) : '—' }}</span> }{{ number(totals()[day]) }}</td>
            </tr>
          }
        </tbody>
      </table>
    </div>
    <div class="mt-3 flex flex-wrap items-center justify-between gap-3 text-xs">
      <p>@if (busiest(); as peak) { {{ text().heatmapBusiest.replace('{day}', peak.days).replace('{count}', number(peak.count)) }} }</p>
      <div class="flex items-center gap-2 text-zinc-600 dark:text-zinc-400"><span>{{ comparison() ? text().ratioLess : text().calendarLess }}</span>@for (level of comparison() ? blueColors : colors; track $index) { <span class="h-4 w-6 rounded-sm border" [class]="level" aria-hidden="true"></span> }<span>{{ comparison() ? text().ratioMore : text().calendarMore }}</span></div>
    </div>
    @if (active(); as selected) {
      <aside data-report-popup class="absolute left-(--heat-left) top-(--heat-top) z-20 max-h-96 w-80 max-w-full overflow-y-auto rounded-lg border border-zinc-300 bg-white p-3 text-sm text-zinc-900 shadow-xl dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-100" [style.--heat-left]="left() + 'px'" [style.--heat-top]="top() + 'px'" aria-live="polite" aria-atomic="true">
        <div class="flex items-start justify-between gap-2">
          <div><p class="font-semibold">{{ dayLabel(selected.day) }} · {{ time(selected.hour) }}</p><p class="mt-1 text-xs">{{ count(selected.cell.count) }} · {{ money(selected.cell.value) }}</p></div>
          <button type="button" class="flex size-6 shrink-0 items-center justify-center rounded-sm text-lg focus-visible:outline-2 focus-visible:outline-blue-600" [attr.aria-label]="text().calendarClose" (click)="close()">×</button>
        </div>
        @if (comparison()) { <p class="mt-2 text-xs">{{ text().visits }}: {{ visitsAt(selected.day, selected.hour) === null ? '—' : number(visitsAt(selected.day, selected.hour)!) }} · {{ text().ratio }}: {{ ratioLabel(selected.day, selected.hour, selected.cell.count) }}</p> }
        <ul class="mt-2 divide-y divide-zinc-200 dark:divide-zinc-700">
          @for (order of selected.cell.orders; track $index) {
            <li class="py-2">
              <div class="flex justify-between gap-2 font-medium"><span class="wrap-anywhere">#{{ order.number }}</span><span class="shrink-0 tabular-nums">{{ money(order.total) }}</span></div>
              <p class="mt-0.5 text-xs text-zinc-600 dark:text-zinc-400">{{ source(order.source) }} · {{ status(order.statusKey) }}</p>
              @for (product of order.products; track $index) { <p class="mt-1 text-xs wrap-anywhere">{{ product.quantity }} × {{ product.name }}</p> }
              @if (order.productCount > order.products.length) { <p class="mt-1 text-xs">{{ text().calendarMoreProducts.replace('{count}', number(order.productCount - order.products.length)) }}</p> }
            </li>
          }
        </ul>
        @if (selected.cell.count > selected.cell.orders.length) { <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">{{ text().calendarPreview.replace('{shown}', number(selected.cell.orders.length)).replace('{count}', number(selected.cell.count)) }}</p> }
      </aside>
    }
  `,
})
export class ReportHeatmap {
  readonly cells = input.required<readonly (readonly ReportHeatCell[])[]>();
  readonly currency = input.required<string>();
  readonly storeName = input('');
  readonly comparison = input(false);
  readonly visits = input<ReportVisits | null>(null);
  private readonly locale = inject(LocaleService);
  private readonly labels = inject(StatusLabels);
  protected readonly text = computed(() => TRANSLATIONS[this.locale.language()].administrator.reportsData);
  protected readonly insight = computed(() => TRANSLATIONS[this.locale.language()].administrator.overviewData.insights);
  protected readonly hours = Array.from({ length: 24 }, (_, index) => index);
  protected readonly colors = ['border-zinc-500 bg-transparent', 'border-teal-700 bg-teal-600/25 text-zinc-950 dark:border-teal-400 dark:text-zinc-50', 'border-teal-700 bg-teal-600/50 text-zinc-950 dark:border-teal-400 dark:text-zinc-50', 'border-teal-700 bg-teal-600/75 text-zinc-950 dark:border-teal-400 dark:text-zinc-50', 'border-teal-700 bg-teal-600 text-zinc-950 dark:border-teal-400'];
  protected readonly blueColors = ['border-zinc-500 bg-transparent', 'border-blue-500 bg-blue-100 text-blue-950 dark:bg-blue-950 dark:text-blue-100', 'border-blue-500 bg-blue-300 text-blue-950 dark:bg-blue-900 dark:text-blue-100', 'border-blue-600 bg-blue-600 text-white', 'border-blue-800 bg-blue-800 text-white'];
  protected readonly visitTotals = computed(() => { const data = this.visits(); return data?.state === 'available' ? data.cells.map(row => row.reduce((sum, value) => sum + value, 0)) : null; });
  private readonly maxRatio = computed(() => Math.max(0, ...this.cells().flatMap((row, day) => row.map((cell, hour) => Math.min(1, this.ratioAt(day, hour, cell.count) ?? 0)))));
  protected readonly totals = computed(() => this.cells().map(row => row.reduce((total, cell) => total + cell.count, 0)));
  private readonly max = computed(() => Math.max(1, ...this.cells().flatMap(row => row.map(cell => cell.count))));
  protected readonly busiest = computed(() => {
    const count = Math.max(0, ...this.totals());
    return count ? { count, days: this.totals().flatMap((total, day) => total === count ? [this.dayLabel(day)] : []).join(', ') } : null;
  });
  protected readonly active = signal<{ day: number; hour: number; cell: ReportHeatCell } | null>(null);
  protected readonly left = signal(0);
  protected readonly top = signal(0);
  private pinned = false;
  constructor() { effect(() => { this.cells(); this.visits(); this.close(); }); }
  protected visitsAt(day: number, hour: number): number | null { const data = this.visits(); return data?.state === 'available' ? data.cells[day][hour] : null; }
  private ratioAt(day: number, hour: number, orders: number): number | null {
    const data = this.visits();
    const visits = this.visitsAt(day, hour);
    return data?.state === 'available' && !data.partial && visits ? orders / visits : null;
  }
  protected ratioLabel(day: number, hour: number, orders: number): string { const ratio = this.ratioAt(day, hour, orders); return ratio === null ? '—' : new Intl.NumberFormat(this.locale.language(), { style: 'percent', maximumFractionDigits: 1 }).format(ratio); }
  protected comparisonShade(day: number, hour: number, orders: number): string {
    const ratio = this.ratioAt(day, hour, orders);
    return this.blueColors[ratio !== null && ratio > 0 && this.maxRatio() ? Math.ceil(Math.min(1, ratio) / this.maxRatio() * 4) : 0];
  }
  protected shade(count: number): string { return this.colors[count ? Math.ceil(count / this.max() * 4) : 0]; }
  protected dayLabel(index: number): string { return this.insight().days[DAYS[index]]; }
  protected time(hour: number): string { return `${String(hour).padStart(2, '0')}:00–${String(hour).padStart(2, '0')}:59`; }
  protected number(value: number): string { return new Intl.NumberFormat(this.locale.language()).format(value); }
  protected count(value: number): string { return this.text().ordersCount.replace('{count}', this.number(value)); }
  protected money(value: string): string { return orderMoney(value, this.currency(), this.locale.language()); }
  protected cellLabel(day: number, hour: number, cell: ReportHeatCell): string { return `${this.dayLabel(day)}, ${this.time(hour)}: ${this.count(cell.count)}, ${this.money(cell.value)}` + (this.comparison() ? `, ${this.text().visits}: ${this.visitsAt(day, hour) ?? '—'}, ${this.text().ratio}: ${this.ratioLabel(day, hour, cell.count)}` : ''); }
  protected source(key: string): string { return sourceName(key, this.storeName()); }
  protected status(key: string): string { return this.labels.label('order', key); }
  protected show(day: number, hour: number, cell: ReportHeatCell, event: Event): void {
    if (event.type === 'focus') this.pinned = false;
    if (this.pinned) return;
    const button = event.currentTarget as HTMLElement;
    const root = button.closest('crm-report-heatmap')!.getBoundingClientRect();
    const box = button.getBoundingClientRect();
    this.left.set(Math.max(0, Math.min(box.left - root.left, root.width - 320)));
    this.top.set(box.bottom - root.top + 4);
    this.active.set({ day, hour, cell });
  }
  protected pin(day: number, hour: number, cell: ReportHeatCell, event: Event): void {
    if (this.pinned && this.active()?.day === day && this.active()?.hour === hour) { this.close(); return; }
    this.pinned = false; this.show(day, hour, cell, event); this.pinned = true;
  }
  protected close(): void { this.active.set(null); this.pinned = false; }
  protected leave(): void { if (!this.pinned) this.active.set(null); }
  protected blur(event: FocusEvent): void { if (!(event.currentTarget as HTMLElement).contains(event.relatedTarget as Node | null)) this.close(); }
}
