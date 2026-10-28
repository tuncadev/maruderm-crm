import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { LocaleService } from '../../core/locale';
import { SystemStatus } from '../../core/system-status';
import { Icon } from '../../shared/icon';
import { Branding } from '../../core/branding';
import { TRANSLATIONS } from '../../../i18n/catalog';

@Component({
  selector: 'crm-login',
  imports: [Icon],
  templateUrl: './login.html',
  styleUrl: './login.css',
})
export class Login {
  private readonly document = inject(DOCUMENT);
  protected readonly locale = inject(LocaleService);
  protected readonly system = inject(SystemStatus);
  protected readonly branding = inject(Branding);
  protected readonly logoFailed = signal(false);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()]);
  protected readonly passwordVisible = signal(false);
  protected readonly previewClicked = signal(false);

  constructor() {
    effect(() => {
      const site = this.branding.name();
      this.document.title = `${this.copy().auth.pageTitle} | ${site === 'CRM' ? site : site + ' CRM'}`;
    });
  }

  protected preview(event: Event): void {
    // Owner scope: visual preview only. Never serialize, persist or send form values.
    event.preventDefault();
    this.previewClicked.set(true);
  }
}
