import { DOCUMENT } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, ElementRef, inject, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { firstValueFrom } from 'rxjs';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { OrdersApi, type OrderAddress, type OrderDetails, type OrderRow, type OrderStep, type StatusOption } from '../../core/orders';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon, type IconName } from '../../shared/icon';
import { CrmTable } from '../../shared/table';
import { ORDER_TONES, PAYMENT_TONES, ToneBadge } from '../../shared/tone-badge';
import { UI } from '../../shared/ui';
import { orderDate, orderMoney } from '../../shared/order-format';

type Tab = 'all' | 'todo' | 'pay' | 'ship' | 'done';
// WooCommerce/KeyCRM/Prom.ua slugs behind each design tab (see backend OrderStatuses).
const TAB_STATUSES: Record<Tab, readonly string[]> = {
  all: [],
  todo: ['keycrm-new', 'keycrm-1', 'confirmed', 'keycrm-2', 'processing', 'prom-pending', 'prom-received'],
  pay: ['pending', 'wait-prepayment', 'keycrm-4', 'on-hold', 'keycrm-20', 'prom-paid'],
  ship: ['ttn-created', 'keycrm-8', 'ready-to-send', 'keycrm-9', 'departing', 'keycrm-10'],
  done: ['completed', 'keycrm-12', 'prom-delivered'],
};
const SOURCES: Record<string, string> = { woocommerce: 'WooCommerce', prom: 'Prom.ua', rozetka: 'Rozetka', epicentr: 'Epicentr' };
const CARRIER_LOGOS: Record<string, string> = {
  nova_poshta: '/assets/integrations/nova-poshta.png', ukrposhta: '/assets/integrations/ukrposhta.png', meest: '/assets/integrations/meest.png',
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
  protected readonly sources = ['woocommerce', 'prom'] as const;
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
  protected readonly selected = signal<OrderDetails | null>(null);
  protected readonly detailLoading = signal(false);
  protected readonly detailError = signal('');
  protected search = '';
  private request = 0;
  private opener: HTMLElement | null = null;
  private readonly drawerClose = viewChild<ElementRef<HTMLButtonElement>>('drawerClose');

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { document.title = `${this.copy().nav.orders} | ${branding.name()} CRM`; });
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
  protected source(key: string): string { return SOURCES[key] || key; }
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
      this.selected.set(await firstValueFrom(this.api.get(order)));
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
