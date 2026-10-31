import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { Auth } from '../../core/auth';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { OrdersApi, OverviewLoader, type OrderSummary, type OverviewPeriod } from '../../core/orders';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { greeting, longDate } from '../../shared/dates';
import { Icon, type IconName } from '../../shared/icon';
import { orderDate, orderMoney } from '../../shared/order-format';
import { SalesChart } from '../../shared/sales-chart';
import { CrmTable } from '../../shared/table';
import { ORDER_TONES, ToneBadge } from '../../shared/tone-badge';
import { DOTS, TONES, UI, type Tone } from '../../shared/ui';

type Kpi = 'orderValue' | 'orderCount' | 'averageValue' | 'paidOrders';
type Panel = Kpi | 'sales' | 'attention' | 'recent' | 'breakdown';
const KPIS: readonly Kpi[] = ['orderValue', 'orderCount', 'averageValue', 'paidOrders'];
const PANELS: readonly Panel[] = [...KPIS, 'sales', 'attention', 'recent', 'breakdown'];
// Owner-drawn fixed layout on five columns: five squares, then 2/5 + 3/5, 3/5 + 2/5, and 2/5 + 1/5 + 2/5.
// Any panel fits any slot and takes that slot's size; an empty slot shows a glass placeholder.
const SQUARE = 'lg:col-span-1 lg:aspect-square', ONE = 'lg:col-span-1', TWO = 'sm:col-span-2 lg:col-span-2', THREE = 'sm:col-span-2 lg:col-span-3';
const SLOTS: readonly string[] = [SQUARE, SQUARE, SQUARE, SQUARE, SQUARE, TWO, THREE, THREE, TWO, TWO, ONE, TWO];
const WIDTHS: readonly number[] = [1, 1, 1, 1, 1, 2, 3, 3, 2, 2, 1, 2];
// Narrowest slot (in fifths) each panel still reads well in: the sales chart needs 3/5, the orders table 2/5.
const MIN_WIDTH: Record<Panel, number> = { orderValue: 1, orderCount: 1, averageValue: 1, paidOrders: 1, attention: 1, breakdown: 1, recent: 2, sales: 3 };
type Slots = (Panel | null)[];
const DEFAULT_SLOTS: Slots = ['orderValue', 'orderCount', 'averageValue', 'paidOrders', null, 'attention', 'sales', 'recent', 'breakdown', null, null, null];

