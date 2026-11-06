import { Component, computed, inject, input } from '@angular/core';
import { LocaleService } from '../core/locale';
import { TRANSLATIONS } from '../../i18n/catalog';

export interface ReadSnapshot { complete: boolean; assembledAt: string; cacheSeconds: number; duplicateCandidates: number; totalsIncludeCandidates: boolean; woocommerce?: { complete: boolean; stale: boolean; lastSyncedAt: string | null; pendingWebhooks: number; }; }
@Component({
  selector: 'crm-data-quality', host: { class: 'block' },
  template: `@if (snapshot(); as data) {
    <div class="mt-3 space-y-1 text-sm text-zinc-600 dark:text-zinc-300" role="status">
      <p>{{ copy().fetched }} <time [attr.datetime]="data.assembledAt">{{ date(data.assembledAt) }}</time></p>
      @if (data.woocommerce; as sync) {
        @if (sync.lastSyncedAt) { <p>{{ copy().synced }} <time [attr.datetime]="sync.lastSyncedAt">{{ date(sync.lastSyncedAt) }}</time></p> }
        @if (sync.stale) { <p class="font-medium text-amber-900 dark:text-amber-200">{{ copy().stale }}</p> }
      }
      @if (!data.complete) { <p class="font-medium text-amber-900 dark:text-amber-200">{{ copy().incomplete }}</p> }
      @if (data.duplicateCandidates) { <p class="font-medium text-amber-900 dark:text-amber-200">{{ copy().duplicates.replace('{count}', '' + data.duplicateCandidates) }}</p> }
    </div>
  }`,
})
export class DataQuality {
  readonly snapshot = input<ReadSnapshot | null | undefined>();
  private readonly locale = inject(LocaleService);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].common.dataQuality);
  protected date(value: string): string { return new Date(value).toLocaleString(this.locale.language()); }
}
