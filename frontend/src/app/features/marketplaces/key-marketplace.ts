import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { INTEGRATION_BRANDS } from '../../shared/integration-brands';
import { ToneBadge } from '../../shared/tone-badge';
import { UI } from '../../shared/ui';

export type KeyMarketplace = 'eva' | 'kasta';
const CHECKS = ['login', 'orders', 'products'] as const;

// Owner request 2026-10-31: branded Root settings for EVA and Kasta, laid out like Rozetka.
// Step 1 is the page design only; saving and the connection test are wired after the owner approves it.
@Component({
  selector: 'crm-key-marketplace-settings',
  imports: [FormsModule, RouterLink, Icon, ToneBadge],
  host: { class: 'block w-full' },
  template: `
    <nav [class]="ui.crumb" [attr.aria-label]="atelier().breadcrumb"><a routerLink="/root/integrations" [class]="ui.link">{{ atelier().nav.integrations }}</a> / {{ copy().title }}</nav>
    <div class="flex flex-wrap items-center gap-4">
      <span class="inline-flex h-12 w-20 shrink-0 items-center justify-center rounded-xl border border-zinc-200 bg-white p-1.5 dark:border-zinc-700"><img [src]="brand().logo" alt="" class="max-h-full max-w-full object-contain" /></span>
      <h1 [class]="ui.h1">{{ copy().title }}</h1>
      <span [class]="ui.sampleBadge">{{ shared().preview }}</span>
    </div>
    <p [class]="ui.muted + ' mt-2'">{{ copy().intro }}</p>
    <p role="status" aria-live="polite" [class]="notice() ? ui.notice : 'sr-only'">{{ notice() }}</p>

    <form class="mt-6 space-y-6" (ngSubmit)="save()" autocomplete="off">
      <section [class]="ui.card + ' overflow-hidden'" [attr.aria-labelledby]="id('connection')">
        <div class="flex flex-wrap items-center gap-3 p-5" [class]="brand().band">
          <h2 [id]="id('connection')" class="flex-1 text-lg font-semibold">{{ shared().connection }}</h2>
          <crm-tone-badge [label]="shared().statuses.not_connected" tone="zinc" />
        </div>
        <div class="grid gap-5 p-5 sm:grid-cols-2">
          <div><label [for]="id('key')" [class]="ui.label">{{ shared().apiKey }}</label>
            <input [id]="id('key')" name="api_key" type="password" autocomplete="new-password" spellcheck="false" maxlength="4096" [class]="ui.field" [(ngModel)]="form.apiKey" (ngModelChange)="changed()" [attr.aria-describedby]="id('key-hint')" />
            <p [id]="id('key-hint')" [class]="ui.faint + ' mt-1'">{{ copy().apiKeyHint }}</p></div>
          <div><label [for]="id('seller')" [class]="ui.label">{{ copy().sellerId }} <span class="font-normal text-zinc-600 dark:text-zinc-400">({{ shared().optional }})</span></label>
            <input [id]="id('seller')" name="seller_id" spellcheck="false" maxlength="128" [class]="ui.field" [(ngModel)]="form.sellerId" (ngModelChange)="changed()" [attr.aria-describedby]="id('seller-hint')" />
            <p [id]="id('seller-hint')" [class]="ui.faint + ' mt-1'">{{ copy().sellerIdHint }}</p></div>
          <div><label [for]="id('label')" [class]="ui.label">{{ shared().accountLabel }}</label>
            <input [id]="id('label')" name="label" maxlength="120" [class]="ui.field" [(ngModel)]="form.label" (ngModelChange)="changed()" [attr.aria-describedby]="id('label-hint')" />
            <p [id]="id('label-hint')" [class]="ui.faint + ' mt-1'">{{ shared().accountLabelHint }}</p></div>
          <div><p [class]="ui.label">{{ shared().apiUrl }}</p><p class="min-h-10 text-sm break-all" [class.font-mono]="copy().apiUrl.startsWith('https://')">{{ copy().apiUrl }}</p>
            <p [class]="ui.faint">{{ copy().cabinet }}</p></div>
          <p [class]="ui.info + ' sm:col-span-2'"><crm-icon name="lock" class="size-4 shrink-0" />{{ shared().security }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-3 border-t border-zinc-200 p-5 dark:border-zinc-800">
          <button type="button" [class]="ui.secondary" disabled><crm-icon name="refresh" class="size-4" />{{ shared().test }}</button>
          <span [class]="ui.faint">{{ dirty() ? shared().saveFirst : shared().testHint }}</span>
        </div>
        <ul class="flex flex-wrap gap-x-8 gap-y-2 border-t border-zinc-200 p-5 text-sm dark:border-zinc-800" [attr.aria-label]="shared().test">
          @for (check of checks; track check) {
            <li class="flex items-center justify-between gap-2"><span>{{ shared().checks[check] }}</span><crm-tone-badge [label]="shared().statuses.not_tested" tone="zinc" /></li>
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
      <div class="flex justify-end"><button type="submit" [class]="ui.primary" [disabled]="!dirty()"><crm-icon name="check" class="size-4" />{{ shared().save }}</button></div>
    </form>
  `,
})
export class KeyMarketplaceSettings {
  readonly provider = input.required<KeyMarketplace>();
  private readonly locale = inject(LocaleService);
  protected readonly ui = UI;
  protected readonly checks = CHECKS;
  protected readonly brand = computed(() => INTEGRATION_BRANDS[this.provider()]);
  protected readonly shared = computed(() => TRANSLATIONS[this.locale.language()].marketplace.keyed);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].marketplace[this.provider()]);
  protected readonly atelier = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly dirty = signal(false);
  protected readonly notice = signal('');
  protected form = { apiKey: '', sellerId: '', label: '' };

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { document.title = `${this.copy().title} | ${branding.name()} CRM`; });
  }

  protected id(part: string): string { return `${this.provider()}-${part}`; }
  protected changed(): void { this.dirty.set(true); this.notice.set(''); }

  /** Preview only: nothing leaves the browser until the owner approves the design. */
  protected save(): void {
    this.form.apiKey = '';
    this.dirty.set(false);
    this.notice.set(this.shared().previewSaved);
  }
}

@Component({ selector: 'crm-eva-settings', imports: [KeyMarketplaceSettings], host: { class: 'block w-full' }, template: `<crm-key-marketplace-settings provider="eva" />` })
export class EvaSettings {}

@Component({ selector: 'crm-kasta-settings', imports: [KeyMarketplaceSettings], host: { class: 'block w-full' }, template: `<crm-key-marketplace-settings provider="kasta" />` })
export class KastaSettings {}
