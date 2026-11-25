import { Component, computed, inject, input } from '@angular/core';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { LocaleService } from '../../core/locale';
import { CrmTable } from '../../shared/table';
import { UI } from '../../shared/ui';
import type { WebsiteOrderStats, WebsiteSocialVisit, WebsiteOrderCount } from './website-tracking-audience-types';

// Compact monochrome platform marks, drawn locally. Text labels remain visible and authoritative.
const SOCIAL_MARKS = {
  facebook: ['M14 21v-8h3l.5-3H14V8.3c0-1 .3-1.8 2-1.8h1.8V4a19 19 0 0 0-2.6-.2C12.6 3.8 11 5.4 11 8.2V10H8v3h3v8z'],
  instagram: ['M7 3h10a4 4 0 0 1 4 4v10a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V7a4 4 0 0 1 4-4zm0 2a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2zm5 2.5a4.5 4.5 0 1 1 0 9 4.5 4.5 0 0 1 0-9zm0 2a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5zM17.5 7a1 1 0 1 1-2 0 1 1 0 0 1 2 0z'],
  messenger: ['M12 3a9 9 0 0 0-9 8.8c0 2.7 1.2 5 3.3 6.7V22l3.1-1.7a9.3 9.3 0 0 0 2.6.4 9 9 0 0 0 9-8.9A9 9 0 0 0 12 3zM6.8 14.9l3.7-5.7 3.1 2.3 3.6-2.6-3.7 5.7-3.1-2.3z'],
  audience_network: ['M3 4h7v7H3zm11 0h7v7h-7zM3 14h7v7H3zm11 0h7v7h-7z'],
  tiktok: ['M14 3h3c.3 2.4 1.6 3.8 4 4v3c-1.5 0-2.8-.4-4-1.2V16a5 5 0 1 1-5-5v3a2 2 0 1 0 2 2z'],
  youtube: ['M6 5h12a4 4 0 0 1 4 4v6a4 4 0 0 1-4 4H6a4 4 0 0 1-4-4V9a4 4 0 0 1 4-4zm4 3.5v7l6-3.5z'],
  pinterest: ['M12 3a9 9 0 0 0-3.3 17.4l1-4.5c-.2-.4-.3-.9-.3-1.5 0-1.4.7-2.6 1.7-2.6.8 0 1.1.6 1.1 1.3 0 .8-.5 2-.8 3.2-.2.9.5 1.6 1.4 1.6 1.7 0 2.7-2.1 2.7-4.4 0-1.9-1.2-3.3-3.4-3.3-2.4 0-3.9 1.8-3.9 3.9 0 .7.2 1.2.6 1.7l-.3 1.1c-1.2-.4-1.8-1.7-1.8-3.1a5.4 5.4 0 0 1 5.6-5.1c3.3 0 5 2.1 5 4.8 0 3-1.7 5.5-4.2 5.5-.8 0-1.6-.4-1.9-.9l-.7 2.7A9 9 0 1 0 12 3z'],
  linkedin: ['M4 9h3v11H4zm1.5-5a1.7 1.7 0 1 1 0 3.4 1.7 1.7 0 0 1 0-3.4zM10 9h3v1.2c.5-.8 1.5-1.5 3-1.5 2.8 0 4 1.6 4 4.4V20h-3v-6.2c0-1.5-.5-2.2-1.7-2.2-1.4 0-2.3 1-2.3 2.3V20h-3z'],
  telegram: ['M21.5 4 2.8 11.3l4.9 1.6L19 6.4l-9.5 8.1-.3 4.7 2.8-2.7 4.8 3.6z'],
  x: ['M3 3h5.7l4.2 5.8L18 3h2.5l-6.4 7.4L21 21h-5.7l-4.7-6.6L4.8 21H2.3l7.1-8.2zm3.2 1.8 10 14.4h1.7L8 4.8z'],
  snapchat: ['M12 3c-3 0-4.7 2.5-4.7 5.1v2c-1.2.3-2-.6-2.6.1-.7.9.8 1.7 2 2-.7 1.9-2 3-3.8 3.6.3 1.1 2 1.4 3.3 1.6l.4 1.4c.8-.1 1.5-.2 2.1 0 1 .4 1.9 1.7 3.3 1.7s2.3-1.3 3.3-1.7c.6-.2 1.3-.1 2.1 0l.4-1.4c1.3-.2 3-.5 3.3-1.6-1.8-.6-3.1-1.7-3.8-3.6 1.2-.3 2.7-1.1 2-2-.6-.7-1.4.2-2.6-.1v-2C16.7 5.5 15 3 12 3z'],
  threads: ['M18.8 8.5c-.8-2.8-3-4.4-6.3-4.4C8.3 4.1 6 6.9 6 12c0 4.9 2.1 7.7 6.3 7.7 3 0 4.8-1.6 4.8-3.8 0-2-1.7-3.1-4.3-3.1-1.5 0-2.5.5-2.5 1.5 0 .8.7 1.3 1.8 1.3 1.7 0 2.6-1.5 2.6-3.5 0-2.2-.9-3.6-2.8-3.6-1 0-1.7.4-2.2 1L8.3 8.2c.8-1.1 2.1-1.7 3.6-1.7 3 0 4.7 2.1 4.7 5.4 0 3.4-1.7 5.6-4.5 5.6-2.2 0-3.7-1.3-3.7-3.2 0-2.1 1.8-3.4 4.4-3.4 3.9 0 6.2 2 6.2 5 0 3.3-2.7 5.7-6.7 5.7-5.4 0-8.3-3.7-8.3-9.6C4 6 7.1 2.2 12.5 2.2c4.1 0 7.1 2.2 8.1 5.8z'],
  whatsapp: ['M12 3a9 9 0 0 0-7.9 13.3L3 21l4.8-1.1A9 9 0 1 0 12 3zm0 1.8a7.2 7.2 0 1 1-4 13.1l-2.7.6.7-2.6A7.2 7.2 0 0 1 12 4.8zm-2.2 3c-1 0-1.7.8-1.7 1.8 0 2.8 3.5 6.2 6.2 6.2 1 0 1.8-.7 1.8-1.6l-2.4-1.2-.8.9c-1.4-.6-2.3-1.6-2.8-2.9l.7-.8z'],
  reddit: ['M12 6l.7-2.6 4.5.9a1.6 1.6 0 1 1-.3 1.4l-3.1-.6-.4 1.8c2.3.2 4.2.8 5.5 1.7a2 2 0 1 1 1.6 3.4v.9c0 3.1-3.8 5.6-8.5 5.6S3.5 16 3.5 12.9V12a2 2 0 1 1 1.6-3.4C6.5 7.7 8.5 7 10.9 7zm-3.8 5a1.2 1.2 0 1 0 0 2.4 1.2 1.2 0 0 0 0-2.4zm7.6 0a1.2 1.2 0 1 0 0 2.4 1.2 1.2 0 0 0 0-2.4zm-6.7 3.7-.8 1c2 1.7 5.4 1.7 7.4 0l-.8-1c-1.8 1.3-4 1.3-5.8 0z'],
} as const satisfies Record<string, readonly string[]>;

