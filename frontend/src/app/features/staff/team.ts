import { StatusLabels } from '../../shared/status-labels';
import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { Auth } from '../../core/auth';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { PeopleApi, type AccountRequest } from '../../core/people';
import { STAFF_ROLES } from '../../core/roles';
import { TeamApi, type CrmTeam } from '../../core/teams';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { RoleBadge } from '../../shared/role-badge';
import { CrmTable } from '../../shared/table';
import { ACCOUNT_TONES, REQUEST_TONES, ToneBadge } from '../../shared/tone-badge';
import { UI } from '../../shared/ui';
import { UserLabel } from '../../shared/user-label';

// Team & access for non-Root staff: own teams (my-teams) and own requests (my-requests).
@Component({
  selector: 'crm-staff-team',
  imports: [RouterLink, Icon, RoleBadge, CrmTable, ToneBadge, UserLabel],
  templateUrl: './team.html',
  host: { class: 'block w-full' },
})
export class StaffTeam {
  protected readonly labels = inject(StatusLabels);
  protected readonly auth = inject(Auth);
  private readonly locale = inject(LocaleService);
  private readonly people = inject(PeopleApi);
  protected readonly api = inject(TeamApi);
  protected readonly ui = UI;
  protected readonly roles = STAFF_ROLES;
  protected readonly accountTones = ACCOUNT_TONES;
  protected readonly requestTones = REQUEST_TONES;
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly root = computed(() => TRANSLATIONS[this.locale.language()].root);
  protected readonly users = computed(() => TRANSLATIONS[this.locale.language()].users);
  protected readonly teams = signal<CrmTeam[]>([]);
  protected readonly requests = signal<AccountRequest[]>([]);
  protected readonly loading = signal(true);
  protected readonly failed = signal(false);
  protected readonly memberCount = computed(() => this.teams().reduce((sum, team) => sum + team.membersCount, 0));

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { document.title = `${this.copy().nav.team} | ${branding.name()} CRM`; });
    void this.load();
  }

  protected async load(): Promise<void> {
    this.failed.set(false);
    this.loading.set(true);
    try {
      const [teams, requests] = await Promise.all([firstValueFrom(this.api.mine()), firstValueFrom(this.people.mine())]);
      this.teams.set(teams);
      this.requests.set(requests);
    } catch {
      this.failed.set(true);
    } finally {
      this.loading.set(false);
    }
  }
}
