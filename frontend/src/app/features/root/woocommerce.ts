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
import {
  BANK_FIELDS, DELIVERY_TYPES, PAYMENT_TYPES, StoreApi, SYNC_ITEMS, WEBHOOK_ITEMS,
  type BankAccount, type StoreIntegration, type StoreIntegrationInput, type StoreOptions,
} from '../../core/store';
import { TRANSLATIONS, type Messages } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { ToneBadge } from '../../shared/tone-badge';
import { UI, type Tone } from '../../shared/ui';

type Copy = Messages['store']['settings'];
const STATUS_TONES: Record<string, Tone> = { connected: 'green', partial: 'amber', rejected: 'red', unavailable: 'red', not_tested: 'zinc' };

// Root WooCommerce settings: connection, catalog sync, method mappings and bank details. The CRM never writes to the store.
@Component({
  selector: 'crm-woocommerce-settings',
  imports: [FormsModule, RouterLink, Icon, ToneBadge],
  templateUrl: './woocommerce.html',
  host: { class: 'block w-full' },
})
export class WooCommerceSettings implements OnDestroy {
  protected readonly labels = inject(StatusLabels);
  private readonly api = inject(StoreApi);
  private readonly locale = inject(LocaleService);
  private readonly connections = inject(ConnectionsHealth);
  /** Rendered inside the Integrations hub panel: no page header, plus a Cancel button. */
  readonly embedded = input(false);
  protected readonly ui = UI;
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].store.settings);
  protected readonly atelier = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly syncItems = SYNC_ITEMS;
  protected readonly webhookItems = WEBHOOK_ITEMS;
  protected readonly paymentTypes = PAYMENT_TYPES;
  protected readonly deliveryTypes = DELIVERY_TYPES;
  protected readonly bankFields = BANK_FIELDS;
  protected readonly data = signal<StoreIntegration | null>(null);
  protected readonly options = signal<StoreOptions | null>(null);
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);
  protected readonly dirty = signal(false);
  protected readonly error = signal('');
  protected readonly notice = signal('');
  protected readonly optionsError = signal(false);
  protected readonly replacing = signal<string[]>([]);
  protected form: StoreIntegrationInput | null = null;

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { if (!this.embedded()) document.title = `${this.copy().title} | ${branding.name()} CRM`; });
    void this.load();
  }

  ngOnDestroy(): void { this.clearSecrets(); }

  protected tone(status: string): Tone { return STATUS_TONES[status] ?? 'zinc'; }
  protected status(status: string): string { return this.labels.label('integration', status); }
  protected check(state: string): string { return this.labels.label('check', state); }
  protected checkLabel(scope: string): string { return this.copy().checks[scope as keyof Copy['checks']] ?? scope; }
  protected date(value: string): string { return new Intl.DateTimeFormat(this.locale.language(), { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)); }
  protected checkEntries(data: StoreIntegration): [string, string][] { return Object.entries(data.checks); }
  protected changed(): void { this.dirty.set(true); this.notice.set(''); }
  protected replace(field: string): void { this.replacing.update(items => [...items, field]); }
  protected editing(field: string, saved: boolean): boolean { return !saved || this.replacing().includes(field); }

  /** Store methods from the live store, plus any saved mapping no longer offered by the store. */
  protected paymentRows() { return this.rows('payment_methods', this.options()?.paymentMethods ?? []); }
  protected deliveryRows() { return this.rows('delivery_methods', this.options()?.deliveryMethods ?? []); }
  private rows(map: 'payment_methods' | 'delivery_methods', live: { id: string; title: string; enabled: boolean; zone?: string }[]) {
    const saved = Object.keys(this.form?.settings[map] ?? {}).filter(id => !live.some(item => item.id === id));
    return [...live, ...saved.map(id => ({ id, title: id, enabled: false, zone: '' }))];
  }
  protected mapping(map: 'payment_methods' | 'delivery_methods', id: string): string { return this.form?.settings[map][id] ?? ''; }
  protected setMapping(map: 'payment_methods' | 'delivery_methods', id: string, value: string): void {
    if (!this.form) return;
    const next = { ...this.form.settings[map] } as Record<string, string>;
    if (value) next[id] = value; else delete next[id];
    (this.form.settings[map] as Record<string, string>) = next;
    this.changed();
  }

  protected addAccount(): void {
    this.form?.bank_accounts.push(Object.fromEntries(BANK_FIELDS.map(field => [field, ''])) as BankAccount);
    this.changed();
  }
  protected removeAccount(index: number): void { this.form?.bank_accounts.splice(index, 1); this.changed(); }
  protected accountLabel(index: number): string { return this.copy().account.replace('{number}', String(index + 1)); }

  protected cancel(): void { this.notice.set(''); void this.load(); }

  protected async load(): Promise<void> {
    this.loading.set(true);
    this.error.set('');
    try { this.apply(await firstValueFrom(this.api.settings())); await this.loadOptions(); }
    catch (e) { this.fail(e); }
    finally { this.loading.set(false); }
  }

  protected async loadOptions(): Promise<void> {
    this.optionsError.set(false);
    try { this.options.set(await firstValueFrom(this.api.options())); }
    catch { this.optionsError.set(true); }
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
      this.apply(await firstValueFrom(this.api.save({ ...form, consumer_key: '', consumer_secret: '', webhook_secret: '', bridge_key: '', remove_credentials: true })));
      this.notice.set(this.copy().saved);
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
      await this.loadOptions();
    });
  }

  private apply(data: StoreIntegration): void {
    this.data.set(data);
    this.form = {
      store_url: data.storeUrl, consumer_key: '', consumer_secret: '', webhook_secret: '', bridge_key: '',
      settings: structuredClone(data.settings), bank_accounts: structuredClone(data.bankAccounts), revision: data.revision,
    };
    this.replacing.set([]);
    this.dirty.set(false);
  }

  private clearSecrets(): void { if (this.form) { this.form.consumer_key = ''; this.form.consumer_secret = ''; this.form.webhook_secret = ''; this.form.bridge_key = ''; } }

  private async run(action: () => Promise<void>): Promise<void> {
    this.busy.set(true);
    this.error.set('');
    this.notice.set('');
    try { await action(); }
    catch (e) { this.clearSecrets(); this.fail(e); }
    finally { this.busy.set(false); }
  }

  private fail(error: unknown): void {
    const status = error instanceof HttpErrorResponse ? error.status : 0;
    this.error.set(status === 409 ? this.copy().conflict : status === 422 ? this.copy().validationError : this.copy().requestError);
  }
}
