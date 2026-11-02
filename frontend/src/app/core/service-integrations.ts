import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { Auth } from './auth';

export type ServiceProvider = 'meest' | 'ukrposhta' | 'checkbox' | 'vchasno' | 'turbosms';
export const SERVICE_PROVIDERS: readonly ServiceProvider[] = ['meest', 'ukrposhta', 'checkbox', 'vchasno', 'turbosms'];
export interface ServiceField { key: string; type: 'text' | 'secret' | 'toggle'; required: boolean; value: string | boolean; saved: boolean | null; }
export interface ServiceIntegration {
  provider: ServiceProvider; category: 'delivery' | 'fiscal' | 'communications'; fields: ServiceField[]; configured: boolean; apiUrl: string; documentationUrl: string;
  status: string; checks: Record<string, string>; checkedAt: string | null; revision: number;
}
export interface ServiceIntegrationInput { credentials?: Record<string, string | boolean>; remove_credentials?: boolean; revision: number; }

// Root-only delivery, fiscal and communications accounts through Laravel.
@Injectable({ providedIn: 'root' })
export class ServiceIntegrationsApi {
  private readonly http = inject(HttpClient); private readonly auth = inject(Auth); private readonly router = inject(Router);
  private base(provider: ServiceProvider) { return `/api/v1/service-integrations/${provider}`; }
  settings(provider: ServiceProvider) { return this.http.get<ServiceIntegration>(this.base(provider)).pipe(catchError(e => this.fail(e))); }
  save(provider: ServiceProvider, data: ServiceIntegrationInput) { return this.http.put<ServiceIntegration>(this.base(provider), data).pipe(catchError(e => this.fail(e))); }
  test(provider: ServiceProvider) { return this.http.post<ServiceIntegration>(this.base(provider) + '/test', {}).pipe(catchError(e => this.fail(e))); }
  private fail(error: HttpErrorResponse) { if (error.status === 401) { this.auth.clear(); void this.router.navigateByUrl('/login'); } return throwError(() => error); }
}
