import { UI } from '../../shared/ui';
import { STAFF_ROLES } from '../../core/roles';
import { RoleBadge } from '../../shared/role-badge';
import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { TeamApi, type CrmTeam } from '../../core/teams';
import { Icon } from '../../shared/icon';
import { TRANSLATIONS } from '../../../i18n/catalog';

@Component({ selector: 'crm-teams', imports: [RoleBadge, Icon, RouterLink], templateUrl: './teams.html', host: { class: 'mx-auto block max-w-7xl' } })
export class Teams {
  protected readonly roles = STAFF_ROLES;
  private readonly locale = inject(LocaleService);
  protected readonly api = inject(TeamApi);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].root);
  protected readonly ui = UI;
  protected readonly atelier = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly teams = signal<CrmTeam[]>([]);
  protected readonly rootTeams = computed(() => this.teams().filter(team => team.roles.includes('root')));
  protected readonly otherTeams = computed(() => this.teams().filter(team => !team.roles.includes('root')));
  protected readonly loading = signal(true);
  protected readonly failed = signal(false);

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { document.title = `${this.copy().teams} | ${branding.name()} CRM`; });
    this.load();
  }
  protected load(): void {
    this.loading.set(true);
    this.failed.set(false);
    this.api.list().subscribe({
      next: teams => { this.teams.set(teams); this.loading.set(false); },
      error: () => { this.failed.set(true); this.loading.set(false); },
    });
  }
}
