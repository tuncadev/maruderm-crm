import { DOCUMENT } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, ElementRef, inject, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { firstValueFrom } from 'rxjs';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { OrdersApi, type OrderAddress, type OrderDetails, type OrderRow } from '../../core/orders';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { CrmTable } from '../../shared/table';
import { ORDER_TONES, PAYMENT_TONES, ToneBadge } from '../../shared/tone-badge';
import { UI } from '../../shared/ui';
import { orderDate, orderMoney } from '../../shared/order-format';

type Tab = 'all' | 'todo' | 'pay' | 'ship' | 'done';
// WooCommerce/KeyCRM slugs behind each design tab (see backend OrderStatuses).
const TAB_STATUSES: Record<Tab, readonly string[]> = {
  all: [],
  todo: ['keycrm-new', 'keycrm-1', 'confirmed', 'keycrm-2', 'processing'],
  pay: ['pending', 'wait-prepayment', 'keycrm-4', 'on-hold', 'keycrm-20'],
  ship: ['ttn-created', 'keycrm-8', 'ready-to-send', 'keycrm-9', 'departing', 'keycrm-10'],
  done: ['completed', 'keycrm-12'],
};
const SOURCES: Record<string, string> = { woocommerce: 'WooCommerce', prom: 'Prom.ua', rozetka: 'Rozetka', epicentr: 'Epicentr' };

// Live, read-only WooCommerce orders with design tabs, search, pagination and a details drawer.
@Component({
  selector: 'crm-orders',
  imports: [FormsModule, Icon, CrmTable, ToneBadge],
  templateUrl: './orders.html',
  host: { class: 'mx-auto block max-w-7xl' },
})
export class Orders {
  private readonly api = inject(OrdersApi);
  private readonly locale = inject(LocaleService);
  protected readonly ui = UI;
  protected readonly orderTones = ORDER_TONES;
  protected readonly paymentTones = PAYMENT_TONES;
  protected readonly tabs: readonly Tab[] = ['all', 'todo', 'pay', 'ship', 'done'];
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly live = computed(() => TRANSLATIONS[this.locale.language()].administrator.liveOrders);
  protected readonly tab = signal<Tab>('all');
  protected readonly rows = signal<OrderRow[]>([]);
  protected readonly loading = signal(true);
  protected readonly error = signal('');
  protected readonly page = signal(1);
  protected readonly lastPage = signal(1);
  protected readonly total = signal(0);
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
    void this.load(1);
  }

  protected async load(page = 1): Promise<void> {
    const current = ++this.request;
    this.loading.set(true);
    this.error.set('');
    try {
      const data = await firstValueFrom(this.api.list({ page, search: this.search, statuses: TAB_STATUSES[this.tab()] }));
      if (current !== this.request) return;
      this.rows.set(data.orders);
      this.page.set(data.page);
      this.lastPage.set(data.lastPage);
      this.total.set(data.total);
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
      this.selected.set(await firstValueFrom(this.api.get(order.id)));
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
