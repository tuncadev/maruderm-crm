import type { ReadSnapshot } from '../shared/data-quality';
import { HttpClient, HttpErrorResponse, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { Auth } from './auth';
import type { StatusTone } from './orders';

export type CustomerSegment = 'vip' | 'atRisk' | 'new' | 'returning' | 'oneTime';
export type CustomerSort = 'name' | 'orders' | 'spend' | 'first' | 'last';
export interface Customer {
  id: string; name: string; email: string; phone: string; city: string; sources: string[];
  orders: number; purchases: number; spend: string; first: string; last: string; segment: CustomerSegment;
}
export interface CustomerOrder {
  source: string; id: number; account: number | null; number: string; createdAt: string; statusKey: string; statusTone: StatusTone;
  total: string; currency: string; itemCount: number;
}
/** One customer with every order (newest first) and the products they buy most. */
export interface CustomerDetails extends Omit<Customer, 'orders'> { orders: CustomerOrder[]; products: { name: string; sku: string; quantity: number }[]; }
export interface CustomerTotals {
  customers: number; buyers: number; repeat: number; new: number; previousNew: number; multiChannel: number;
  spend: string; lifetimeValue: string; ordersPerCustomer: number; vipThreshold: string;
}
export interface CustomerPage {
  snapshot?: ReadSnapshot; currency: string; updatedAt: string; unavailableSources: string[]; totals: CustomerTotals;
  segments: Record<CustomerSegment, number>; months: { month: string; new: number; returning: number }[];
  sources: { source: string; count: number }[]; cities: { city: string; count: number }[];
  top: Pick<Customer, 'id' | 'name' | 'sources' | 'purchases' | 'spend' | 'segment'>[];
  customers: Customer[]; page: number; perPage: number; total: number; lastPage: number;
}
export interface CustomerQuery { page?: number; search?: string; segment?: CustomerSegment | ''; source?: string; sort?: CustomerSort; direction?: 'asc' | 'desc'; }

// Read-only customers derived from website, Prom.ua and Rozetka orders through the session-protected Laravel API.
@Injectable({ providedIn: 'root' })
export class CustomersApi {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(Auth);
  private readonly router = inject(Router);

  list(query: CustomerQuery) {
    let params = new HttpParams().set('page', query.page || 1).set('per_page', 20);
    if (query.search?.trim()) params = params.set('search', query.search.trim());
    if (query.segment) params = params.set('segment', query.segment);
    if (query.source) params = params.set('source', query.source);
    if (query.sort) params = params.set('sort', query.sort).set('direction', query.direction || 'desc');
    return this.http.get<CustomerPage>('/api/v1/customers', { params }).pipe(catchError(error => this.fail(error)));
  }

  get(id: string) {
    return this.http.get<CustomerDetails>(`/api/v1/customers/${encodeURIComponent(id)}`).pipe(catchError(error => this.fail(error)));
  }

  private fail(error: HttpErrorResponse) {
    if (error.status === 401) {
      this.auth.clear();
      void this.router.navigateByUrl('/login');
    }
    return throwError(() => error);
  }
}
