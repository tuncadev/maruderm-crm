import type { ReadSnapshot } from '../shared/data-quality';
import { HttpClient, HttpErrorResponse, HttpParams } from '@angular/common/http';
import { computed, inject, Injectable, signal } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, firstValueFrom, throwError } from 'rxjs';
import { Auth } from './auth';

export type StatusTone = 'pending' | 'processing' | 'success' | 'cancelled' | 'failed' | 'refunded' | 'paid' | 'shipped' | 'neutral';
export interface StatusOption { slug: string; key: string; tone: StatusTone; }
export interface OrderSummary {
  id: number | string; number: string; status: string; statusKey: string; statusTone: StatusTone; currency: string;
  total: string; createdAt: string | null; customer: string; city: string; itemCount: number;
}
export type SmsState = 'not_connected' | 'unknown' | 'no_record' | 'queued' | 'sent' | 'delivered' | 'failed';
export interface SmsStatus { state: SmsState; count: number; counts: Partial<Record<SmsState, number>>; }
export interface OrderRow extends OrderSummary {
  origin?: string; duplicateCandidate?: string;
  fiscalConfidence?: 'unknown' | 'inferred' | 'confirmed';
  sms?: SmsStatus;
  paymentMethod: string; shippingMethods: string[]; paymentStatus: 'paid' | 'refunded' | 'unrecorded'; source: string; account?: number;
  carrier: string; deliveryStatus: string | null; trackingNumber: string | null; adminUrl: string | null;
  /** Checkbox receipt match: null when Checkbox is off or the order is outside the receipt window. */
  fiscal?: 'issued' | 'probable' | 'none' | null; fiscalCode?: string | null; fiscalDate?: string | null; fiscalManual?: boolean;
  products: { name: string; sku: string; quantity: number }[];
}
export type OrderAddress = Partial<Record<'first_name' | 'last_name' | 'company' | 'address_1' | 'address_2' | 'city' | 'state' | 'postcode' | 'country' | 'email' | 'phone', string>>;
export interface OrderDetails extends OrderSummary {
  source: string;
  billing: OrderAddress; shipping: OrderAddress; paymentMethod: string; paidAt: string | null; shippingMethods: string[];
  shippingTotal: string; taxTotal: string; discountTotal: string;
  timeline?: OrderStep[]; cancelled?: boolean; trackingStatus?: string | null; trackingFailed?: boolean;
  lines: { id: number; name: string; sku: string; quantity: number; subtotal: string; total: string; tax: string; image?: string | null }[];
}
export interface OrderStep { key: 'received' | 'payment' | 'ttn' | 'delivering' | 'delivered'; state: string | null; done: boolean; at: string | null; detail: string | null; }
/** Orders per filter value among the search results, keyed by row field. */
export interface OrderCounts { statusKey: Record<string, number>; source: Record<string, number>; carrier: Record<string, number>; paymentStatus: Record<string, number>; fiscal?: Record<string, number>; }
export interface OrderPage { snapshot?: ReadSnapshot; fiscalComplete?: boolean; orders: OrderRow[]; statuses: StatusOption[]; counts?: OrderCounts; page: number; perPage: number; total: number; lastPage: number; unavailableSources?: string[]; fiscalisation?: boolean; }
export interface OverviewGroup {
  currency: string; orderCount: number; orderValue: string; averageValue: string; paidCount: number;
  awaitingPayment: number; readyToShip: number; failed: number;
  daily: { date: string; value: string }[]; statuses: { key: string; tone: StatusTone; count: number }[];
}
export interface OrderOverview { period: string; timezone: string; from: string; until: string; updatedAt: string; groups: OverviewGroup[]; unavailableSources?: string[]; }
export interface OrderQuery {
  page?: number; perPage?: number; search?: string; statuses?: readonly string[];
  columns?: Record<string, string>; sort?: string; direction?: 'asc' | 'desc';
}

// Read-only WooCommerce and Prom.ua orders through the existing session-protected Laravel endpoints.
@Injectable({ providedIn: 'root' })
export class OrdersApi {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(Auth);
  private readonly router = inject(Router);
  private readonly base = '/api/v1/orders';

  sources() {
    return this.http.get<{ items: SourceStatus[] }>(`${this.base}/sources`).pipe(catchError(error => this.fail(error)));
  }

