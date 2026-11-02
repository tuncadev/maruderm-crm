import { StatusLabels } from '../../shared/status-labels';
import { CrmTable } from '../../shared/table';
import { RoleBadge } from '../../shared/role-badge';
import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { firstValueFrom } from 'rxjs';
import { Auth } from '../../core/auth';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { PeopleApi, type AccountRequest } from '../../core/people';
import { TeamApi } from '../../core/teams';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { REQUEST_TONES, ToneBadge } from '../../shared/tone-badge';
import { UI } from '../../shared/ui';

@Component({
  selector: 'crm-profile',
  imports: [CrmTable, RoleBadge, FormsModule, Icon, ToneBadge],
  templateUrl: './profile.html',
  host: { class: 'block text-zinc-900 dark:text-zinc-100' },
})
export class Profile {
  protected readonly labels = inject(StatusLabels);
  protected readonly auth = inject(Auth);
  protected readonly locale = inject(LocaleService);
  protected readonly branding = inject(Branding);
  protected readonly api = inject(PeopleApi);
  protected readonly teamsApi = inject(TeamApi);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].users);
  protected readonly rootCopy = computed(() => TRANSLATIONS[this.locale.language()].root);
  protected readonly ui = UI;
  protected readonly requestTones = REQUEST_TONES;
  protected readonly atelier = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly sectionLink = 'flex min-h-10 items-center whitespace-nowrap rounded-lg px-3 py-2 text-zinc-700 hover:bg-zinc-100 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600 dark:text-zinc-300 dark:hover:bg-zinc-800';
  protected readonly busy = signal(false);
  protected readonly error = signal('');
  protected readonly message = signal('');
  protected draft = this.api.draft(this.auth.user()!);
  protected creation = this.api.draft();
  protected removalReason = '';
  protected creationReason = '';
  protected requestTeam: number | null = null;
  protected readonly requests = signal<AccountRequest[]>([]);
  protected readonly teamOptions = signal<NonNullable<ReturnType<Auth['user']>>['teams']>([]);
  protected readonly canRequestUser = computed(
    () => !this.auth.isRoot() && this.auth.user()?.roles.includes('administrator'),
  );
  private readonly document = inject(DOCUMENT);
  constructor() {
    const document = this.document;
    effect(() => {
      document.title = `${this.copy().profile} | ${this.branding.name()} CRM`;
    });

    void this.load();
  }
  protected async load() {
    try {
      this.requests.set(await firstValueFrom(this.api.mine()));
      if (this.canRequestUser())
        this.teamOptions.set(await firstValueFrom(this.api.requestTeams()));
    } catch (e) {
      this.error.set(this.api.error(e));
    }
  }
  protected async save() {
    await this.run(async () => {
      const user = await firstValueFrom(this.api.profile(this.draft));
      this.auth.accept(user);
      this.draft = this.api.draft(user);
      this.locale.setLanguage(user.locale as (typeof this.locale.locales)[number]['code']);
      this.message.set(this.copy().saved);
    });
  }
  protected async upload(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;
    await this.run(async () => {
      this.auth.accept(await firstValueFrom(this.api.avatar(file)));
      this.message.set(this.copy().avatarSaved);
    });
    input.value = '';
  }
  protected async removeAvatar() {
    await this.run(async () => {
      this.auth.accept(await firstValueFrom(this.api.removeAvatar()));
      this.message.set(this.copy().avatarRemoved);
    });
  }
  protected async requestRemoval() {
    await this.run(async () => {
      await firstValueFrom(this.api.request('removal', this.removalReason));
      this.removalReason = '';
      this.message.set(this.copy().requestSent);
      await this.load();
    });
  }
  protected async requestCreation() {
    if (!this.requestTeam) return;
    await this.run(async () => {
      this.creation.team_ids = [this.requestTeam!];
      await firstValueFrom(this.api.request('create_user', this.creationReason, this.creation));
      this.creation = this.api.draft();
      this.creationReason = '';
      this.message.set(this.copy().requestSent);
      await this.load();
    });
  }
  protected jump(event: Event, id: string) {
    event.preventDefault();
    const target = this.document.getElementById(id);
    target?.scrollIntoView({ block: 'start' });
    target?.focus({ preventScroll: true });
  }
  protected pendingRemoval() {
    return this.requests().some((r) => r.kind === 'removal' && r.status === 'pending');
  }
  private async run(action: () => Promise<void>) {
    if (this.busy()) return;
    this.busy.set(true);
    this.error.set('');
    this.message.set('');
    try {
      await action();
    } catch (e) {
      this.error.set(this.api.error(e));
    } finally {
      this.busy.set(false);
    }
  }
}
