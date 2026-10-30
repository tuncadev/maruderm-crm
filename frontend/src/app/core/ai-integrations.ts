import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { Auth } from './auth';

export type AiProvider = 'openai' | 'anthropic' | 'gemini';
export type AiTestStatus = 'untested' | 'verified' | 'rejected' | 'rate_limited' | 'unavailable' | 'invalid_response' | 'workspace_required';
export interface AiIntegration {
  provider: AiProvider;
  name: string;
  endpoint: string;
  fields: string[];
  keyUrl: string;
  docsUrl: string;
  enabled: boolean;
  hasKey: boolean;
  keyPreview: string | null;
  settings: Record<string, string | number | boolean>;
  reasoningLevels: string[];
  testStatus: AiTestStatus;
  lastTestedAt: string | null;
  revision: number;
}
export interface AiSettingsInput {
  enabled: boolean;
  api_key: string;
  settings: Record<string, string | number | boolean>;
  revision: number;
}
export interface AiTestResult {
  status: AiTestStatus;
  models: string[];
  modelReasoning: Record<string, string[]>;
  modelsLimited: boolean;
  integration: AiIntegration;
}
@Injectable({ providedIn: 'root' })
export class AiIntegrationsApi {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(Auth);
  private readonly router = inject(Router);
  private readonly base = '/api/v1/ai-integrations';
  list() { return this.http.get<AiIntegration[]>(this.base).pipe(catchError(error => this.fail(error))); }
  get(provider: AiProvider) { return this.http.get<AiIntegration>(`${this.base}/${provider}`).pipe(catchError(error => this.fail(error))); }
  save(provider: AiProvider, data: AiSettingsInput) { return this.http.put<AiIntegration>(`${this.base}/${provider}`, data).pipe(catchError(error => this.fail(error))); }
  removeKey(integration: AiIntegration) { return this.http.put<AiIntegration>(`${this.base}/${integration.provider}`, { enabled: false, revision: integration.revision, settings: integration.settings, remove_key: true }).pipe(catchError(error => this.fail(error))); }
  test(provider: AiProvider) { return this.http.post<AiTestResult>(`${this.base}/${provider}/test`, {}).pipe(catchError(error => this.fail(error))); }
  private fail(error: HttpErrorResponse) {
    if (error.status === 401) { this.auth.clear(); void this.router.navigateByUrl('/login'); }
    return throwError(() => error);
  }
}
