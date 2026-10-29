import { AvatarBackground } from '../../shared/avatar-background';
import { UserLabel } from '../../shared/user-label';
import { RoleBadge } from '../../shared/role-badge';
import { NgStyle } from '@angular/common';
import { Appearance } from '../../core/appearance';
import { ThemeSwitch } from '../../shared/theme-switch';
import { DOCUMENT } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { Router, RouterLink, RouterOutlet, RouterLinkActive } from '@angular/router';
import { Auth } from '../../core/auth';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { Icon } from '../../shared/icon';
import { TRANSLATIONS } from '../../../i18n/catalog';

// Staff data is protected by server-side team permissions; this shell is Root-only.
@Component({
  selector: 'crm-root-dashboard',
  imports: [AvatarBackground, UserLabel, RoleBadge, NgStyle, ThemeSwitch, Icon, RouterLink, RouterOutlet, RouterLinkActive],
  templateUrl: './dashboard.html',
  styleUrl: './dashboard.css',
})
export class RootDashboard {
  private readonly document = inject(DOCUMENT);
  private readonly router = inject(Router);
  protected readonly appearance = inject(Appearance);
  protected readonly auth = inject(Auth);
  protected readonly loggingOut = signal(false);
  protected readonly logoutError = signal(false);
  protected readonly branding = inject(Branding);
  protected readonly locale = inject(LocaleService);
  protected readonly userCopy = computed(() => TRANSLATIONS[this.locale.language()].users);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].root);
  protected readonly aiCopy = computed(() => TRANSLATIONS[this.locale.language()].ai);
  protected readonly marketplaceCopy = computed(() => TRANSLATIONS[this.locale.language()].marketplace);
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

  protected async logout(): Promise<void> {
    this.loggingOut.set(true);
    this.logoutError.set(false);
    try {
      await this.auth.logout();
      await this.router.navigateByUrl('/login');
    } catch {
      this.logoutError.set(true);
    } finally {
      this.loggingOut.set(false);
    }
  }
}