type SocialSite = keyof typeof SOCIAL_MARKS;

function knownSite(site: string): site is SocialSite { return Object.hasOwn(SOCIAL_MARKS, site); }

@Component({
  selector: 'crm-website-tracking-audience',
  imports: [CrmTable],
  templateUrl: './website-tracking-audience.html',
  host: { class: 'grid min-w-0 gap-4 xl:grid-cols-2' },
})
export class WebsiteTrackingAudience {
  readonly socials = input.required<readonly WebsiteSocialVisit[]>();
  readonly orderStats = input<WebsiteOrderStats | null>(null);
  readonly trafficAvailable = input(true);
  private readonly locale = inject(LocaleService);
  protected readonly ui = UI;
  protected readonly text = computed(() => TRANSLATIONS[this.locale.language()].websiteAudience);
  protected readonly orders = computed(() => {
    const stats = this.orderStats();
    return stats?.state === 'available' ? stats : null;
  });
  private readonly formatter = computed(() => new Intl.NumberFormat(this.locale.language()));

  protected readonly rows = computed(() => {
    const visits = new Map(this.socials().map(row => [row.site, row.sessions]));
    const orders = this.orders();
    const sales = new Map(orders?.socials.map(row => [row.site, row]));
    return [...new Set([...visits.keys(), ...sales.keys()])].filter(knownSite).map(site => ({
      site,
      label: this.text().platforms[site],
      paths: SOCIAL_MARKS[site],
      sessions: this.trafficAvailable() ? visits.get(site) ?? 0 : null,
      orders: orders ? sales.get(site)?.orders ?? 0 : null,
      completed: orders ? sales.get(site)?.completed ?? 0 : null,
    })).sort((left, right) => (right.sessions ?? 0) - (left.sessions ?? 0) || (right.orders ?? 0) - (left.orders ?? 0) || left.label.localeCompare(right.label, this.locale.language()));
  });

  protected readonly buyers = computed(() => {
    const orders = this.orders();
    if (!orders) return [];
    return (['guest', 'accountLinked', 'unknown'] as const)
      .map(key => ({ key, ...orders.buyers[key] }));
  });

  protected readonly orderCoverage = computed(() => {
    const totals = this.orders()?.attribution;
    return totals ? this.text().coverage.replace('{known}', this.format(totals.attributedOrders)).replace('{unknown}', this.format(totals.unattributedOrders)) : '';
  });

  protected format(value: number | null): string {
    return value === null ? '—' : this.formatter().format(value);
  }

  protected formatCount(count: WebsiteOrderCount): string {
    return this.text().signedInValue.replace('{orders}', this.format(count.orders)).replace('{completed}', this.format(count.completed));
  }
}
