import { StatusLabels } from '../../shared/status-labels';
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
import { SAMPLE_AUDIT } from '../../shared/sample-data';
import { OrdersApi, OverviewLoader, type OrderSummary } from '../../core/orders';
import { orderDate, orderMoney } from '../../shared/order-format';
import { CONNECTION_TONES, ORDER_TONES, ToneBadge } from '../../shared/tone-badge';
import { TONES, UI } from '../../shared/ui';
import { UserLabel } from '../../shared/user-label';
import { CrmTable } from '../../shared/table';
import { greeting, longDate } from '../../shared/dates';

// Root dashboard: requests, members, connections and store orders are live; the audit card is a design sample.
@Component({
  selector: 'crm-root-home',
  imports: [RouterLink, Icon, RoleBadge, SalesChart, ToneBadge, UserLabel, CrmTable],
  templateUrl: './home.html',
  host: { class: 'block w-full' },
})
export class RootHome {
  protected readonly labels = inject(StatusLabels);
  private readonly people = inject(PeopleApi);
  private readonly teamsApi = inject(TeamApi);
  protected readonly auth = inject(Auth);
  protected readonly locale = inject(LocaleService);
  protected readonly connections = inject(ConnectionsHealth);
  protected readonly ui = UI;
  protected readonly tones = TONES;
  protected readonly connectionTones = CONNECTION_TONES;
  protected readonly orderTones = ORDER_TONES;
  private readonly ordersApi = inject(OrdersApi);
  protected readonly overview = new OverviewLoader(this.ordersApi);
  protected readonly recent = signal<OrderSummary[]>([]);
  protected readonly recentFailed = signal(false);
  protected readonly audit = SAMPLE_AUDIT.slice(0, 5);
  protected readonly roles = STAFF_ROLES;
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly live = computed(() => TRANSLATIONS[this.locale.language()].administrator.liveOrders);
  protected readonly overviewCopy = computed(() => TRANSLATIONS[this.locale.language()].administrator.overviewData);
  protected readonly chart = computed(() => {
    const daily = this.overview.group()?.daily || [];
    const format = new Intl.DateTimeFormat(this.locale.language(), { day: 'numeric', month: 'short', timeZone: 'UTC' });
    return { days: daily.map(point => format.format(new Date(point.date + 'T12:00:00Z'))), values: daily.map(point => Number(point.value)) };
  });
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
    void this.overview.load();
    this.ordersApi.list({ perPage: 10 }).subscribe({ next: data => this.recent.set(data.orders.slice(0, 5)), error: () => this.recentFailed.set(true) });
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

  protected orderPrice(value: string, currency: string): string { return orderMoney(value, currency, this.locale.language()); }
  protected orderTime(value: string | null): string { return orderDate(value, this.locale.language()); }
  protected orderStatus(key: string): string { return this.labels.label('order', key); }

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
