import { HttpClient, HttpErrorResponse, HttpParams } from '@angular/common/http';
import { computed, inject, Injectable, signal } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, firstValueFrom, throwError } from 'rxjs';
import { Auth } from './auth';

export type StatusTone = 'pending' | 'processing' | 'success' | 'cancelled' | 'failed' | 'refunded' | 'paid' | 'shipped' | 'neutral';
export interface StatusOption { slug: string; key: string; tone: StatusTone; }
export interface OrderSummary {
  id: number; number: string; status: string; statusKey: string; statusTone: StatusTone; currency: string;
  total: string; createdAt: string | null; customer: string; city: string; itemCount: number;
}
export interface OrderRow extends OrderSummary {
  paymentMethod: string; shippingMethods: string[]; paymentStatus: 'paid' | 'refunded' | 'unrecorded'; source: string;
  products: { name: string; sku: string; quantity: number }[];
}
export type OrderAddress = Partial<Record<'first_name' | 'last_name' | 'company' | 'address_1' | 'address_2' | 'city' | 'state' | 'postcode' | 'country' | 'email' | 'phone', string>>;
export interface OrderDetails extends OrderSummary {
  billing: OrderAddress; shipping: OrderAddress; paymentMethod: string; paidAt: string | null; shippingMethods: string[];
  shippingTotal: string; taxTotal: string; discountTotal: string;
  lines: { id: number; name: string; sku: string; quantity: number; subtotal: string; total: string; tax: string }[];
}
export interface OrderPage { orders: OrderRow[]; statuses: StatusOption[]; page: number; perPage: number; total: number; lastPage: number; }
export interface OverviewGroup {
  currency: string; orderCount: number; orderValue: string; averageValue: string; paidCount: number;
  awaitingPayment: number; readyToShip: number; failed: number;
  daily: { date: string; value: string }[]; statuses: { key: string; tone: StatusTone; count: number }[];
}
export interface OrderOverview { period: string; timezone: string; from: string; until: string; updatedAt: string; groups: OverviewGroup[]; }
export interface OrderQuery { page?: number; perPage?: number; search?: string; statuses?: readonly string[]; }

// Read-only WooCommerce orders through the existing session-protected Laravel endpoints.
@Injectable({ providedIn: 'root' })
export class OrdersApi {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(Auth);
  private readonly router = inject(Router);
  private readonly base = '/api/v1/orders';

  list(query: OrderQuery = {}) {
    let params = new HttpParams().set('table', 1).set('page', query.page || 1).set('per_page', query.perPage || 20);
    if (query.search?.trim()) params = params.set('search', query.search.trim());
    for (const slug of query.statuses || []) params = params.append('statuses[]', slug);
    return this.http.get<OrderPage>(this.base, { params }).pipe(catchError(error => this.fail(error)));
  }

  get(id: number) {
    return this.http.get<OrderDetails>(`${this.base}/${id}`).pipe(catchError(error => this.fail(error)));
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
