import { HttpClient, HttpErrorResponse, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { Auth } from './auth';

export const PAYERS = ['Sender', 'Recipient'] as const;
export const CARGO_TYPES = ['Parcel', 'Cargo', 'Documents'] as const;
export const PAYMENT_METHODS = ['Cash', 'NonCash'] as const;
export type Payer = typeof PAYERS[number];
export type CargoType = typeof CARGO_TYPES[number];
export type PaymentMethod = typeof PAYMENT_METHODS[number];

export interface NovaPoshtaSender {
  counterparty_ref: string; counterparty_name: string; contact_ref: string; contact_name: string; phone: string;
  city_ref: string; city_name: string; warehouse_ref: string; warehouse_name: string; warehouse_number: string;
}
export interface NovaPoshtaShipment {
  payer: Payer; cod_payer: Payer; cargo_type: CargoType; payment_method: PaymentMethod;
  weight: number; length: number; width: number; height: number; description: string;
}
export interface NovaPoshtaValues { sender: NovaPoshtaSender; shipment: NovaPoshtaShipment; }
export interface NovaPoshtaIntegration {
  hasKey: boolean; keyPreview: string | null; settings: NovaPoshtaValues;
  status: string; checks: Record<string, string>; checkedAt: string | null; revision: number;
}
export interface NovaPoshtaInput { api_key: string; remove_key?: boolean; settings: NovaPoshtaValues; revision: number; }
export interface NpContact { ref: string; name: string; phone: string; }
export interface NpCounterparty { ref: string; name: string; contacts: NpContact[]; }
export interface NpCity { ref: string; name: string; area: string; }
export interface NpWarehouse { ref: string; name: string; number: string; }

// Root-only Nova Poshta settings and read-only directory lookups through Laravel.
@Injectable({ providedIn: 'root' })
export class ShippingApi {
  private readonly http = inject(HttpClient); private readonly auth = inject(Auth); private readonly router = inject(Router);
  private readonly base = '/api/v1/shipping-integrations/nova-poshta';
  settings() { return this.http.get<NovaPoshtaIntegration>(this.base).pipe(catchError(e => this.fail(e))); }
  save(data: NovaPoshtaInput) { return this.http.put<NovaPoshtaIntegration>(this.base, data).pipe(catchError(e => this.fail(e))); }
  test() { return this.http.post<NovaPoshtaIntegration>(this.base + '/test', {}).pipe(catchError(e => this.fail(e))); }
  senders() { return this.http.get<{ senders: NpCounterparty[] }>(this.base + '/senders').pipe(catchError(e => this.fail(e))); }
  cities(search: string) { return this.http.get<{ cities: NpCity[] }>(this.base + '/cities', { params: new HttpParams().set('search', search) }).pipe(catchError(e => this.fail(e))); }
  warehouses(cityRef: string, search: string) {
    return this.http.get<{ warehouses: NpWarehouse[] }>(this.base + '/warehouses', { params: new HttpParams().set('city_ref', cityRef).set('search', search) }).pipe(catchError(e => this.fail(e)));
  }
  private fail(error: HttpErrorResponse) { if (error.status === 401) { this.auth.clear(); void this.router.navigateByUrl('/login'); } return throwError(() => error); }
}
