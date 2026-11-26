import { Component, computed, inject, input } from '@angular/core';
import { LocaleService } from '../../core/locale';
import type { TrackingCampaign, TrackingCampaignDetails } from '../../core/website-tracking';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { storefrontLandingUrl } from './website-tracking-landing-links';

@Component({
  selector: 'crm-website-tracking-ad-details',
  templateUrl: './website-tracking-ad-details.html',
  host: { class: 'block' },
})
export class WebsiteTrackingAdDetails {
  readonly row = input.required<TrackingCampaign>();
  readonly data = input.required<TrackingCampaignDetails>();

  private readonly locale = inject(LocaleService);
  protected readonly text = computed(() => TRANSLATIONS[this.locale.language()].websiteTracking);
  private readonly integers = computed(() => new Intl.NumberFormat(this.locale.language()));
  private readonly decimals = computed(() => new Intl.NumberFormat(this.locale.language(), { maximumFractionDigits: 1 }));
  private readonly percentages = computed(() => new Intl.NumberFormat(this.locale.language(), { style: 'percent', maximumFractionDigits: 1 }));

  protected readonly funnel = computed(() => {
    const t = this.text();
    return [
      { label: t.productViewed, count: this.data().productViews },
      { label: t.addedToCart, count: this.data().addToCart },
      { label: t.checkoutStarted, count: this.row().checkoutStarted },
      { label: t.checkoutCompleted, count: this.row().checkoutCompleted },
    ];
  });

  protected readonly depth = computed(() => {
    const t = this.text().adDetails;
    return [
      { label: t.onePage, count: this.data().onePage },
      { label: t.twoPages, count: this.data().twoPages },
      { label: t.threePlusPages, count: this.data().threePlusPages },
    ];
  });

  protected readonly paths = computed(() => {
    const t = this.text().adDetails;
    const d = this.data();
    return [
      { label: t.landing, rows: d.landingPages },
      { label: t.next, rows: d.nextPages },
    ].map(group => ({ ...group, rows: group.rows.map(row => ({ ...row, href: row.path === '(other)' ? null : storefrontLandingUrl(row.path) })) }));
  });

  protected number(value: number): string { return this.integers().format(value); }
  protected average(): string { return this.decimals().format(this.data().pageViews / this.row().sessions); }
  protected share(value: number): string { return this.percentages().format(value / this.row().sessions); }
}
