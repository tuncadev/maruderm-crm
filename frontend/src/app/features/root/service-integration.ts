import { DOCUMENT } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, inject, input, OnDestroy, OnInit, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { Branding } from '../../core/branding';
import { ConnectionsHealth } from '../../core/connections';
import { LocaleService } from '../../core/locale';
import { ServiceIntegrationsApi, type ServiceField, type ServiceIntegration, type ServiceProvider } from '../../core/service-integrations';
import { TRANSLATIONS, type Messages } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { INTEGRATION_BRANDS } from '../../shared/integration-brands';
import { ToneBadge } from '../../shared/tone-badge';
import { UI, type Tone } from '../../shared/ui';

type Copy = Messages['services'];
const STATUS_TONES: Record<string, Tone> = { connected: 'green', partial: 'amber', rejected: 'red', unavailable: 'red', not_tested: 'zinc' };
const DOC_FILES: Partial<Record<ServiceProvider, string>> = { meest: 'meest.md', ukrposhta: 'ukrposhta.md', checkbox: 'checkbox.md', vchasno: 'vchasno.md' };

// Owner request 2026-11-01: Root settings for Meest, Ukrposhta (delivery) and Checkbox, Vchasno (fiscal), laid out like
// EVA/Kasta. The backend declares each provider's fields; secrets are encrypted and never sent back. Tests are read-only.
@Component({
  selector: 'crm-service-integration-settings',
  imports: [FormsModule, RouterLink, Icon, ToneBadge],
  host: { class: 'block w-full' },
  template: `
    @if (!embedded()) {
    <nav [class]="ui.crumb" [attr.aria-label]="atelier().breadcrumb"><a routerLink="/root/integrations" [class]="ui.link">{{ atelier().nav.integrations }}</a> / {{ own().title }}</nav>
    <div class="flex flex-wrap items-center gap-4">
      <span [class]="'inline-flex h-12 shrink-0 items-center justify-center rounded-xl border border-zinc-200 bg-white p-1.5 dark:border-zinc-700 ' + (brand().headerLogoWidth ?? 'w-20') + ' ' + (brand().logoBorder ?? '')"><img [src]="brand().logo" alt="" class="max-h-full max-w-full object-contain" /></span>
      <h1 [class]="ui.h1">{{ own().title }}</h1>
    </div>
    <p [class]="ui.muted + ' mt-2'">{{ own().intro }}</p>
    }
    @if (error()) { <p role="alert" [class]="ui.error">{{ error() }}</p> }
    <p role="status" aria-live="polite" [class]="notice() ? ui.notice : 'sr-only'">{{ notice() }}</p>

    @if (loading()) {
      <p [class]="ui.muted + ' mt-6'">{{ atelier().loading }}</p>
    } @else if (data(); as item) {
      <form class="mt-6 space-y-6" (ngSubmit)="save()" autocomplete="off">
        <section [class]="ui.card + ' overflow-hidden'" [attr.aria-labelledby]="id('connection')">
          <div class="flex flex-wrap items-center gap-3 p-5" [class]="brand().band">
            <h2 [id]="id('connection')" class="flex-1 text-lg font-semibold">{{ copy().connection }}</h2>
            <crm-tone-badge [label]="status(item)" [tone]="tone(item)" />
          </div>
          <div class="grid gap-5 p-5 sm:grid-cols-2">
            @for (field of item.fields; track field.key) {
              @if (field.type === 'toggle') {
                <div class="sm:col-span-2"><label class="flex min-h-6 cursor-pointer items-start gap-3 text-sm">
                  <input type="checkbox" [id]="id(field.key)" [name]="field.key" [class]="ui.checkbox + ' mt-0.5 shrink-0'" [(ngModel)]="form[field.key]" (ngModelChange)="changed()" [attr.aria-describedby]="id(field.key + '-hint')" />
                  <span><span class="font-medium">{{ label(field) }}</span><span [id]="id(field.key + '-hint')" [class]="ui.faint + ' block mt-1'">{{ hint(field) }}</span></span>
                </label></div>
              } @else {
                <div>
                  <label [for]="id(field.key)" [class]="ui.label">{{ label(field) }} <span class="font-normal text-zinc-600 dark:text-zinc-400">({{ field.required ? copy().required : copy().optional }})</span></label>
                  @if (field.type === 'secret' && field.saved && !replacing()[field.key]) {
                    <p class="flex min-h-10 flex-wrap items-center gap-2 text-sm"><crm-icon name="lock" class="size-4" /><span>{{ copy().savedSecret }}</span><button type="button" [class]="ui.small" (click)="replace(field.key)">{{ copy().replace }}</button></p>
                  } @else {
                    <input [id]="id(field.key)" [name]="field.key" [type]="field.type === 'secret' ? 'password' : 'text'" [attr.autocomplete]="field.type === 'secret' ? 'new-password' : 'off'" spellcheck="false"
                      [attr.maxlength]="field.type === 'secret' ? 4096 : 200" [attr.aria-required]="field.required" [class]="ui.field" [(ngModel)]="form[field.key]" (ngModelChange)="changed()" [attr.aria-describedby]="id(field.key + '-hint')" />
                  }
                  <p [id]="id(field.key + '-hint')" [class]="ui.faint + ' mt-1'">{{ hint(field) }}</p>
                </div>
              }
            }
            <div class="sm:col-span-2"><p [class]="ui.label">{{ copy().apiUrl }}</p><p class="font-mono text-sm break-all">{{ item.apiUrl }}</p>
              <p class="mt-1 flex flex-wrap gap-x-4 text-sm"><a [href]="item.documentationUrl" target="_blank" rel="noopener noreferrer" [class]="ui.link">{{ copy().documentation }}</a>@if (docFile(); as file) { <span [class]="ui.faint">{{ copy().docsInRepo.replace('{file}', file) }}</span> }</p></div>
            <p [class]="ui.info + ' sm:col-span-2'"><crm-icon name="lock" class="size-4 shrink-0" />{{ copy().security }}</p>
          </div>
          <div class="flex flex-wrap items-center gap-3 border-t border-zinc-200 p-5 dark:border-zinc-800">
            <button type="button" [class]="ui.secondary" [disabled]="busy() || dirty() || !item.configured" (click)="test()"><crm-icon name="refresh" class="size-4" />{{ copy().test }}</button>
            @if (hasSaved(item)) { <button type="button" [class]="ui.danger" [disabled]="busy()" (click)="removeCredentials()">{{ copy().removeCredentials }}</button> }
            @if (item.checkedAt) { <span [class]="ui.faint">{{ copy().lastChecked.replace('{date}', date(item.checkedAt)) }}</span> }
            @if (dirty()) { <span [class]="ui.faint">{{ copy().saveFirst }}</span> } @else if (!item.configured) { <span [class]="ui.faint">{{ copy().testHint }}</span> }
          </div>
          @if (checkKeys(item).length) {
            <ul class="flex flex-wrap gap-x-8 gap-y-2 border-t border-zinc-200 p-5 text-sm dark:border-zinc-800" [attr.aria-label]="copy().test">
              @for (check of checkKeys(item); track check) {
                <li class="flex items-center gap-2"><span>{{ checkLabel(check) }}</span><crm-tone-badge [label]="checkState(item.checks[check])" [tone]="checkTone(item.checks[check])" /></li>
              }
            </ul>
          }
        </section>
        <section [class]="ui.card + ' p-5'" [attr.aria-labelledby]="id('scope')">
          <h2 [id]="id('scope')" [class]="ui.h2">{{ copy().scopeTitle }}</h2>
          <ul class="mt-3 space-y-2 text-sm">
            @for (point of scope(item); track $index) {
              <li class="flex items-start gap-2"><crm-icon name="check" class="mt-0.5 size-4 shrink-0 text-green-700 dark:text-green-400" />{{ point }}</li>
            }
          </ul>
        </section>
        <div class="flex justify-end gap-3">@if (embedded()) { <button type="button" [class]="ui.secondary" [disabled]="busy()" (click)="cancel()">{{ atelier().integrations.cancel }}</button> }<button type="submit" [class]="ui.primary" [disabled]="busy() || !dirty()"><crm-icon name="check" class="size-4" />{{ copy().save }}</button></div>
      </form>
    }
  `,
})
export class ServiceIntegrationSettings implements OnInit, OnDestroy {
  readonly provider = input.required<ServiceProvider>();
  private readonly api = inject(ServiceIntegrationsApi);
  private readonly locale = inject(LocaleService);
  private readonly connections = inject(ConnectionsHealth);
  /** Rendered inside the Integrations hub panel: no page header, plus a Cancel button. */
  readonly embedded = input(false);
  protected readonly ui = UI;
  protected readonly brand = computed(() => INTEGRATION_BRANDS[this.provider()]);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].services);
  protected readonly own = computed(() => this.copy().providers[this.provider()]);
  protected readonly atelier = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly docFile = computed(() => DOC_FILES[this.provider()]);
  protected readonly data = signal<ServiceIntegration | null>(null);
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);
  protected readonly dirty = signal(false);
  protected readonly replacing = signal<Record<string, boolean>>({});
  protected readonly error = signal('');
  protected readonly notice = signal('');
  protected form: Record<string, string | boolean> = {};

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { if (!this.embedded()) document.title = `${this.own().title} | ${branding.name()} CRM`; });
  }

  ngOnInit(): void { void this.load(); }

  ngOnDestroy(): void { this.form = {}; }

  protected id(part: string): string { return `${this.provider()}-${part}`; }
  protected changed(): void { this.dirty.set(true); this.notice.set(''); }
  protected replace(key: string): void { this.replacing.update(value => ({ ...value, [key]: true })); }
  protected label(field: ServiceField): string { return this.fieldCopy(field)?.label ?? field.key; }
  protected hint(field: ServiceField): string { return this.fieldCopy(field)?.hint ?? ''; }
  protected hasSaved(item: ServiceIntegration): boolean { return item.fields.some(field => field.saved === true || (field.type === 'text' && field.value !== '')); }
  protected status(item: ServiceIntegration): string {
    return item.configured ? this.copy().statuses[item.status as keyof Copy['statuses']] ?? item.status : this.copy().statuses.not_connected;
  }
  protected tone(item: ServiceIntegration): Tone { return item.configured ? STATUS_TONES[item.status] ?? 'zinc' : 'zinc'; }
  protected checkKeys(item: ServiceIntegration): string[] { return Object.keys(item.checks ?? {}); }
  protected checkLabel(check: string): string { return this.copy().checks[check as keyof Copy['checks']] ?? check; }
  protected checkState(state: string | undefined): string { return state ? this.copy().checkStates[state as keyof Copy['checkStates']] ?? state : this.copy().statuses.not_tested; }
  protected checkTone(state: string | undefined): Tone { return !state ? 'zinc' : state === 'available' ? 'green' : 'red'; }
  protected scope(item: ServiceIntegration): string[] { return Object.values(this.copy().scope[item.category]); }
  protected date(value: string): string { return new Intl.DateTimeFormat(this.locale.language(), { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)); }

  private fieldCopy(field: ServiceField): { label: string; hint: string } | undefined {
    return (this.own().fields as Record<string, { label: string; hint: string }>)[field.key];
  }

  protected cancel(): void { this.notice.set(''); void this.load(); }

  protected async load(): Promise<void> {
    this.loading.set(true);
    this.error.set('');
    try { this.apply(await firstValueFrom(this.api.settings(this.provider()))); }
    catch (e) { this.fail(e); }
    finally { this.loading.set(false); }
  }

  protected async save(): Promise<void> {
    const item = this.data();
    if (!item) return;
    const credentials: Record<string, string | boolean> = {};
    for (const field of item.fields) credentials[field.key] = field.type === 'toggle' ? !!this.form[field.key] : String(this.form[field.key] ?? '');
    await this.run(async () => { this.apply(await firstValueFrom(this.api.save(this.provider(), { credentials, revision: item.revision }))); this.notice.set(this.copy().saved); });
  }

  protected async removeCredentials(): Promise<void> {
    const item = this.data();
    if (!item) return;
    await this.run(async () => {
      this.apply(await firstValueFrom(this.api.save(this.provider(), { remove_credentials: true, revision: item.revision })));
      this.notice.set(this.copy().credentialsRemoved);
    });
  }

  protected async test(): Promise<void> {
    await this.run(async () => {
      const result = await firstValueFrom(this.api.test(this.provider()));
      this.data.set(result);
      this.notice.set(`${this.copy().testComplete} ${this.status(result)}`);
    });
  }

  private apply(data: ServiceIntegration): void {
    this.data.set(data);
    this.form = Object.fromEntries(data.fields.map(field => [field.key, field.type === 'secret' ? '' : field.value]));
    this.replacing.set({});
    this.dirty.set(false);
  }

  private async run(action: () => Promise<void>): Promise<void> {
    this.busy.set(true);
    this.error.set('');
    this.notice.set('');
    try { await action(); void this.connections.load(); }
    catch (e) { this.clearSecrets(); this.fail(e); }
    finally { this.busy.set(false); }
  }

  private clearSecrets(): void {
    for (const field of this.data()?.fields ?? []) if (field.type === 'secret') this.form[field.key] = '';
  }

  private fail(error: unknown): void {
    const status = error instanceof HttpErrorResponse ? error.status : 0;
    const copy = this.copy();
    this.error.set(status === 409 ? copy.conflict : status === 422 ? copy.validationError : copy.requestError);
  }
}

@Component({ selector: 'crm-meest-settings', imports: [ServiceIntegrationSettings], host: { class: 'block w-full' }, template: `<crm-service-integration-settings provider="meest" />` })
export class MeestSettings {}

@Component({ selector: 'crm-ukrposhta-settings', imports: [ServiceIntegrationSettings], host: { class: 'block w-full' }, template: `<crm-service-integration-settings provider="ukrposhta" />` })
export class UkrposhtaSettings {}

@Component({ selector: 'crm-checkbox-settings', imports: [ServiceIntegrationSettings], host: { class: 'block w-full' }, template: `<crm-service-integration-settings provider="checkbox" />` })
export class CheckboxSettings {}

@Component({ selector: 'crm-vchasno-settings', imports: [ServiceIntegrationSettings], host: { class: 'block w-full' }, template: `<crm-service-integration-settings provider="vchasno" />` })
export class VchasnoSettings {}

@Component({ selector: 'crm-turbosms-settings', imports: [ServiceIntegrationSettings], host: { class: 'block w-full' }, template: `<crm-service-integration-settings provider="turbosms" />` })
export class TurboSmsSettings {}