  smsStatuses(orders: readonly Pick<OrderRow, 'id' | 'source' | 'account' | 'origin'>[]) {
    let params = new HttpParams();
    orders.forEach((order, index) => {
      params = params.set(`orders[${index}][source]`, order.origin ?? order.source).set(`orders[${index}][id]`, String(order.id));
      if (order.account) params = params.set(`orders[${index}][account]`, order.account);
    });
    return this.http.get<{ items: (Pick<OrderRow, 'id' | 'source' | 'account' | 'origin'> & { sms: SmsStatus })[] }>(`${this.base}/sms-status`, { params })
      .pipe(catchError(error => this.fail(error)));
  }

  list(query: OrderQuery = {}) {
    let params = new HttpParams().set('table', 1).set('page', query.page || 1).set('per_page', query.perPage || 20);
    if (query.search?.trim()) params = params.set('search', query.search.trim());
    for (const slug of query.statuses || []) params = params.append('statuses[]', slug);
    for (const [column, value] of Object.entries(query.columns || {})) if (value) params = params.set(`columns[${column}]`, value);
    if (query.sort) params = params.set('sort', query.sort).set('direction', query.direction || 'desc');
    return this.http.get<OrderPage>(this.base, { params }).pipe(catchError(error => this.fail(error)));
  }

  get(order: Pick<OrderRow, 'id' | 'source' | 'account' | 'origin'>) {
    const source = order.origin ?? order.source;
    const path = source === 'prom' && order.account ? `prom/${order.account}/${order.id}`
      : source === 'rozetka' || source === 'eva' || source === 'kasta' ? `${source}/${encodeURIComponent(String(order.id))}` : `${order.id}`;
    return this.http.get<OrderDetails>(`${this.base}/${path}`).pipe(catchError(error => this.fail(error)));
  }

  /** Attaches a Checkbox receipt by its fiscal code to an order the automatic match missed (CRM data only). */
  linkFiscal(order: Pick<OrderRow, 'id' | 'source' | 'account' | 'origin'>, fiscalCode: string) {
    return this.http.put<Pick<OrderRow, 'fiscal' | 'fiscalCode' | 'fiscalDate' | 'fiscalManual'>>(`${this.base}/fiscal-link`, { ...this.orderRef(order), fiscal_code: fiscalCode })
      .pipe(catchError(error => this.fail(error)));
  }
  unlinkFiscal(order: Pick<OrderRow, 'id' | 'source' | 'account' | 'origin'>) {
    return this.http.delete(`${this.base}/fiscal-link`, { body: this.orderRef(order) }).pipe(catchError(error => this.fail(error)));
  }
  private orderRef(order: Pick<OrderRow, 'id' | 'source' | 'account' | 'origin'>) {
    return { source: order.origin ?? order.source, order_id: String(order.id), ...(order.account ? { account: order.account } : {}) };
  }

  insights(period: 'week' | 'month', currency: string) {
    const params = new HttpParams().set('period', period).set('currency', currency);
    return this.http.get<OrderInsights>(`${this.base}/insights`, { params }).pipe(catchError(error => this.fail(error)));
  }
  report(from: string, to: string, currency: string) {
    const params = new HttpParams().set('from', from).set('to', to).set('currency', currency);
    return this.http.get<OrderReport>(`${this.base}/report`, { params }).pipe(catchError(error => this.fail(error)));
  }
  stockAlerts() {
    return this.http.get<StockAlerts>('/api/v1/products/stock-alerts').pipe(catchError(error => this.fail(error)));
  }
  overview(period: 'week' | 'month' | 'custom', from?: string, to?: string) {
    let params = new HttpParams().set('period', period);
    if (period === 'custom' && from && to) params = params.set('from', from).set('to', to);
    return this.http.get<OrderOverview>(`${this.base}/overview`, { params }).pipe(catchError(error => this.fail(error)));
  }

  private fail(error: HttpErrorResponse) {
    if (error.status === 401) {
      this.auth.clear();
      void this.router.navigateByUrl('/login');
    }
    return throwError(() => error);
  }
}

export type OverviewPeriod = 'week' | 'month';

