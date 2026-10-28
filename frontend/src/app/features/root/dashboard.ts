import { DOCUMENT } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { RouterLink, RouterOutlet } from '@angular/router';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { Icon } from '../../shared/icon';
import { TRANSLATIONS } from '../../../i18n/catalog';

// Static visual preview only. No staff records, authentication or mutations are connected.
@Component({
  selector: 'crm-root-dashboard',
  imports: [Icon, RouterLink, RouterOutlet],
  templateUrl: './dashboard.html',
  styleUrl: './dashboard.css',
})
export class RootDashboard {
  private readonly document = inject(DOCUMENT);
  protected readonly branding = inject(Branding);
  protected readonly locale = inject(LocaleService);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].root);
  protected readonly collapsed = signal(false);
  protected readonly logoFailed = signal(false);

  constructor() {
    this.collapsed.set(this.document.defaultView?.matchMedia('(max-width: 700px)').matches ?? false);
  }

  protected closeMobileMenu(): void {
    if (this.document.defaultView?.matchMedia('(max-width: 700px)').matches) {
      this.collapsed.set(true);
    }
  }
}
