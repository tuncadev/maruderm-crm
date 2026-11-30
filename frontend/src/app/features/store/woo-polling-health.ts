import { HttpClient } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { LocaleService } from '../../core/locale';
import { loadWooPollingHealth, type WooHealthReading } from '../../core/woo-polling-health';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { UI } from '../../shared/ui';

@Component({
  selector: 'crm-woo-polling-health',
  template: `
    <details [class]="ui.card + ' mt-4'" (toggle)="opened($event)">
      <summary class="min-h-10 cursor-pointer rounded-lg px-4 py-2 text-sm font-medium text-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:text-zinc-100 dark:focus-visible:outline-blue-400">{{ copy().title }}</summary>
      <div class="space-y-3 border-t border-zinc-200 px-4 py-3 text-sm text-zinc-700 dark:border-zinc-800 dark:text-zinc-300" [attr.aria-busy]="loading()">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <p>{{ copy().scope }}</p>
          <button type="button" [class]="ui.secondary" [disabled]="loading()" (click)="load()">{{ copy().refresh }}</button>
        </div>
        @if (loading()) {
          <p role="status">{{ copy().loading }}</p>
        } @else if (reading(); as data) {
          @if (data.kind === 'unavailable') {
            <p role="status">{{ copy().unavailable }}</p>
          } @else {
            <p class="font-semibold" role="status">{{ copy().states[data.state] }}</p>
            @if (data.reasons.length) {
              <ul class="list-disc space-y-1 ps-5">
                @for (reason of data.reasons; track reason) { <li>{{ copy().reasons[reason] }}</li> }
              </ul>
            }
            <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
              <div><dt class="font-medium">{{ copy().attempt }}</dt><dd>{{ date(data.lastAttemptAt) }}</dd></div>
              <div><dt class="font-medium">{{ copy().success }}</dt><dd>{{ date(data.lastSuccessAt) }}</dd></div>
              <div><dt class="font-medium">{{ copy().watermark }}</dt><dd>{{ date(data.sourceWatermarkAt) }}</dd></div>
              <div><dt class="font-medium">{{ copy().readAt }}</dt><dd>{{ date(data.checkedAt) }}</dd></div>
            </dl>
          }
        }
      </div>
    </details>
  `,
  host: { class: 'block' },
})
export class WooPollingHealth {
  private readonly http = inject(HttpClient);
  private readonly locale = inject(LocaleService);
  protected readonly ui = UI;
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].administrator.liveOrders.wooHealth);
  protected readonly loading = signal(false);
  protected readonly reading = signal<WooHealthReading | null>(null);

  protected opened(event: Event): void {
    if ((event.target as HTMLDetailsElement).open && !this.reading()) void this.load();
  }

  protected async load(): Promise<void> {
    if (this.loading()) return;
    this.loading.set(true);
    const data = await loadWooPollingHealth((url, options) => firstValueFrom(this.http.get<unknown>(url, options)));
    this.reading.set(data);
    this.loading.set(false);
  }

  protected date(value: string | null): string {
    if (!value) return this.copy().notRecorded;
    return new Intl.DateTimeFormat(this.locale.language(), { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit', timeZone: 'UTC', timeZoneName: 'short' }).format(new Date(value));
  }
}
