import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { Auth } from './auth';

export const ROZETKA_LANGUAGES = ['uk', 'ru'] as const;
export type RozetkaLanguage = typeof ROZETKA_LANGUAGES[number];

export interface RozetkaValues { content_language: RozetkaLanguage; }
export interface RozetkaIntegration {
  username: string; hasPassword: boolean; settings: RozetkaValues; apiUrl: string; documentationUrl: string;
  status: string; checks: Record<string, string>; checkedAt: string | null; revision: number;
}
export interface RozetkaInput { username: string; password: string; remove_credentials?: boolean; settings: RozetkaValues; revision: number; }

// Root-only Rozetka Seller API account through Laravel; the CRM only reads from Rozetka.
@Injectable({ providedIn: 'root' })
export class RozetkaApi {
  private readonly http = inject(HttpClient); private readonly auth = inject(Auth); private readonly router = inject(Router);
  private readonly base = '/api/v1/marketplace-integrations/rozetka';
  settings() { return this.http.get<RozetkaIntegration>(this.base).pipe(catchError(e => this.fail(e))); }
  save(data: RozetkaInput) { return this.http.put<RozetkaIntegration>(this.base, data).pipe(catchError(e => this.fail(e))); }
  test() { return this.http.post<RozetkaIntegration>(this.base + '/test', {}).pipe(catchError(e => this.fail(e))); }
  private fail(error: HttpErrorResponse) { if (error.status === 401) { this.auth.clear(); void this.router.navigateByUrl('/login'); } return throwError(() => error); }
}
