import { DOCUMENT } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, ElementRef, inject, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { firstValueFrom } from 'rxjs';
import { Branding } from '../../core/branding';
import { INTEGRATION_BRANDS } from '../../shared/integration-brands';
import { LocaleService } from '../../core/locale';
import { OrdersApi, type OrderAddress, type OrderCounts, type OrderDetails, type OrderRow, type OrderStep, type StatusOption } from '../../core/orders';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon, type IconName } from '../../shared/icon';
import { CrmTable } from '../../shared/table';
import { ORDER_TONES, PAYMENT_TONES, ToneBadge } from '../../shared/tone-badge';
import { DOTS, TONES, UI } from '../../shared/ui';
import { orderDate, orderMoney } from '../../shared/order-format';

type Tab = 'all' | 'todo' | 'pay' | 'ship' | 'done';
// Rozetka stage ids per tab, mirroring backend OrderStatuses::ROZETKA.
const rozetka = (ids: number[]): string[] => ids.map(id => `rozetka-${id}`);
// WooCommerce/KeyCRM/Prom.ua/Rozetka slugs behind each design tab (see backend OrderStatuses).
const TAB_STATUSES: Record<Tab, readonly string[]> = {
  all: [],
  todo: ['keycrm-new', 'keycrm-1', 'confirmed', 'keycrm-2', 'processing', 'prom-pending', 'prom-received',
    ...rozetka([1, 7, 26, 47, 48, 52, 53, 54, 70, 79, 2, 15, 27, 46, 61, 80, 81])],
  pay: ['pending', 'wait-prepayment', 'keycrm-4', 'on-hold', 'keycrm-20', 'prom-paid', ...rozetka([55])],
  ship: ['ttn-created', 'keycrm-8', 'ready-to-send', 'keycrm-9', 'departing', 'keycrm-10',
    ...rozetka([3, 4, 5, 56, 57, 58, 59, 60, 62, 63, 64, 65, 66, 67, 69, 73, 74, 76, 78, 82])],
  done: ['completed', 'keycrm-12', 'prom-delivered', ...rozetka([6, 68, 86, 87, 92])],
};
const SOURCES: Record<string, string> = { prom: 'Prom.ua', rozetka: 'Rozetka', epicentr: 'Epicentr' };
// Owner-supplied wordmarks with light/dark variants; the store uses only the WordPress site logo (see sourceLogo).
const SOURCE_LOGOS: Record<string, { light: string; dark: string }> = {
  prom: { light: '/assets/integrations/prom-wordmark.png', dark: '/assets/integrations/prom-wordmark-dark.png' },
  rozetka: { light: '/assets/integrations/rozetka-wordmark.png', dark: '/assets/integrations/rozetka-wordmark-dark.png' },
};
// Order drawer branding per source: a translucent brand left edge and a very faint brand tint behind the header.
const DRAWER_TONES: Record<string, { edge: string; tint: string }> = {
  woocommerce: { edge: 'border-s-4 border-s-white/60', tint: 'bg-white/5' },
  prom: { edge: 'border-s-4 border-s-violet-600/60 dark:border-s-violet-400/60', tint: 'bg-violet-600/5 dark:bg-violet-400/10' },
  rozetka: { edge: 'border-s-4 border-s-green-600/60 dark:border-s-green-500/60', tint: 'bg-green-600/5 dark:bg-green-500/10' },
};
const CARRIER_LOGOS: Record<string, string> = {
  nova_poshta: '/assets/integrations/nova-poshta.png', ukrposhta: '/assets/integrations/ukrposhta.png', meest: '/assets/integrations/meest.png', rozetka: '/assets/integrations/rozetka.png',
};
// Shape and colour both change per stage, and every icon carries a text label, so colour is never the only cue.
const DELIVERY_ICONS: Record<string, { icon: IconName; tone: string }> = {
  label_created: { icon: 'receipt', tone: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200' },
  in_transit: { icon: 'truck', tone: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200' },
  arrived: { icon: 'map', tone: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200' },
  delivered: { icon: 'check', tone: 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200' },
  returned: { icon: 'arrow', tone: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200' },
  unknown: { icon: 'info', tone: 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' },
};
// Order step icons; each step's label is always written out next to it.
const STEP_ICONS: Record<OrderStep['key'], IconName> = { received: 'cart', payment: 'card', ttn: 'receipt', delivering: 'truck', delivered: 'check' };
// Pressed filter chips take the provider's brand colour; complete literal classes for the Tailwind source scan.
const SOURCE_CHIPS: Record<string, string> = {
  woocommerce: 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900', prom: INTEGRATION_BRANDS.prom.band, rozetka: INTEGRATION_BRANDS.rozetka.band,
};
const CARRIER_CHIPS: Record<string, string> = {
  nova_poshta: INTEGRATION_BRANDS.nova_poshta.band, ukrposhta: 'bg-amber-400 text-zinc-950', meest: 'bg-blue-800 text-white', rozetka: INTEGRATION_BRANDS.rozetka.band,
};
const PLAIN_CHIP = 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900';
type ChipGroup = 'status' | 'source' | 'carrier' | 'payment';
interface Chip { value: string; label: string; count: number; on: boolean; pressed: string; logo?: string; dot?: string; }
// Text columns start A→Z; dates and numbers start with the largest first, as in a WordPress list table.
type SortColumn = 'source' | 'createdAt' | 'customer' | 'paymentStatus' | 'carrier' | 'itemCount' | 'total';
const DESC_FIRST: readonly SortColumn[] = ['createdAt', 'itemCount', 'total'];

// Live, read-only WooCommerce and Prom.ua orders with design tabs, search, pagination and a details drawer.
@Component({
  selector: 'crm-orders',
  imports: [FormsModule, Icon, CrmTable, ToneBadge],
  templateUrl: './orders.html',
  host: { class: 'block w-full' },
})
export class Orders {
  private readonly api = inject(OrdersApi);
  private readonly locale = inject(LocaleService);
  protected readonly ui = UI;
  protected readonly orderTones = ORDER_TONES;
  protected readonly paymentTones = PAYMENT_TONES;
  protected readonly tabs: readonly Tab[] = ['all', 'todo', 'pay', 'ship', 'done'];
  protected readonly carriers = ['nova_poshta', 'ukrposhta', 'meest', 'rozetka', 'pickup', 'courier', 'other'] as const;
  protected readonly sources = ['woocommerce', 'prom', 'rozetka'] as const;
  protected readonly payments = ['paid', 'unrecorded', 'refunded'] as const;
  protected readonly deliveryIcons = DELIVERY_ICONS;
  protected readonly copied = signal<string | null>(null);
  protected stepIcon(step: OrderStep): IconName { return STEP_ICONS[step.key]; }
  /** The payment step is named by its state: paid, cash on delivery, or waiting for a bank transfer. */
  protected step(step: OrderStep): string {
    const steps = this.live().steps;
    return step.key === 'payment' ? steps.payment[(step.state ?? 'unpaid') as keyof typeof steps.payment] ?? steps.payment.unpaid : steps[step.key];
  }
  protected readonly statusOptions = signal<StatusOption[]>([]);
  /** One choice per CRM stage; several store/marketplace slugs can share a stage. */
  protected readonly stages = computed(() => [...new Map(this.statusOptions().map(option => [option.key, option])).values()]);
  /** Toggle chips: an empty group means every value is shown. */
  protected readonly picked = signal<Record<ChipGroup, readonly string[]>>({ status: [], source: [], carrier: [], payment: [] });
  protected readonly counts = signal<OrderCounts>({ statusKey: {}, source: {}, carrier: {}, paymentStatus: {} });
  protected readonly sort = signal<{ column: SortColumn; direction: 'asc' | 'desc' }>({ column: 'createdAt', direction: 'desc' });
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly live = computed(() => TRANSLATIONS[this.locale.language()].administrator.liveOrders);
  protected readonly tab = signal<Tab>('all');
  protected readonly rows = signal<OrderRow[]>([]);
  protected readonly loading = signal(true);
  protected readonly error = signal('');
  protected readonly page = signal(1);
  protected readonly lastPage = signal(1);
  protected readonly total = signal(0);
  protected readonly promMissing = signal(false);
  protected readonly rozetkaMissing = signal(false);
  protected readonly selected = signal<OrderDetails | null>(null);
  protected readonly detailLoading = signal(false);
  protected readonly detailError = signal('');
  protected search = '';
  private request = 0;
  private opener: HTMLElement | null = null;
  private readonly drawerClose = viewChild<ElementRef<HTMLButtonElement>>('drawerClose');

  private readonly branding = inject(Branding);
  /** Set when the WordPress site logo fails to load; the store then shows its site name as text. */
  protected readonly siteLogoFailed = signal(false);

  constructor() {
    const document = inject(DOCUMENT);
    effect(() => { document.title = `${this.copy().nav.orders} | ${this.branding.name()} CRM`; });
    effect(() => this.drawerClose()?.nativeElement.focus());
    void this.load();
  }

  protected status(key: string): string {
    const labels: Record<string, string> = this.live().statuses;
    return labels[key] || key;
  }
  protected payment(state: string): string {
    const copy = this.live();
    return state === 'paid' ? copy.payment_paid : state === 'refunded' ? copy.payment_refunded : copy.payment_unrecorded;
  }
  /** The store is shown by the site's own name (owner request 2026-10-30: no "WooCommerce" label on Orders). */
  protected source(key: string): string { return key === 'woocommerce' ? this.branding.name() : SOURCES[key] || key; }
  /** The store's site logo is tinted for the theme; marketplaces swap their light/dark wordmark. */
  protected sourceLogo(key: string): { light: string; dark: string; site: boolean } | null {
    const site = key === 'woocommerce' && !this.siteLogoFailed() ? this.branding.data()?.logoUrl : null;
    return site ? { light: site, dark: site, site: true } : SOURCE_LOGOS[key] ? { ...SOURCE_LOGOS[key], site: false } : null;
  }
  /** Solid brand left edge (as on the Integrations cards) and faint top/bottom lines; colours target their own sides so they never override each other. */
  protected rowEdge(source: string, cell: 'first' | 'middle' | 'last'): string {
    // Owner request 2026-10-30: the store's rows are always edged in white, in both themes.
    const brand = source === 'woocommerce' ? { card: 'border-s-white', line: 'border-y-white/10 dark:border-y-white/15' }
      : source === 'prom' || source === 'rozetka' ? INTEGRATION_BRANDS[source] : null;
    const line = brand?.line ?? 'border-y-zinc-200 dark:border-y-zinc-800';
    return `border-y ${line}` + (cell === 'first' ? ` rounded-s-lg border-s-4 ${brand?.card ?? 'border-s-zinc-300 dark:border-s-zinc-600'}` : cell === 'last' ? ' rounded-e-lg' : '');
  }
  protected drawerTone(source: string): { edge: string; tint: string } { return DRAWER_TONES[source] ?? { edge: '', tint: '' }; }
  protected carrierLogo(key: string): string | null { return CARRIER_LOGOS[key] ?? null; }
  protected carrier(key: string): string { return this.live().carriers[key as keyof ReturnType<typeof this.live>['carriers']] ?? key; }
  protected delivery(key: string): string { return this.live().deliveryStatuses[key as keyof ReturnType<typeof this.live>['deliveryStatuses']] ?? key; }
  protected async copyTracking(value: string): Promise<void> {
    try { await navigator.clipboard.writeText(value); this.copied.set(value); setTimeout(() => { if (this.copied() === value) this.copied.set(null); }, 2000); }
    catch { this.copied.set(null); }
  }
  protected activeFilters(): boolean { return Object.values(this.picked()).some(values => values.length > 0); }
  protected clearFilters(): void { this.picked.set({ status: [], source: [], carrier: [], payment: [] }); void this.load(1); }
  /** Clicking a chip adds or removes its value; picked stages replace the tab's preset statuses so the two never contradict. */
  protected toggle(group: ChipGroup, value: string): void {
    const current = this.picked()[group];
    this.picked.set({ ...this.picked(), [group]: current.includes(value) ? current.filter(item => item !== value) : [...current, value] });
    if (group === 'status' && this.picked().status.length) this.tab.set('all');
    void this.load(1);
  }
  protected readonly chipGroups = computed(() => {
    const live = this.live(), picked = this.picked(), counts = this.counts();
    const chip = (group: ChipGroup, value: string, label: string, count: number, pressed: string, extra: Partial<Chip> = {}): Chip =>
      ({ value, label, count, pressed, on: picked[group].includes(value), ...extra });
    return [
      { key: 'status' as const, icon: 'sliders' as IconName, label: this.copy().orders.status, chips: this.stages().map(stage => {
        const tone = ORDER_TONES[stage.tone];
        return chip('status', stage.key, this.status(stage.key), counts.statusKey[stage.key] ?? 0, TONES[tone], { dot: DOTS[tone] });
      }) },
      { key: 'source' as const, icon: 'globe' as IconName, label: live.channel, chips: this.sources.map(key =>
        chip('source', key, this.source(key), counts.source[key] ?? 0, SOURCE_CHIPS[key], { logo: key === 'woocommerce' ? undefined : INTEGRATION_BRANDS[key].logo })) },
      { key: 'carrier' as const, icon: 'truck' as IconName, label: live.carrier, chips: this.carriers.map(key =>
        chip('carrier', key, this.carrier(key), counts.carrier[key] ?? 0, CARRIER_CHIPS[key] ?? PLAIN_CHIP, { logo: CARRIER_LOGOS[key], dot: CARRIER_LOGOS[key] ? undefined : DOTS.zinc })) },
      { key: 'payment' as const, icon: 'card' as IconName, label: live.paymentState, chips: this.payments.map(state => {
        const tone = PAYMENT_TONES[state];
        return chip('payment', state, this.payment(state), counts.paymentStatus[state] ?? 0, TONES[tone], { dot: DOTS[tone] });
      }) },
    ];
  });
  /** Pressed chips are filled and show a check mark, so the state never relies on colour alone. */
  protected chipClass(chip: Chip): string {
    const base = 'inline-flex min-h-7 items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:focus-visible:outline-blue-400 ';
    return base + (chip.on ? `border-transparent ${chip.pressed}`
      : 'border-zinc-300 bg-white text-zinc-700 hover:border-zinc-400 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:border-zinc-500 dark:hover:bg-zinc-800');
  }
  protected readonly columns = computed(() => {
    const copy = this.copy(), live = this.live();
    const column = (key: string, label: string, sort?: SortColumn, end = false) => ({ key, label, sort, end });
    return [
      column('source', live.channel, 'source'), column('order', copy.orders.order, 'createdAt'), column('customer', copy.orders.customer, 'customer'),
      column('status', copy.orders.status), column('payment', live.paymentState, 'paymentStatus'), column('carrier', live.carrier, 'carrier'),
      column('items', copy.ordersPage.items, 'itemCount', true), column('total', copy.orders.total, 'total', true), column('actions', live.actions, undefined, true),
    ];
  });
  /** Clicking the sorted header flips its direction; another header starts in its natural direction. */
  protected sortBy(column: SortColumn): void {
    const current = this.sort();
    this.sort.set(current.column === column ? { column, direction: current.direction === 'asc' ? 'desc' : 'asc' } : { column, direction: DESC_FIRST.includes(column) ? 'desc' : 'asc' });
    void this.load(1);
  }
  protected ariaSort(column: SortColumn): 'ascending' | 'descending' | 'none' {
    const current = this.sort();
    return current.column !== column ? 'none' : current.direction === 'asc' ? 'ascending' : 'descending';
  }
  protected price(value: string, currency: string): string { return orderMoney(value, currency, this.locale.language()); }
  protected date(value: string | null): string { return orderDate(value, this.locale.language()); }
  protected name(address: OrderAddress): string { return [address.first_name, address.last_name].filter(Boolean).join(' '); }
  protected lines(address: OrderAddress): string[] {
    return [address.company, address.address_1, address.address_2, [address.postcode, address.city].filter(Boolean).join(' '), address.state, address.country]
      .filter((value): value is string => !!value && !!value.trim());
  }

  protected nonZero(value: string): boolean { return Number(value) !== 0; }

  protected selectTab(tab: Tab): void {
    this.tab.set(tab);
    this.picked.set({ ...this.picked(), status: [] });
    void this.load(1);
  }

  protected async load(page = 1): Promise<void> {
    const current = ++this.request;
    this.loading.set(true);
    this.error.set('');
    try {
      const picked = this.picked();
      const statuses = picked.status.length ? this.statusOptions().filter(option => picked.status.includes(option.key)).map(option => option.slug) : TAB_STATUSES[this.tab()];
      const columns = { paymentStatus: picked.payment.join(','), source: picked.source.join(','), carrier: picked.carrier.join(',') };
      const { column: sort, direction } = this.sort();
      const data = await firstValueFrom(this.api.list({ page, search: this.search, statuses, columns, sort, direction }));
      if (current !== this.request) return;
      this.rows.set(data.orders);
      this.page.set(data.page);
      this.lastPage.set(data.lastPage);
      this.total.set(data.total);
      this.statusOptions.set(data.statuses);
      if (data.counts) this.counts.set(data.counts);
      this.promMissing.set(!!data.unavailableSources?.includes('prom'));
      this.rozetkaMissing.set(!!data.unavailableSources?.includes('rozetka'));
    } catch (e) {
      if (current === this.request) { this.rows.set([]); this.error.set(this.message(e)); }
    } finally {
      if (current === this.request) this.loading.set(false);
    }
  }

  protected async open(order: OrderRow, event: Event): Promise<void> {
    this.opener = event.currentTarget as HTMLElement;
    this.detailError.set('');
    this.detailLoading.set(true);
    this.selected.set({ ...order, billing: {}, shipping: {}, paidAt: null, shippingTotal: '0', taxTotal: '0', discountTotal: '0', lines: [] });
    try {
      // The list row's source brands the drawer even when a detail response omits it.
      this.selected.set({ ...await firstValueFrom(this.api.get(order)), source: order.source });
    } catch (e) {
      this.detailError.set(e instanceof HttpErrorResponse && e.status === 404 ? this.live().notFound : this.message(e));
    } finally {
      this.detailLoading.set(false);
    }
  }

  protected close(): void {
    this.selected.set(null);
    this.opener?.focus();
  }

  private message(error: unknown): string {
    const copy = this.live();
    if (error instanceof HttpErrorResponse) {
      if (error.status === 401) return copy.signIn;
      if (error.status === 403) return copy.forbidden;
    }
    return copy.unavailable;
  }
}