// Live store overview for Administrator, built from the WooCommerce overview and recent orders.
// Panels move between fixed slots (drag handle, or the move buttons for keyboard users) and are hidden from
// Screen options, as on a WordPress dashboard; the layout is a per-browser convenience kept in localStorage.
@Component({
  selector: 'crm-staff-overview',
  imports: [RouterLink, Icon, SalesChart, CrmTable, ToneBadge],
  templateUrl: './overview.html',
  host: { class: 'block w-full' },
})
export class StaffOverview {
  protected readonly auth = inject(Auth);
  private readonly locale = inject(LocaleService);
  private readonly orders = inject(OrdersApi);
  protected readonly overview = new OverviewLoader(this.orders);
  protected readonly ui = UI;
  protected readonly tones = TONES;
  protected readonly dots = DOTS;
  protected readonly orderTones = ORDER_TONES;
  protected readonly periods: readonly OverviewPeriod[] = ['week', 'month'];
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly data = computed(() => TRANSLATIONS[this.locale.language()].administrator.overviewData);
  protected readonly live = computed(() => TRANSLATIONS[this.locale.language()].administrator.liveOrders);
  protected readonly today = computed(() => longDate(this.locale.language()));
  protected readonly hello = computed(() => greeting(this.copy().greetings, this.auth.user()?.name.split(' ')[0] || this.auth.user()?.username || ''));
  protected readonly panels = PANELS;
  protected readonly spans = SLOTS;
  protected readonly slots = signal<Slots>([...DEFAULT_SLOTS]);
  protected readonly hidden = computed(() => PANELS.filter(panel => !this.slots().includes(panel)));
  protected readonly optionsOpen = signal(false);
  protected readonly armed = signal<Panel | null>(null);
  protected readonly dragging = signal<Panel | null>(null);
  protected readonly dropTarget = signal<number | null>(null);
  protected readonly announcement = signal('');
  protected readonly recent = signal<OrderSummary[]>([]);
  protected readonly recentFailed = signal(false);
  protected readonly group = this.overview.group;
  protected readonly range = computed(() => {
    const data = this.overview.data();
    if (!data) return '';
    const format = new Intl.DateTimeFormat(this.locale.language(), { dateStyle: 'medium', timeZone: data.timezone });
    return `${format.format(new Date(data.from))} – ${format.format(new Date(data.until))}`;
  });
  protected readonly kpis = computed(() => {
    const group = this.group();
    const currency = group?.currency || '';
    const items: Record<Kpi, { label: string; value: string; icon: IconName }> = {
      orderValue: { label: this.data().orderValue, value: this.money(group?.orderValue ?? 0, currency), icon: 'trend' },
      orderCount: { label: this.data().orderCount, value: this.number(group?.orderCount ?? 0), icon: 'cart' },
      averageValue: { label: this.data().averageValue, value: this.money(group?.averageValue ?? 0, currency), icon: 'receipt' },
      paidOrders: { label: this.data().paidOrders, value: this.number(group?.paidCount ?? 0), icon: 'card' },
    };
    return items;
  });
  protected kpi(panel: Panel) { return (KPIS as readonly string[]).includes(panel) ? this.kpis()[panel as Kpi] : null; }
  protected readonly attention = computed(() => {
    const group = this.group();
    const items: { label: string; count: number; tone: Tone; icon: IconName }[] = [
      { label: this.data().awaitingPayment, count: group?.awaitingPayment ?? 0, tone: 'amber', icon: 'card' },
      { label: this.data().readyToShip, count: group?.readyToShip ?? 0, tone: 'teal', icon: 'truck' },
      { label: this.data().failed, count: group?.failed ?? 0, tone: 'red', icon: 'alert' },
    ];
    return items;
  });
  protected readonly chart = computed(() => {
    const daily = this.group()?.daily || [];
    const format = new Intl.DateTimeFormat(this.locale.language(), { day: 'numeric', month: 'short', timeZone: 'UTC' });
    return { days: daily.map(point => format.format(new Date(point.date + 'T12:00:00Z'))), values: daily.map(point => Number(point.value)) };
  });

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { document.title = `${this.copy().nav.overview} | ${branding.name()} CRM`; });
    void this.overview.load();
    void this.loadRecent();
    effect(() => { const id = this.auth.user()?.id; if (id) this.slots.set(this.readSlots(id)); });
  }

  protected title(panel: Panel): string {
    const copy = this.copy().overview;
    return this.kpi(panel)?.label ?? { sales: copy.salesTitle, attention: copy.attention, recent: copy.recentOrders, breakdown: copy.breakdown }[panel as Exclude<Panel, Kpi>];
  }
  /** Hiding empties the panel's slot; showing it again fills the first empty slot. */
  protected setVisible(panel: Panel, visible: boolean): void {
    const slots = this.slots().map(item => item === panel ? null : item);
    if (visible) { const free = slots.findIndex((item, index) => !item && this.fits(panel, index)); if (free < 0) return; slots[free] = panel; }
    this.save(slots);
  }
  protected resetLayout(): void { this.save([...DEFAULT_SLOTS]); }
  /** Moves a panel to the nearest earlier or later slot where the swap fits, swapping with whatever is there. */
  protected move(index: number, step: -1 | 1): void { const to = this.nextSlot(index, step); if (to !== null) this.place(index, to); }
  protected nextSlot(index: number, step: -1 | 1): number | null {
    for (let to = index + step; to >= 0 && to < WIDTHS.length; to += step) if (this.canPlace(index, to)) return to;
    return null;
  }
  protected fits(panel: Panel | null, index: number): boolean { return !panel || MIN_WIDTH[panel] <= WIDTHS[index]; }
  /** A swap is allowed only when both panels fit their new slots. */
  protected canPlace(from: number, to: number): boolean {
    const slots = this.slots();
    return from !== to && this.fits(slots[from], to) && this.fits(slots[to], from);
  }
  /** While dragging, the hovered slot that cannot take the swap names the panel that does not fit. */
  protected blocked(index: number): string | null {
    const moving = this.dragging();
    if (!moving || this.dropTarget() !== index) return null;
    const from = this.slots().indexOf(moving), other = this.slots()[index];
    if (!this.fits(moving, index)) return this.title(moving);
    return other && !this.fits(other, from) ? this.title(other) : null;
  }
  protected dragStart(index: number, event: DragEvent): void {
    this.dragging.set(this.slots()[index]);
    event.dataTransfer?.setData('text/plain', String(index));
    if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move';
  }
  protected dragOver(index: number, event: DragEvent): void {
    if (!this.dragging()) return;
    this.dropTarget.set(index);
    // Only slots that can take the swap accept the drop; others show the red "does not fit" state.
    if (this.canPlace(this.slots().indexOf(this.dragging()!), index)) event.preventDefault();
  }
  protected drop(index: number, event: DragEvent): void {
    event.preventDefault();
    const moving = this.dragging();
    if (moving && this.canPlace(this.slots().indexOf(moving), index)) this.place(this.slots().indexOf(moving), index);
    this.dragEnd();
  }
  protected dragEnd(): void { this.dragging.set(null); this.dropTarget.set(null); this.armed.set(null); }

  private place(from: number, to: number): void {
    const slots = [...this.slots()];
    const panel = slots[from];
    if (!panel || to < 0 || to >= slots.length || !this.canPlace(from, to)) return;
    [slots[from], slots[to]] = [slots[to], panel];
    this.save(slots);
    this.announcement.set(this.data().panelMoved.replace('{panel}', this.title(panel)).replace('{position}', String(to + 1)));
  }
  private storageKey(id: number): string { return `crm.overview.slots.${id}`; }
  private readSlots(id: number): Slots {
    try {
      const saved: unknown = JSON.parse(localStorage.getItem(this.storageKey(id)) || 'null');
      if (!Array.isArray(saved) || saved.length !== SLOTS.length) return [...DEFAULT_SLOTS];
      const seen = new Set<Panel>();
      const slots = saved.map(item => PANELS.includes(item) && !seen.has(item) ? (seen.add(item), item as Panel) : null);
      return slots.every((panel, index) => this.fits(panel, index)) ? slots : [...DEFAULT_SLOTS];
    } catch {
      return [...DEFAULT_SLOTS];
    }
  }
  private save(slots: Slots): void {
    this.slots.set(slots);
    const id = this.auth.user()?.id;
    try { if (id) localStorage.setItem(this.storageKey(id), JSON.stringify(slots)); } catch { /* storage unavailable: the layout lasts for this visit */ }
  }

  protected status(key: string): string {
    const labels: Record<string, string> = this.live().statuses;
    return labels[key] || key;
  }
  protected money(value: string | number, currency: string): string { return orderMoney(value, currency, this.locale.language()); }
  protected number(value: number): string { return new Intl.NumberFormat(this.locale.language()).format(value); }
  protected date(value: string | null): string { return orderDate(value, this.locale.language()); }
  protected share(count: number): string {
    const total = this.group()?.orderCount || 0;
    return (total ? Math.max(2, Math.round((count / total) * 100)) : 0) + '%';
  }

  private async loadRecent(): Promise<void> {
    try {
      this.recent.set((await firstValueFrom(this.orders.list({ perPage: 10 }))).orders.slice(0, 6));
    } catch {
      this.recentFailed.set(true);
    }
  }
}
