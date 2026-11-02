import { StatusLabels } from '../../shared/status-labels';
import { DOCUMENT } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, inject, input, OnDestroy, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { Branding } from '../../core/branding';
import { ConnectionsHealth } from '../../core/connections';
import { LocaleService } from '../../core/locale';
import { ROZETKA_LANGUAGES, RozetkaApi, type RozetkaInput, type RozetkaIntegration } from '../../core/rozetka';
import { TRANSLATIONS, type Messages } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { INTEGRATION_BRANDS } from '../../shared/integration-brands';
import { ToneBadge } from '../../shared/tone-badge';
import { UI, type Tone } from '../../shared/ui';

type Copy = Messages['marketplace']['rozetka'];
const STATUS_TONES: Record<string, Tone> = { connected: 'green', partial: 'amber', rejected: 'red', unavailable: 'red', not_tested: 'zinc' };

// Root Rozetka settings: Seller API username, password and content language. The CRM only reads from Rozetka.
@Component({
  selector: 'crm-rozetka-settings',
  imports: [FormsModule, RouterLink, Icon, ToneBadge],
  templateUrl: './rozetka.html',
  host: { class: 'block w-full' },
})
export class RozetkaSettings implements OnDestroy {
  protected readonly labels = inject(StatusLabels);
  private readonly api = inject(RozetkaApi);
  private readonly locale = inject(LocaleService);
  private readonly connections = inject(ConnectionsHealth);
  /** Rendered inside the Integrations hub panel: no page header, plus a Cancel button. */
  readonly embedded = input(false);
  protected readonly ui = UI;
  protected readonly brand = INTEGRATION_BRANDS.rozetka;
  protected readonly languages = ROZETKA_LANGUAGES;
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].marketplace.rozetka);
  protected readonly atelier = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly data = signal<RozetkaIntegration | null>(null);
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);
  protected readonly dirty = signal(false);
  protected readonly error = signal('');
  protected readonly notice = signal('');
  protected readonly replacingPassword = signal(false);
  protected form: RozetkaInput | null = null;

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { if (!this.embedded()) document.title = `${this.copy().title} | ${branding.name()} CRM`; });
    void this.load();
  }

  ngOnDestroy(): void { if (this.form) this.form.password = ''; }

  protected tone(status: string): Tone { return STATUS_TONES[status] ?? 'zinc'; }
  protected status(status: string): string { return this.labels.label('integration', status); }
  protected check(state: string): string { return this.labels.label('check', state); }
  protected checkLabel(scope: string): string { return this.copy().checks[scope as keyof Copy['checks']] ?? scope; }
  protected checkTone(state: string): Tone { return state === 'available' ? 'green' : 'red'; }
  protected checkEntries(data: RozetkaIntegration): [string, string][] { return Object.entries(data.checks); }
  protected date(value: string): string { return new Intl.DateTimeFormat(this.locale.language(), { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)); }
  protected changed(): void { this.dirty.set(true); this.notice.set(''); }

  protected cancel(): void { this.notice.set(''); void this.load(); }

  protected async load(): Promise<void> {
    this.loading.set(true);
    this.error.set('');
    try { this.apply(await firstValueFrom(this.api.settings())); }
    catch (e) { this.fail(e); }
    finally { this.loading.set(false); }
  }

  protected async save(): Promise<void> {
    const form = this.form;
    if (!form) return;
    await this.run(async () => {
      this.apply(await firstValueFrom(this.api.save(form)));
      this.notice.set(this.copy().saved);
      void this.connections.load();
    });
  }

  protected async removeCredentials(): Promise<void> {
    const form = this.form;
    if (!form) return;
    await this.run(async () => {
      this.apply(await firstValueFrom(this.api.save({ ...form, username: '', password: '', remove_credentials: true })));
      this.notice.set(this.copy().credentialsRemoved);
      void this.connections.load();
    });
  }

  protected async test(): Promise<void> {
    await this.run(async () => {
      const result = await firstValueFrom(this.api.test());
      this.data.set(result);
      if (this.form) this.form.revision = result.revision;
      this.notice.set(`${this.copy().testComplete} ${this.status(result.status)}`);
      void this.connections.load();
    });
  }

  private apply(data: RozetkaIntegration): void {
    this.data.set(data);
    this.form = { username: data.username, password: '', settings: structuredClone(data.settings), revision: data.revision };
    this.replacingPassword.set(false);
    this.dirty.set(false);
  }

  private async run(action: () => Promise<void>): Promise<void> {
    this.busy.set(true);
    this.error.set('');
    this.notice.set('');
    try { await action(); }
    catch (e) { if (this.form) this.form.password = ''; this.fail(e); }
    finally { this.busy.set(false); }
  }

  private fail(error: unknown): void {
    const status = error instanceof HttpErrorResponse ? error.status : 0;
    this.error.set(status === 409 ? this.copy().conflict : status === 422 ? this.copy().validationError : this.copy().requestError);
  }
}
