import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { Auth } from '../../core/auth';
import { Branding } from '../../core/branding';
import { ConnectionsHealth } from '../../core/connections';
import { LocaleService } from '../../core/locale';
import { PeopleApi, type AccountRequest } from '../../core/people';
import { STAFF_ROLES } from '../../core/roles';
import { TeamApi } from '../../core/teams';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { RoleBadge } from '../../shared/role-badge';
import { SalesChart } from '../../shared/sales-chart';
import { money, SAMPLE_AUDIT, SAMPLE_ORDERS, SAMPLE_SALES, STATUS_TONES } from '../../shared/sample-data';
import { CONNECTION_TONES, ToneBadge } from '../../shared/tone-badge';
import { TONES, UI } from '../../shared/ui';
import { UserLabel } from '../../shared/user-label';
import { CrmTable } from '../../shared/table';
import { greeting, longDate } from '../../shared/dates';

// Root dashboard: requests, members and connections are live; store figures stay sample data
// until the store overview moves into this application.
@Component({
  selector: 'crm-root-home',
  imports: [RouterLink, Icon, RoleBadge, SalesChart, ToneBadge, UserLabel, CrmTable],
  templateUrl: './home.html',
  host: { class: 'mx-auto block max-w-7xl' },
})
export class RootHome {
  private readonly people = inject(PeopleApi);
  private readonly teamsApi = inject(TeamApi);
  protected readonly auth = inject(Auth);
  protected readonly locale = inject(LocaleService);
  protected readonly connections = inject(ConnectionsHealth);
  protected readonly ui = UI;
  protected readonly tones = TONES;
  protected readonly connectionTones = CONNECTION_TONES;
  protected readonly statusTones = STATUS_TONES;
  protected readonly orders = SAMPLE_ORDERS.slice(0, 5);
  protected readonly audit = SAMPLE_AUDIT.slice(0, 5);
  protected readonly sales = SAMPLE_SALES;
  protected readonly roles = STAFF_ROLES;
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly users = computed(() => TRANSLATIONS[this.locale.language()].users);
  protected readonly requests = signal<AccountRequest[]>([]);
  protected readonly pendingTotal = signal(0);
  protected readonly userTotal = signal<number | null>(null);
  protected readonly membersByRole = signal<Partial<Record<string, number>>>({});
  protected readonly teamCount = signal<number | null>(null);
  protected readonly busy = signal<number | null>(null);
  protected readonly error = signal('');
  protected readonly message = signal('');
  protected readonly today = computed(() => longDate(this.locale.language()));
  protected readonly hello = computed(() => greeting(this.copy().greetings, this.auth.user()?.name.split(' ')[0] || this.auth.user()?.username || ''));
  protected readonly connected = computed(() => this.connections.items().filter(item => item.state === 'connected').length);
  protected readonly memberTotal = computed(() => Object.values(this.membersByRole()).reduce<number>((sum, value) => sum + (value || 0), 0));

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { document.title = `${this.copy().nav.dashboard} | ${branding.name()} CRM`; });
    void this.connections.load();
    void this.loadRequests();
    this.people.users().subscribe({ next: data => this.userTotal.set(data.total), error: () => undefined });
    this.teamsApi.list().subscribe({
      next: teams => {
        const counts: Partial<Record<string, number>> = {};
        for (const team of teams) for (const role of team.roles) counts[role] = (counts[role] || 0) + team.membersCount;
        this.membersByRole.set(counts);
        this.teamCount.set(teams.length);
      },
      error: () => undefined,
    });
  }

  protected price(value: number): string { return money(value, this.locale.language()); }

  protected async review(request: AccountRequest, decision: 'approve' | 'reject'): Promise<void> {
    if (this.busy()) return;
    this.busy.set(request.id);
    this.error.set('');
    this.message.set('');
    try {
      const result = await firstValueFrom(this.people.review(request.id, decision, ''));
      this.message.set(result.passwordLink ? (result.passwordLink === 'sent' ? this.users().passwordLinkSent : this.users().passwordEmailFailed) : this.users().reviewSaved);
      await this.loadRequests();
    } catch (e) {
      this.error.set(this.people.error(e));
    } finally {
      this.busy.set(null);
    }
  }

  private async loadRequests(): Promise<void> {
    try {
      const data = await firstValueFrom(this.people.requests('pending'));
      this.requests.set(data.requests.slice(0, 3));
      this.pendingTotal.set(data.total);
    } catch (e) {
      this.error.set(this.people.error(e));
    }
  }
}
