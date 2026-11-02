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
  CARGO_TYPES, PAYERS, PAYMENT_METHODS, ShippingApi,
  type NovaPoshtaInput, type NovaPoshtaIntegration, type NpCity, type NpCounterparty, type NpWarehouse,
} from '../../core/shipping';
import { TRANSLATIONS, type Messages } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { ToneBadge } from '../../shared/tone-badge';
import { UI, type Tone } from '../../shared/ui';

type Copy = Messages['shipping']['novaPoshta'];
const STATUS_TONES: Record<string, Tone> = { connected: 'green', partial: 'amber', rejected: 'red', unavailable: 'red', not_tested: 'zinc' };

// Root Nova Poshta settings: API key, sender, sender branch and parcel defaults. The CRM only reads Nova Poshta directories.
@Component({
  selector: 'crm-nova-poshta-settings',
  imports: [FormsModule, RouterLink, Icon, ToneBadge],
  templateUrl: './nova-poshta.html',
  host: { class: 'block w-full' },
})
export class NovaPoshtaSettings implements OnDestroy {
  protected readonly labels = inject(StatusLabels);
  private readonly api = inject(ShippingApi);
  private readonly locale = inject(LocaleService);
  private readonly connections = inject(ConnectionsHealth);
  /** Rendered inside the Integrations hub panel: no page header, plus a Cancel button. */
  readonly embedded = input(false);
  protected readonly ui = UI;
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].shipping.novaPoshta);
  protected readonly atelier = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly payers = PAYERS;
  protected readonly cargoTypes = CARGO_TYPES;
  protected readonly paymentMethods = PAYMENT_METHODS;
  protected readonly data = signal<NovaPoshtaIntegration | null>(null);
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);
  protected readonly dirty = signal(false);
  protected readonly error = signal('');
  protected readonly notice = signal('');
  protected readonly replacingKey = signal(false);
  protected readonly senders = signal<NpCounterparty[] | null>(null);
  protected readonly cities = signal<NpCity[] | null>(null);
  protected readonly warehouses = signal<NpWarehouse[] | null>(null);
  protected readonly lookupError = signal('');
  protected form: NovaPoshtaInput | null = null;
  protected citySearch = '';
  protected warehouseSearch = '';

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { if (!this.embedded()) document.title = `${this.copy().title} | ${branding.name()} CRM`; });
    void this.load();
  }

  ngOnDestroy(): void { if (this.form) this.form.api_key = ''; }

  protected tone(status: string): Tone { return STATUS_TONES[status] ?? 'zinc'; }
  protected status(status: string): string { return this.labels.label('integration', status); }
  protected check(state: string): string { return this.labels.label('check', state); }
  protected checkLabel(scope: string): string { return this.copy().checks[scope as keyof Copy['checks']] ?? scope; }
  protected checkTone(state: string): Tone { return state === 'available' ? 'green' : state === 'not_set' ? 'zinc' : 'red'; }
  protected checkEntries(data: NovaPoshtaIntegration): [string, string][] { return Object.entries(data.checks); }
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

  protected async removeKey(): Promise<void> {
    const form = this.form;
    if (!form) return;
    await this.run(async () => {
      this.apply(await firstValueFrom(this.api.save({ ...form, api_key: '', remove_key: true })));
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
    });
  }

  protected async loadSenders(): Promise<void> {
    await this.lookup(async () => this.senders.set((await firstValueFrom(this.api.senders())).senders));
  }

  /** Picking a sender fills its ref and name; its contacts become the contact choices. */
  protected pickSender(ref: string): void {
    const sender = this.form?.settings.sender;
    const match = this.senders()?.find(item => item.ref === ref);
    if (!sender || !match) return;
    sender.counterparty_ref = match.ref;
    sender.counterparty_name = match.name;
    sender.contact_ref = sender.contact_name = sender.phone = '';
    this.changed();
  }

  protected contacts(): NpCounterparty['contacts'] {
    return this.senders()?.find(item => item.ref === this.form?.settings.sender.counterparty_ref)?.contacts ?? [];
  }

  protected pickContact(ref: string): void {
    const sender = this.form?.settings.sender;
    const match = this.contacts().find(item => item.ref === ref);
    if (!sender || !match) return;
    sender.contact_ref = match.ref;
    sender.contact_name = match.name;
    sender.phone = match.phone;
    this.changed();
  }

  protected async searchCities(): Promise<void> {
    const search = this.citySearch.trim();
    if (search.length < 2) return;
    await this.lookup(async () => this.cities.set((await firstValueFrom(this.api.cities(search))).cities));
  }

  protected pickCity(city: NpCity): void {
    const sender = this.form?.settings.sender;
    if (!sender) return;
    sender.city_ref = city.ref;
    sender.city_name = [city.name, city.area].filter(Boolean).join(', ');
    sender.warehouse_ref = sender.warehouse_name = sender.warehouse_number = '';
    this.cities.set(null);
    this.warehouses.set(null);
    this.changed();
  }

  protected async searchWarehouses(): Promise<void> {
    const cityRef = this.form?.settings.sender.city_ref;
    if (!cityRef) return;
    await this.lookup(async () => this.warehouses.set((await firstValueFrom(this.api.warehouses(cityRef, this.warehouseSearch.trim()))).warehouses));
  }

  protected pickWarehouse(warehouse: NpWarehouse): void {
    const sender = this.form?.settings.sender;
    if (!sender) return;
    sender.warehouse_ref = warehouse.ref;
    sender.warehouse_name = warehouse.name;
    sender.warehouse_number = warehouse.number;
    this.warehouses.set(null);
    this.changed();
  }

  private apply(data: NovaPoshtaIntegration): void {
    this.data.set(data);
    this.form = { api_key: '', settings: structuredClone(data.settings), revision: data.revision };
    this.replacingKey.set(false);
    this.dirty.set(false);
  }

  private async lookup(action: () => Promise<void>): Promise<void> {
    this.lookupError.set('');
    this.busy.set(true);
    try { await action(); }
    catch (e) { this.lookupError.set(e instanceof HttpErrorResponse && e.status === 422 ? this.copy().lookupNeedsKey : this.copy().lookupUnavailable); }
    finally { this.busy.set(false); }
  }

  private async run(action: () => Promise<void>): Promise<void> {
    this.busy.set(true);
    this.error.set('');
    this.notice.set('');
    try { await action(); }
    catch (e) { if (this.form) this.form.api_key = ''; this.fail(e); }
    finally { this.busy.set(false); }
  }

  private fail(error: unknown): void {
    const status = error instanceof HttpErrorResponse ? error.status : 0;
    this.error.set(status === 409 ? this.copy().conflict : status === 422 ? this.copy().validationError : this.copy().requestError);
  }
}
