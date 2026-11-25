import { Component, computed, inject, input, signal } from '@angular/core';
import { LocaleService } from '../../core/locale';
import type { TrackingLanding } from '../../core/website-tracking';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { CrmTable } from '../../shared/table';
import { UI } from '../../shared/ui';
import { landingPageCount, landingPageRows, storefrontLandingUrl } from './website-tracking-landing-links';

@Component({
  selector: 'crm-website-tracking-landing',
  imports: [CrmTable],
  templateUrl: './website-tracking-landing.html',
  host: { class: 'block min-w-0' },
})
export class WebsiteTrackingLanding {
  readonly rows = input.required<readonly TrackingLanding[]>();
  private readonly locale = inject(LocaleService);
  private readonly currentPage = signal(1);
  protected readonly ui = UI;
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()]);
  protected readonly pages = computed(() => landingPageCount(this.rows().length));
  protected readonly page = computed(() => Math.min(this.currentPage(), this.pages()));
  protected readonly visible = computed(() => landingPageRows(this.rows(), this.page())
    .map(row => ({ ...row, href: storefrontLandingUrl(row.path) })));
  private readonly format = computed(() => new Intl.NumberFormat(this.locale.language()));

  protected turn(direction: number): void {
    this.currentPage.set(Math.min(this.pages(), Math.max(1, this.page() + direction)));
  }

  protected number(value: number): string { return this.format().format(value); }
}
