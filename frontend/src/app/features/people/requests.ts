import { StatusLabels } from '../../shared/status-labels';
import { UserLabel } from '../../shared/user-label';
import { Branding } from '../../core/branding';
import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { firstValueFrom } from 'rxjs';
import { LocaleService } from '../../core/locale';
import { PeopleApi, type AccountRequest } from '../../core/people';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { REQUEST_TONES, ToneBadge } from '../../shared/tone-badge';
import { TONES, UI } from '../../shared/ui';
@Component({
  selector: 'crm-staff-requests',
  imports: [UserLabel, FormsModule, Icon, ToneBadge],
  templateUrl: './requests.html',
  host: { class: 'block text-zinc-900 dark:text-zinc-100' },
})
export class Requests {
  protected readonly labels = inject(StatusLabels);
  protected readonly api = inject(PeopleApi);
  private readonly locale = inject(LocaleService);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].users);
  protected readonly ui = UI;
  protected readonly tones = TONES;
  protected readonly requestTones = REQUEST_TONES;
  protected readonly statuses = ['pending', 'approved', 'rejected'] as const;
  protected readonly atelier = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly requests = signal<AccountRequest[]>([]);
  protected readonly busy = signal(false);
  protected readonly loading = signal(true);
  protected readonly error = signal('');
  protected readonly message = signal('');
  protected status = 'pending';
  protected page = 1;
  protected lastPage = 1;
  protected selected: AccountRequest | null = null;
  protected decision: 'approve' | 'reject' = 'approve';
  protected note = '';
  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => {
      document.title = `${this.copy().requests} | ${branding.name()} CRM`;
    });

    void this.load();
  }
  protected async load(page = 1) {
    this.loading.set(true);
    try {
      const data = await firstValueFrom(this.api.requests(this.status, page));
      this.requests.set(data.requests);
      this.page = data.page;
      this.lastPage = data.lastPage;
    } catch (e) {
      this.error.set(this.api.error(e));
    } finally {
      this.loading.set(false);
    }
  }
  protected open(request: AccountRequest, decision: 'approve' | 'reject') {
    this.selected = request;
    this.decision = decision;
    this.note = '';
    this.error.set('');
    this.message.set('');
  }
  protected async submit() {
    if (!this.selected || this.busy()) return;
    this.busy.set(true);
    this.error.set('');
    try {
      const result = await firstValueFrom(
        this.api.review(
          this.selected.id,
          this.decision,
          this.note,
        ),
      );
      this.selected = null;
      this.message.set(result.passwordLink ? (result.passwordLink === 'sent' ? this.copy().passwordLinkSent : this.copy().passwordEmailFailed) : this.copy().reviewSaved);
      await this.load(this.page);
    } catch (e) {
      this.error.set(this.api.error(e));
    } finally {
      this.busy.set(false);
    }
  }
}
