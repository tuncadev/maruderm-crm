import { DOCUMENT } from '@angular/common';
import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { Auth } from '../../core/auth';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';

@Component({
  selector: 'crm-password',
  imports: [FormsModule, RouterLink],
  templateUrl: './password.html',
  host: { class: 'block min-h-svh text-zinc-900 dark:text-zinc-100' },
})
export class PasswordPage {
  protected readonly locale = inject(LocaleService);
  protected readonly branding = inject(Branding);
  protected readonly logoFailed = signal(false);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].password);
  protected readonly setting = inject(ActivatedRoute).snapshot.routeConfig?.path === 'password/set';
  private readonly document = inject(DOCUMENT);
  private readonly http = inject(HttpClient);
  private readonly auth = inject(Auth);
  private readonly token: string;
  private readonly email: string;
  protected readonly busy = signal(false);
  protected readonly complete = signal(false);
  protected readonly error = signal('');
  protected identity = '';
  protected password = '';
  protected confirmation = '';

  constructor() {
    const location = this.document.defaultView?.location;
    const params = new URLSearchParams(location?.hash.slice(1));
    this.token = params.get('token') || '';
    this.email = params.get('email') || '';
    // Keep the bearer link only in memory, outside history, storage and HTTP URLs.
    if (location?.hash) this.document.defaultView?.history.replaceState(null, '', location.pathname);
    effect(() => { this.document.title = `${this.setting ? this.copy().title : this.copy().requestTitle} | ${this.branding.name()} CRM`; });
  }

  protected async submit() {
    if (this.busy()) return;
    this.error.set('');
    if (this.setting && (!/^[a-f0-9]{64}$/.test(this.token) || !this.email)) {
      this.error.set(this.copy().invalid); return;
    }
    if (this.setting && this.password !== this.confirmation) {
      this.error.set(this.copy().mismatch); return;
    }
    this.busy.set(true);
    try {
      await firstValueFrom(this.http.get('/api/v1/auth/csrf'));
      await firstValueFrom(this.http.post('/api/v1/password/' + (this.setting ? 'reset' : 'email'), this.setting
        ? { email: this.email, token: this.token, password: this.password, password_confirmation: this.confirmation }
        : { identity: this.identity }));
      this.password = ''; this.confirmation = '';
      if (this.setting) this.auth.clear();
      this.complete.set(true);
    } catch (e) {
      const errors = e instanceof HttpErrorResponse ? Object.values(e.error?.errors || {}).flat() : [];
      this.error.set(e instanceof HttpErrorResponse && e.status === 429 ? this.copy().limit
        : errors.includes('mail_unavailable') ? this.copy().unavailable
        : errors.includes('password_link_invalid') ? this.copy().invalid : this.copy().failure);
    } finally { this.busy.set(false); }
  }
}
