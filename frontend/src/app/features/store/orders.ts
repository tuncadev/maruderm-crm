import { DOCUMENT } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, ElementRef, inject, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { firstValueFrom } from 'rxjs';
import { Branding } from '../../core/branding';
import { INTEGRATION_BRANDS } from '../../shared/integration-brands';
import { LocaleService } from '../../core/locale';
import { OrdersApi, type OrderAddress, type OrderDetails, type OrderRow, type OrderStep, type StatusOption } from '../../core/orders';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon, type IconName } from '../../shared/icon';
import { CrmTable } from '../../shared/table';
import { ORDER_TONES, PAYMENT_TONES, ToneBadge } from '../../shared/tone-badge';
import { UI } from '../../shared/ui';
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
const SORTS = { newest: ['createdAt', 'desc'], oldest: ['createdAt', 'asc'], totalDesc: ['total', 'desc'], totalAsc: ['total', 'asc'] } as const;
type Sort = keyof typeof SORTS;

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
  protected readonly sorts = Object.keys(SORTS) as Sort[];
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
  protected filters = { status: '', payment: '', source: '', carrier: '', sort: 'newest' as Sort };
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
  protected activeFilters(): boolean { return !!(this.filters.status || this.filters.payment || this.filters.source || this.filters.carrier) || this.filters.sort !== 'newest'; }
  protected clearFilters(): void { this.filters = { status: '', payment: '', source: '', carrier: '', sort: 'newest' }; void this.load(1); }
  /** A chosen stage replaces the tab's preset statuses, so the two never silently contradict. */
  protected filterStatus(): void { if (this.filters.status) this.tab.set('all'); void this.load(1); }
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
    this.filters.status = '';
    void this.load(1);
  }

  protected async load(page = 1): Promise<void> {
    const current = ++this.request;
    this.loading.set(true);
    this.error.set('');
    try {
      const statuses = this.filters.status ? this.statusOptions().filter(option => option.key === this.filters.status).map(option => option.slug) : TAB_STATUSES[this.tab()];
      const [sort, direction] = SORTS[this.filters.sort];
      const columns = { paymentStatus: this.filters.payment, source: this.filters.source, carrier: this.filters.carrier };
      const data = await firstValueFrom(this.api.list({ page, search: this.search, statuses, columns, sort, direction }));
      if (current !== this.request) return;
      this.rows.set(data.orders);
      this.page.set(data.page);
      this.lastPage.set(data.lastPage);
      this.total.set(data.total);
      this.statusOptions.set(data.statuses);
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
