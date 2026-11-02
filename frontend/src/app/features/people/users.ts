import { StatusLabels } from '../../shared/status-labels';
import { CrmTable } from '../../shared/table';
import { UserLabel } from '../../shared/user-label';
import { RoleBadge } from '../../shared/role-badge';
import { Branding } from '../../core/branding';
import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, ElementRef, inject, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { firstValueFrom } from 'rxjs';
import { Auth, type StaffUser } from '../../core/auth';
import { LocaleService } from '../../core/locale';
import { PeopleApi, type AccountAction } from '../../core/people';
import { TeamApi, type CrmTeam } from '../../core/teams';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { ACCOUNT_TONES, ToneBadge } from '../../shared/tone-badge';
import { UI } from '../../shared/ui';

@Component({
  selector: 'crm-users',
  imports: [CrmTable, UserLabel, RoleBadge, FormsModule, RouterLink, Icon, ToneBadge],
  templateUrl: './users.html',
  host: { class: 'block text-zinc-900 dark:text-zinc-100' },
})
export class Users {
  protected readonly labels = inject(StatusLabels);
  protected readonly auth = inject(Auth);
  protected readonly locale = inject(LocaleService);
  protected readonly api = inject(PeopleApi);
  protected readonly teamsApi = inject(TeamApi);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].users);
  protected readonly ui = UI;
  protected readonly accountTones = ACCOUNT_TONES;
  protected readonly atelier = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  private readonly drawerClose = viewChild<ElementRef<HTMLButtonElement>>('drawerClose');
  private readonly confirmCancel = viewChild<ElementRef<HTMLButtonElement>>('confirmCancel');
  protected readonly users = signal<StaffUser[]>([]);
  protected readonly teams = signal<CrmTeam[]>([]);
  protected readonly busy = signal(false);
  protected readonly loading = signal(true);
  protected readonly error = signal('');
  protected readonly message = signal('');
  protected readonly editor = signal(false);
  protected readonly editingUser = signal<StaffUser | null>(null);
  protected draft = this.api.draft();
  protected editingId: number | undefined;
  protected search = '';
  protected page = 1;
  protected lastPage = 1;
  protected total = 0;
  protected pending: { user: StaffUser; action: AccountAction } | null = null;
  protected reason = '';
  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => {
      document.title = `${this.copy().users} | ${branding.name()} CRM`;
    });

    // Move focus into the drawer and the confirmation dialog when they open.
    effect(() => this.drawerClose()?.nativeElement.focus());
    effect(() => this.confirmCancel()?.nativeElement.focus());
    void this.load();
    void firstValueFrom(this.teamsApi.list())
      .then((teams) => this.teams.set(teams.filter((t) => !t.roles.includes('root'))))
      .catch((e) => this.error.set(this.api.error(e)));
    inject(ActivatedRoute)
      .queryParamMap.pipe(takeUntilDestroyed())
      .subscribe((p) => {
        if (p.get('edit')) void this.openById(Number(p.get('edit')));
        else if (p.has('create')) {
          this.open();
          const id = Number(p.get('team'));
          if (id) this.draft.team_ids = [id];
        }
      });
  }
  protected async load(page = 1) {
    this.loading.set(true);
    try {
      const result = await firstValueFrom(this.api.users(this.search, page));
      this.users.set(result.users);
      this.page = result.page;
      this.lastPage = result.lastPage;
      this.total = result.total;
    } catch (e) {
      this.error.set(this.api.error(e));
    } finally {
      this.loading.set(false);
    }
  }
  protected open(user?: StaffUser) {
    this.error.set('');
    this.message.set('');
    this.pending = null;
    if (user?.isRoot) {
      this.error.set(this.copy().rootProtectedInfo);
      return;
    }
    this.editingUser.set(user || null);
    this.editingId = user?.id;
    this.draft = this.api.draft(user);
    this.editor.set(true);
  }
  protected closeEditor() {
    if (this.busy()) return;
    this.editor.set(false);
    this.error.set('');
  }
  protected actionHint(action: AccountAction): string {
    const copy = this.atelier().users;
    return { activate: copy.activateHint, disable: copy.disableHint, block: copy.blockHint, remove: copy.removeHint }[action];
  }
  private async openById(id: number) {
    if (!Number.isInteger(id) || id < 1) return;
    try {
      this.open(await firstValueFrom(this.api.user(id)));
    } catch (e) {
      this.error.set(this.api.error(e));
    }
  }
  protected toggleTeam(id: number, event: Event) {
    this.draft.team_ids = (event.target as HTMLInputElement).checked
      ? [...this.draft.team_ids, id]
      : this.draft.team_ids.filter((value) => value !== id);
  }
  protected async save() {
    if (this.busy()) return;
    this.busy.set(true);
    this.error.set('');
    try {
      const result = await firstValueFrom(this.api.saveUser(this.draft, this.editingId));
      this.editor.set(false);
      this.draft = this.api.draft();
      this.message.set(result.passwordLink ? (result.passwordLink === 'sent' ? this.copy().passwordLinkSent : this.copy().passwordEmailFailed) : this.copy().saved);
      await this.load(this.page);
    } catch (e) {
      this.error.set(this.api.error(e));
    } finally {
      this.busy.set(false);
    }
  }
  protected async sendLink(user: StaffUser) {
    if (this.busy()) return;
    this.busy.set(true); this.error.set(''); this.message.set('');
    try {
      await firstValueFrom(this.api.sendPasswordLink(user.id));
      this.message.set(this.copy().passwordLinkSent);
    } catch (e) { this.error.set(this.api.error(e)); }
    finally { this.busy.set(false); }
  }
  protected confirm(user: StaffUser, action: AccountAction) {
    this.pending = { user, action };
    this.reason = '';
    this.error.set('');
  }
  protected async perform() {
    if (!this.pending || this.busy()) return;
    this.busy.set(true);
    this.error.set('');
    try {
      const result = await firstValueFrom(this.api.status(this.pending.user.id, this.pending.action, this.reason));
      if (this.editingUser()?.id === result.id) {
        this.editingUser.set(result);
        if (result.status === 'removed') this.editor.set(false);
      }
      this.pending = null;
      this.message.set(this.copy().saved);
      await this.load(this.page);
    } catch (e) {
      this.error.set(this.api.error(e));
    } finally {
      this.busy.set(false);
    }
  }
}
