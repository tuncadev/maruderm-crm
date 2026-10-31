import { HttpClient, HttpErrorResponse, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { Auth } from './auth';

export const SYNC_ITEMS = ['products', 'stock', 'prices', 'images', 'variations'] as const;
export const WEBHOOK_ITEMS = ['order_status', 'stock'] as const;
export const PAYMENT_TYPES = ['card', 'cash_on_delivery', 'bank_transfer', 'other'] as const;
export const DELIVERY_TYPES = ['nova_poshta', 'ukrposhta', 'courier', 'pickup', 'other'] as const;
export const BANK_FIELDS = ['account_name', 'bank_name', 'account_number', 'iban', 'bic', 'country_code'] as const;
export type SyncItem = typeof SYNC_ITEMS[number];
export type WebhookItem = typeof WEBHOOK_ITEMS[number];
export type PaymentType = typeof PAYMENT_TYPES[number];
export type DeliveryType = typeof DELIVERY_TYPES[number];
export type BankAccount = Record<typeof BANK_FIELDS[number], string>;

export interface StoreSettingsValues {
  order_source: string; api_version: 'wc/v3'; low_stock_threshold?: number;
  sync: Record<SyncItem, boolean>; webhooks: Record<WebhookItem, boolean>;
  payment_methods: Record<string, PaymentType>; delivery_methods: Record<string, DeliveryType>;
}
export interface StoreIntegration {
  storeUrl: string; hasKey: boolean; keyPreview: string | null; hasSecret: boolean; hasWebhookSecret: boolean; hasBridgeKey: boolean;
  source: 'database' | 'environment' | 'none'; settings: StoreSettingsValues; bankAccounts: BankAccount[];
  status: string; checks: Record<string, string>; checkedAt: string | null; revision: number;
}
export interface StoreIntegrationInput {
  store_url: string; consumer_key: string; consumer_secret: string; webhook_secret: string; bridge_key: string; remove_credentials?: boolean;
  settings: StoreSettingsValues; bank_accounts: BankAccount[]; revision: number;
}
export interface StoreMethod { id: string; title: string; enabled: boolean; methodTitle?: string; methodId?: string; zone?: string; }
export interface StoreOptions { paymentMethods: StoreMethod[]; deliveryMethods: StoreMethod[]; }

export interface ProductImage { src: string; alt: string; }
export interface ProductStock { price: string; regularPrice: string; salePrice: string; stockStatus: string; manageStock: boolean; stockQuantity: number | null; }
export interface Product extends ProductStock {
  id: number; name: string; sku: string; type: string; status: string; categories: string[]; images: ProductImage[];
  variationCount: number; permalink: string; modifiedAt: string | null;
}
export interface ProductVariation extends ProductStock { id: number; sku: string; attributes: { name: string; option: string }[]; image: ProductImage | null; }
export interface ProductDetails extends Product { currency: string; variations: ProductVariation[]; }
export interface ProductPage { products: Product[]; currency: string; page: number; perPage: number; total: number; lastPage: number; }
export interface ProductFilters { page: number; search: string; stock_status: string; type: string; }

@Injectable({ providedIn: 'root' })
export class StoreApi {
  private readonly http = inject(HttpClient); private readonly auth = inject(Auth); private readonly router = inject(Router);
  private readonly base = '/api/v1/store-integrations/woocommerce';
  settings() { return this.http.get<StoreIntegration>(this.base).pipe(catchError(e => this.fail(e))); }
  save(data: StoreIntegrationInput) { return this.http.put<StoreIntegration>(this.base, data).pipe(catchError(e => this.fail(e))); }
  test() { return this.http.post<StoreIntegration>(this.base + '/test', {}).pipe(catchError(e => this.fail(e))); }
  options() { return this.http.get<StoreOptions>(this.base + '/options').pipe(catchError(e => this.fail(e))); }
  products(filters: ProductFilters) {
    const params = new HttpParams({ fromObject: Object.fromEntries(Object.entries({ ...filters, per_page: 20 }).filter(([, value]) => value !== '').map(([key, value]) => [key, String(value)])) });
    return this.http.get<ProductPage>('/api/v1/products', { params }).pipe(catchError(e => this.fail(e)));
  }
  product(id: number) { return this.http.get<ProductDetails>('/api/v1/products/' + id).pipe(catchError(e => this.fail(e))); }
  private fail(error: HttpErrorResponse) { if (error.status === 401) { this.auth.clear(); void this.router.navigateByUrl('/login'); } return throwError(() => error); }
}
