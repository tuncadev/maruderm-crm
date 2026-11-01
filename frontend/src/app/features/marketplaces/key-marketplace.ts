import { DOCUMENT } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, inject, input, OnDestroy, OnInit, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { Branding } from '../../core/branding';
import { ConnectionsHealth } from '../../core/connections';
import { KeyMarketplacesApi, type KeyMarketplace, type KeyMarketplaceInput, type KeyMarketplaceIntegration } from '../../core/key-marketplaces';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS, type Messages } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { INTEGRATION_BRANDS } from '../../shared/integration-brands';
import { ToneBadge } from '../../shared/tone-badge';
import { UI, type Tone } from '../../shared/ui';

type Shared = Messages['marketplace']['keyed'];
const STATUS_TONES: Record<string, Tone> = { connected: 'green', partial: 'amber', rejected: 'red', unavailable: 'red', not_tested: 'zinc' };

// Owner request 2026-10-31: branded Root settings for EVA (seller-cabinet login) and Kasta (Kasta Hub API key),
// laid out like Rozetka. Credentials are encrypted on the server; the CRM only reads from these marketplaces.
@Component({
  selector: 'crm-key-marketplace-settings',
  imports: [FormsModule, RouterLink, Icon, ToneBadge],
  host: { class: 'block w-full' },
  template: `
    @if (!embedded()) {
    <nav [class]="ui.crumb" [attr.aria-label]="atelier().breadcrumb"><a routerLink="/root/integrations" [class]="ui.link">{{ atelier().nav.integrations }}</a> / {{ copy().title }}</nav>
    <div class="flex flex-wrap items-center gap-4">
      <span class="inline-flex h-12 w-20 shrink-0 items-center justify-center rounded-xl border border-zinc-200 bg-white p-1.5 dark:border-zinc-700"><img [src]="brand().logo" alt="" class="max-h-full max-w-full object-contain" /></span>
      <h1 [class]="ui.h1">{{ copy().title }}</h1>
    </div>
    <p [class]="ui.muted + ' mt-2'">{{ copy().intro }}</p>
    }
    @if (error()) { <p role="alert" [class]="ui.error">{{ error() }}</p> }
    <p role="status" aria-live="polite" [class]="notice() ? ui.notice : 'sr-only'">{{ notice() }}</p>

    @if (loading()) {
      <p [class]="ui.muted + ' mt-6'">{{ atelier().loading }}</p>
    } @else if (data(); as item) {
      <form class="mt-6 space-y-6" (ngSubmit)="save()" autocomplete="off">
        <section [class]="ui.card + ' overflow-hidden'" [attr.aria-labelledby]="id('connection')">
          <div class="flex flex-wrap items-center gap-3 p-5" [class]="brand().band">
            <h2 [id]="id('connection')" class="flex-1 text-lg font-semibold">{{ shared().connection }}</h2>
            <crm-tone-badge [label]="status(item)" [tone]="tone(item)" />
          </div>
          <div class="grid gap-5 p-5 sm:grid-cols-2">
            @if (item.usesUsername) {
              <div><label [for]="id('username')" [class]="ui.label">{{ shared().username }}</label>
                <input [id]="id('username')" name="username" autocomplete="off" spellcheck="false" maxlength="120" [class]="ui.field" [(ngModel)]="form.username" (ngModelChange)="changed()" [attr.aria-describedby]="id('username-hint')" />
                <p [id]="id('username-hint')" [class]="ui.faint + ' mt-1'">{{ usernameHint() }}</p></div>
            }
            <div><label [for]="id('secret')" [class]="ui.label">{{ item.usesUsername ? shared().password : shared().apiKey }}</label>
              @if (!item.hasSecret || replacing()) {
                <input [id]="id('secret')" name="secret" type="password" autocomplete="new-password" spellcheck="false" maxlength="4096" [class]="ui.field" [(ngModel)]="form.secret" (ngModelChange)="changed()" [attr.aria-describedby]="id('secret-hint')" />
              } @else {
                <p class="flex min-h-10 flex-wrap items-center gap-2 text-sm"><span>{{ item.usesUsername ? shared().savedPassword : shared().savedKey }}</span><button type="button" [class]="ui.small" (click)="replacing.set(true)">{{ shared().replace }}</button></p>
              }
              <p [id]="id('secret-hint')" [class]="ui.faint + ' mt-1'">{{ copy().secretHint }}</p></div>
            <div [class.sm:col-span-2]="!item.usesUsername"><p [class]="ui.label">{{ shared().apiUrl }}</p><p class="min-h-10 font-mono text-sm break-all">{{ item.apiUrl }}</p>
              <a [href]="item.documentationUrl" target="_blank" rel="noopener noreferrer" [class]="ui.link + ' text-sm'">{{ shared().documentation }}</a></div>
            <p [class]="ui.info + ' sm:col-span-2'"><crm-icon name="lock" class="size-4 shrink-0" />{{ shared().security }}</p>
          </div>
          <div class="flex flex-wrap items-center gap-3 border-t border-zinc-200 p-5 dark:border-zinc-800">
            <button type="button" [class]="ui.secondary" [disabled]="busy() || dirty() || !configured(item)" (click)="test()"><crm-icon name="refresh" class="size-4" />{{ shared().test }}</button>
            @if (item.username || item.hasSecret) { <button type="button" [class]="ui.danger" [disabled]="busy()" (click)="removeCredentials()">{{ shared().removeCredentials }}</button> }
            @if (item.checkedAt) { <span [class]="ui.faint">{{ shared().lastChecked.replace('{date}', date(item.checkedAt)) }}</span> }
            @if (dirty()) { <span [class]="ui.faint">{{ shared().saveFirst }}</span> } @else if (!configured(item)) { <span [class]="ui.faint">{{ shared().testHint }}</span> }
          </div>
          <ul class="flex flex-wrap gap-x-8 gap-y-2 border-t border-zinc-200 p-5 text-sm dark:border-zinc-800" [attr.aria-label]="shared().test">
            @for (check of checks(); track check) {
              <li class="flex items-center gap-2"><span>{{ checkLabel(check) }}</span><crm-tone-badge [label]="checkState(item.checks[check])" [tone]="checkTone(item.checks[check])" /></li>
            }
          </ul>
        </section>
        <section [class]="ui.card + ' p-5'" [attr.aria-labelledby]="id('scope')">
          <h2 [id]="id('scope')" [class]="ui.h2">{{ shared().scopeTitle }}</h2>
          <ul class="mt-3 space-y-2 text-sm">
            <li class="flex items-start gap-2"><crm-icon name="check" class="mt-0.5 size-4 shrink-0 text-green-700 dark:text-green-400" />{{ shared().scope.orders }}</li>
            <li class="flex items-start gap-2"><crm-icon name="check" class="mt-0.5 size-4 shrink-0 text-green-700 dark:text-green-400" />{{ shared().scope.products }}</li>
            <li class="flex items-start gap-2"><crm-icon name="check" class="mt-0.5 size-4 shrink-0 text-green-700 dark:text-green-400" />{{ shared().scope.readOnly }}</li>
          </ul>
        </section>
        <div class="flex justify-end gap-3">@if (embedded()) { <button type="button" [class]="ui.secondary" [disabled]="busy()" (click)="cancel()">{{ atelier().integrations.cancel }}</button> }<button type="submit" [class]="ui.primary" [disabled]="busy() || !dirty()"><crm-icon name="check" class="size-4" />{{ shared().save }}</button></div>
      </form>
    }
  `,
})
export class KeyMarketplaceSettings implements OnInit, OnDestroy {
  readonly provider = input.required<KeyMarketplace>();
  private readonly api = inject(KeyMarketplacesApi);
  private readonly locale = inject(LocaleService);
  private readonly connections = inject(ConnectionsHealth);
  /** Rendered inside the Integrations hub panel: no page header, plus a Cancel button. */
  readonly embedded = input(false);
  protected readonly ui = UI;
  protected readonly brand = computed(() => INTEGRATION_BRANDS[this.provider()]);
  protected readonly shared = computed(() => TRANSLATIONS[this.locale.language()].marketplace.keyed);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].marketplace[this.provider()]);
  protected readonly usernameHint = computed(() => TRANSLATIONS[this.locale.language()].marketplace.eva.usernameHint);
  protected readonly atelier = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  /** EVA's test signs in and reads orders; Kasta's reads the product list (its documented read endpoint). */
  protected readonly checks = computed(() => this.provider() === 'eva' ? ['login', 'orders'] : ['login', 'products']);
  protected readonly data = signal<KeyMarketplaceIntegration | null>(null);
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);
  protected readonly dirty = signal(false);
  protected readonly replacing = signal(false);
  protected readonly error = signal('');
  protected readonly notice = signal('');
  protected form = { username: '', secret: '' };

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { if (!this.embedded()) document.title = `${this.copy().title} | ${branding.name()} CRM`; });
  }

  ngOnInit(): void { void this.load(); }

  ngOnDestroy(): void { this.form.secret = ''; }

  protected id(part: string): string { return `${this.provider()}-${part}`; }
  protected changed(): void { this.dirty.set(true); this.notice.set(''); }
  protected configured(item: KeyMarketplaceIntegration): boolean { return item.hasSecret && (!item.usesUsername || !!item.username); }
  protected status(item: KeyMarketplaceIntegration): string {
    return this.configured(item) ? this.shared().statuses[item.status as keyof Shared['statuses']] ?? item.status : this.shared().statuses.not_connected;
  }
  protected tone(item: KeyMarketplaceIntegration): Tone { return this.configured(item) ? STATUS_TONES[item.status] ?? 'zinc' : 'zinc'; }
  protected checkLabel(check: string): string { return this.shared().checks[check as keyof Shared['checks']] ?? check; }
  protected checkState(state: string | undefined): string { return state ? this.shared().checkStates[state as keyof Shared['checkStates']] ?? state : this.shared().statuses.not_tested; }
  protected checkTone(state: string | undefined): Tone { return !state ? 'zinc' : state === 'available' ? 'green' : 'red'; }
  protected date(value: string): string { return new Intl.DateTimeFormat(this.locale.language(), { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)); }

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
    const body: KeyMarketplaceInput = { secret: this.form.secret, revision: item.revision };
    if (item.usesUsername) body.username = this.form.username;
    await this.run(async () => { this.apply(await firstValueFrom(this.api.save(this.provider(), body))); this.notice.set(this.shared().saved); });
  }

  protected async removeCredentials(): Promise<void> {
    const item = this.data();
    if (!item) return;
    await this.run(async () => {
      this.apply(await firstValueFrom(this.api.save(this.provider(), { secret: '', remove_credentials: true, revision: item.revision })));
      this.notice.set(this.shared().credentialsRemoved);
    });
  }

  protected async test(): Promise<void> {
    await this.run(async () => {
      const result = await firstValueFrom(this.api.test(this.provider()));
      this.data.set(result);
      this.notice.set(`${this.shared().testComplete} ${this.status(result)}`);
    });
  }

  private apply(data: KeyMarketplaceIntegration): void {
    this.data.set(data);
    this.form = { username: data.username, secret: '' };
    this.replacing.set(false);
    this.dirty.set(false);
  }

  private async run(action: () => Promise<void>): Promise<void> {
    this.busy.set(true);
    this.error.set('');
    this.notice.set('');
    try { await action(); void this.connections.load(); }
    catch (e) { this.form.secret = ''; this.fail(e); }
    finally { this.busy.set(false); }
  }

  private fail(error: unknown): void {
    const status = error instanceof HttpErrorResponse ? error.status : 0;
    const shared = this.shared();
    this.error.set(status === 409 ? shared.conflict : status === 422 ? shared.validationError : shared.requestError);
  }
}

@Component({ selector: 'crm-eva-settings', imports: [KeyMarketplaceSettings], host: { class: 'block w-full' }, template: `<crm-key-marketplace-settings provider="eva" />` })
export class EvaSettings {}

@Component({ selector: 'crm-kasta-settings', imports: [KeyMarketplaceSettings], host: { class: 'block w-full' }, template: `<crm-key-marketplace-settings provider="kasta" />` })
export class KastaSettings {}
