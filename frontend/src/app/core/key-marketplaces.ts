import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { Auth } from './auth';

export type KeyMarketplace = 'eva' | 'kasta';
export interface KeyMarketplaceIntegration {
  provider: KeyMarketplace; usesUsername: boolean; username: string; hasSecret: boolean; apiUrl: string; documentationUrl: string;
  status: string; checks: Record<string, string>; checkedAt: string | null; revision: number;
}
export interface KeyMarketplaceInput { username?: string; secret: string; remove_credentials?: boolean; revision: number; }

// Root-only EVA (login and password) and Kasta (API key) accounts through Laravel; the CRM only reads from them.
@Injectable({ providedIn: 'root' })
export class KeyMarketplacesApi {
  private readonly http = inject(HttpClient); private readonly auth = inject(Auth); private readonly router = inject(Router);
  private base(provider: KeyMarketplace) { return `/api/v1/marketplace-integrations/${provider}`; }
  settings(provider: KeyMarketplace) { return this.http.get<KeyMarketplaceIntegration>(this.base(provider)).pipe(catchError(e => this.fail(e))); }
  save(provider: KeyMarketplace, data: KeyMarketplaceInput) { return this.http.put<KeyMarketplaceIntegration>(this.base(provider), data).pipe(catchError(e => this.fail(e))); }
  test(provider: KeyMarketplace) { return this.http.post<KeyMarketplaceIntegration>(this.base(provider) + '/test', {}).pipe(catchError(e => this.fail(e))); }
  private fail(error: HttpErrorResponse) { if (error.status === 401) { this.auth.clear(); void this.router.navigateByUrl('/login'); } return throwError(() => error); }
}
