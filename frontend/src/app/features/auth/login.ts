import { DOCUMENT } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { LocaleService } from '../../core/locale';
import { SystemStatus } from '../../core/system-status';
import { Icon } from '../../shared/icon';
import { Branding } from '../../core/branding';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Auth } from '../../core/auth';
import { Router, RouterLink } from '@angular/router';

@Component({
  selector: 'crm-login',
  imports: [Icon, RouterLink],
  templateUrl: './login.html',
  host: { class: 'block' },
})
export class Login {
  private readonly document = inject(DOCUMENT);
  protected readonly locale = inject(LocaleService);
  protected readonly system = inject(SystemStatus);
  protected readonly branding = inject(Branding);
  protected readonly logoFailed = signal(false);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()]);
  protected readonly passwordVisible = signal(false);
  private readonly auth = inject(Auth);
  private readonly router = inject(Router);
  protected readonly submitting = signal(false);
  protected readonly errorKey = signal<'invalidCredentials' | 'tooManyAttempts' | 'sessionExpired' | 'loginUnavailable' | null>(null);

  constructor() {
    effect(() => {
      const site = this.branding.name();
      this.document.title = `${this.copy().auth.pageTitle} | ${site === 'CRM' ? site : site + ' CRM'}`;
    });
  }

  protected async signIn(event: Event): Promise<void> {
    event.preventDefault();
    if (this.submitting()) return;
    const form = event.currentTarget as HTMLFormElement;
    const values = new FormData(form);
    this.submitting.set(true);
    this.errorKey.set(null);
    try {
      await this.auth.login(String(values.get('identity') || ''), String(values.get('password') || ''), values.get('remember') === 'on');
      (form.elements.namedItem('password') as HTMLInputElement).value = '';
      await this.router.navigateByUrl(this.auth.home());
    } catch (error) {
      const status = error instanceof HttpErrorResponse ? error.status : 0;
      this.errorKey.set(status === 401 ? 'invalidCredentials' : status === 429 ? 'tooManyAttempts' : status === 419 ? 'sessionExpired' : 'loginUnavailable');
    } finally {
      this.submitting.set(false);
    }
  }
}
