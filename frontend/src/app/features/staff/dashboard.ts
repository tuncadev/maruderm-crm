import { AvatarBackground } from '../../shared/avatar-background';
import { UserLabel } from '../../shared/user-label';
import { RoleBadge } from '../../shared/role-badge';
import { NgStyle } from '@angular/common';
import { Appearance } from '../../core/appearance';
import { ThemeSwitch } from '../../shared/theme-switch';
import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { Auth } from '../../core/auth';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { TeamApi, type CrmTeam } from '../../core/teams';
import { Icon } from '../../shared/icon';
import { TRANSLATIONS } from '../../../i18n/catalog';

@Component({ selector: 'crm-staff-dashboard', imports: [AvatarBackground, UserLabel, RoleBadge, NgStyle, ThemeSwitch, Icon, RouterLink], templateUrl: './dashboard.html', styleUrl: './dashboard.css' })
export class StaffDashboard {
  protected readonly appearance = inject(Appearance);
  protected readonly auth = inject(Auth);
  protected readonly branding = inject(Branding);
  protected readonly locale = inject(LocaleService);
  protected readonly api = inject(TeamApi);
  protected readonly userCopy = computed(() => TRANSLATIONS[this.locale.language()].users);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].root);
  protected readonly teams = signal<CrmTeam[]>([]);
  protected readonly loading = signal(true);
  protected readonly failed = signal(false);
  protected readonly logoFailed = signal(false);
  protected readonly loggingOut = signal(false);
  protected readonly logoutError = signal(false);
  private readonly router = inject(Router);

  constructor() {
    const document = inject(DOCUMENT);
    effect(() => { document.title = `${this.copy().roleDashboard.replace('{role}', this.api.role(this.auth.primaryRole()))} | ${this.branding.name()} CRM`; });
    this.load();
  }
  protected load(): void {
    this.failed.set(false); this.loading.set(true);
    this.api.mine().subscribe({ next: teams => { this.teams.set(teams); this.loading.set(false); }, error: () => { this.failed.set(true); this.loading.set(false); } });
  }
  protected async logout(): Promise<void> {
    this.loggingOut.set(true); this.logoutError.set(false);
    try { await this.auth.logout(); await this.router.navigateByUrl('/login'); }
    catch { this.logoutError.set(true); }
    finally { this.loggingOut.set(false); }
  }
}