// Per-screen loader for the live overview: one currency group at a time, newest request wins.
/** Extra overview figures from GET /orders/insights; money values are 4-decimal strings in `currency`. */
export interface OrderInsights {
  snapshot?: ReadSnapshot;
  currency: string;
  current: { count: number; value: string }; previous: { count: number; value: string };
  sources: { source: string; count: number; value: string }[];
  payments: { method: string; count: number }[];
  products: { name: string; sku: string; quantity: number; orders: number }[];
  cities: { city: string; count: number }[];
  deliveries: Record<string, number>;
  stuck: { count: number; orders: { source: string; id: number | string; number: string; customer: string; days: number; reason: 'unpaid' | 'unshipped' }[] };
  heatmap: number[][];
  health: { key: 'woocommerce' | 'prom' | 'rozetka' | 'eva' | 'kasta' | 'nova_poshta'; state: 'connected' | 'partial' | 'untested' | 'disabled' | 'rejected' }[];
  unavailableSources: string[];
}
/** Administrator Reports from GET /orders/report; money values are 4-decimal strings in `currency`. */
export interface ReportTotals { orders: number; sales: number; value: string; average: string; items: number; paid: number; lost: number; }
export interface ReportDay {
  date: string; value: string; previous: string; orderCount: number;
  orders: { number: string; source: string; statusKey: string; total: string;
    products: { name: string; quantity: number }[]; productCount: number }[];
}
export interface ReportHeatCell { count: number; value: string; orders: ReportDay['orders']; }
export type ReportVisits = { state: 'not_configured' | 'unavailable' } | { state: 'available'; cells: number[][]; partial: boolean; availableFrom: string };
export interface OrderReport {
  snapshot?: ReadSnapshot;
  from: string; until: string; days: number; previousFrom: string; previousUntil: string; timezone: string; updatedAt: string;
  currency: string; currencies: string[]; current: ReportTotals; previous: ReportTotals;
  daily: ReportDay[];
  heatmap: ReportHeatCell[][];
  completedHeatmap: ReportHeatCell[][];
  visits: ReportVisits;
  sources: { source: string; count: number; items: number; value: string }[];
  products: { name: string; sku: string; quantity: number; orders: number; value: string }[];
  statuses: { key: string; tone: StatusTone; count: number }[];
  payments: { method: string; count: number; value: string }[];
  cities: { city: string; count: number; value: string }[];
  weekdays: { count: number; value: string }[];
  customers: { named: number; returning: number };
  unavailableSources: string[];
}
export interface LowStockProduct { id: number; name: string; sku: string; stockStatus: string; stockQuantity: number | null; }
/** Low stock uses the CRM threshold from Root › WooCommerce settings; out of stock includes backorders. */
export interface StockAlerts { threshold: number; lowStock: LowStockProduct[]; outOfStock: LowStockProduct[]; }

export class OverviewLoader {
  readonly data = signal<OrderOverview | null>(null);
  readonly loading = signal(false);
  readonly failed = signal(false);
  readonly period = signal<OverviewPeriod>('week');
  readonly currency = signal('');
  readonly group = computed<OverviewGroup | null>(() => {
    const groups = this.data()?.groups || [];
    return groups.find(group => group.currency === this.currency()) || groups[0] || null;
  });
  private revision = 0;

  constructor(private readonly api: OrdersApi) {}

  async load(period = this.period()): Promise<void> {
    const current = ++this.revision;
    this.period.set(period);
    this.loading.set(true);
    this.failed.set(false);
    try {
      const data = await firstValueFrom(this.api.overview(period));
      if (current !== this.revision) return;
      this.data.set(data);
    } catch {
      if (current === this.revision) { this.data.set(null); this.failed.set(true); }
    } finally {
      if (current === this.revision) this.loading.set(false);
    }
  }
}

/** Sidebar status cards from GET /orders/sources: the last stored connection test of each order source. */
export type SourceKey = 'woocommerce' | 'prom' | 'rozetka' | 'eva' | 'kasta' | 'nova_poshta' | 'meest' | 'ukrposhta' | 'checkbox' | 'vchasno' | 'turbosms';
export interface SourceStatus {
  key: SourceKey; state: 'online' | 'error' | 'unchecked' | 'off';
  reason: 'verified' | 'partial' | 'rejected' | 'unavailable' | 'permissions' | 'rate_limited' | 'not_tested' | 'not_configured';
  checkedAt: string | null;
}
