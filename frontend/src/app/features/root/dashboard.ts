import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { Icon } from '../../shared/icon';
import { TRANSLATIONS } from '../../../i18n/catalog';

// Static visual preview only. No staff records, authentication or mutations are connected.
@Component({
  selector: 'crm-root-dashboard',
  imports: [Icon, RouterLink],
  templateUrl: './dashboard.html',
  styleUrl: './dashboard.css',
})
export class RootDashboard {
  protected readonly branding = inject(Branding);
  protected readonly locale = inject(LocaleService);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].root);
  protected readonly collapsed = signal(false);
  protected readonly logoFailed = signal(false);

  constructor() {
    const document = inject(DOCUMENT);
    this.collapsed.set(document.defaultView?.matchMedia("(max-width: 700px)").matches ?? false);
    effect(() => { document.title = `${this.copy().title} | ${this.branding.name()} CRM`; });
  }
}
