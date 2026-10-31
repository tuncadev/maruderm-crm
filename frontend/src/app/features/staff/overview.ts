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
// Column spans in the twelve-column grid; grid-flow-dense packs narrow panels into gaps after reordering.
const WIDE = 'sm:col-span-2 xl:col-span-8', NARROW = 'sm:col-span-2 xl:col-span-4';
const SPANS: Record<Panel, string> = {
  orderValue: 'xl:col-span-3', orderCount: 'xl:col-span-3', averageValue: 'xl:col-span-3', paidOrders: 'xl:col-span-3',
  sales: WIDE, attention: NARROW, recent: WIDE, breakdown: NARROW,
};
interface Layout { order: Panel[]; hidden: Panel[]; }

// Live store overview for Administrator, built from the WooCommerce overview and recent orders.
// Panels can be reordered (drag handle, or the move buttons for keyboard users) and hidden from Screen options,
// as on a WordPress dashboard; the layout is a per-browser convenience kept in localStorage.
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
  protected readonly spans = SPANS;
  protected readonly layout = signal<Layout>({ order: [...PANELS], hidden: [] });
  protected readonly hidden = computed(() => this.layout().hidden);
  protected readonly shown = computed(() => this.layout().order.filter(panel => !this.layout().hidden.includes(panel)));
  protected readonly optionsOpen = signal(false);
  protected readonly armed = signal<Panel | null>(null);
  protected readonly dragging = signal<Panel | null>(null);
  protected readonly dropTarget = signal<Panel | null>(null);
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
    effect(() => { const id = this.auth.user()?.id; if (id) this.layout.set(this.readLayout(id)); });
  }

  protected title(panel: Panel): string {
    const copy = this.copy().overview;
    return this.kpi(panel)?.label ?? { sales: copy.salesTitle, attention: copy.attention, recent: copy.recentOrders, breakdown: copy.breakdown }[panel as Exclude<Panel, Kpi>];
  }
  protected setVisible(panel: Panel, visible: boolean): void {
    const hidden = this.layout().hidden.filter(item => item !== panel);
    this.save({ ...this.layout(), hidden: visible ? hidden : [...hidden, panel] });
  }
  protected resetLayout(): void { this.save({ order: [...PANELS], hidden: [] }); }
  /** Moves a panel one place among the visible panels; hidden panels keep their slots. */
  protected move(panel: Panel, step: -1 | 1): void {
    const shown = this.shown();
    const target = shown[shown.indexOf(panel) + step];
    if (target) this.place(panel, target, step > 0);
  }
  protected dragStart(panel: Panel, event: DragEvent): void {
    this.dragging.set(panel);
    event.dataTransfer?.setData('text/plain', panel);
    if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move';
  }
  protected dragOver(panel: Panel, event: DragEvent): void {
    if (!this.dragging()) return;
    event.preventDefault();
    this.dropTarget.set(panel);
  }
  protected drop(panel: Panel, event: DragEvent): void {
    event.preventDefault();
    const moving = this.dragging();
    if (moving && moving !== panel) {
      const order = this.layout().order;
      this.place(moving, panel, order.indexOf(moving) < order.indexOf(panel));
    }
    this.dragEnd();
  }
  protected dragEnd(): void { this.dragging.set(null); this.dropTarget.set(null); this.armed.set(null); }

  private place(panel: Panel, target: Panel, after: boolean): void {
    const order = this.layout().order.filter(item => item !== panel);
    order.splice(order.indexOf(target) + (after ? 1 : 0), 0, panel);
    this.save({ ...this.layout(), order });
    this.announcement.set(this.data().panelMoved.replace('{panel}', this.title(panel)).replace('{position}', String(this.shown().indexOf(panel) + 1)));
  }
  private storageKey(id: number): string { return `crm.overview.layout.${id}`; }
  private readLayout(id: number): Layout {
    try {
      const saved = JSON.parse(localStorage.getItem(this.storageKey(id)) || 'null') as Partial<Layout> | null;
      // Layouts saved before the key figures were split keep their place: 'kpis' expands into the four tiles.
      const known = (list: unknown): Panel[] => Array.isArray(list)
        ? list.flatMap(item => item === 'kpis' ? [...KPIS] : PANELS.includes(item) ? [item as Panel] : []) : [];
      const order = [...new Set(known(saved?.order))];
      return { order: [...order, ...PANELS.filter(panel => !order.includes(panel))], hidden: known(saved?.hidden) };
    } catch {
      return { order: [...PANELS], hidden: [] };
    }
  }
  private save(layout: Layout): void {
    this.layout.set(layout);
    const id = this.auth.user()?.id;
    try { if (id) localStorage.setItem(this.storageKey(id), JSON.stringify(layout)); } catch { /* storage unavailable: the layout lasts for this visit */ }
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
