import { Component, computed, effect, inject, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { WebsiteTrackingApi, type WebsiteTrackingReport, type TrackingChannel, type TrackingCampaign } from '../../core/website-tracking';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon, type IconName } from '../../shared/icon';
import { SalesChart } from '../../shared/sales-chart';
import { CrmTable } from '../../shared/table';
import { UI } from '../../shared/ui';

import { WebsiteTrackingLanding } from './website-tracking-landing';
import { WebsiteTrackingAudience } from './website-tracking-audience';
import { WebsiteTrackingAdDetails } from './website-tracking-ad-details';
import { WebsiteTrackingCalendar } from './website-tracking-calendar';
import { PRESETS, presetDates, validDateRange, type TrackingPreset } from './website-tracking-dates';

const getToday = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Kyiv' }).format(new Date());

@Component({
  selector: 'crm-website-tracking',
  imports: [Icon, SalesChart, CrmTable, WebsiteTrackingCalendar, WebsiteTrackingLanding, WebsiteTrackingAudience, WebsiteTrackingAdDetails],
  templateUrl: './website-tracking.html',
  host: { class: 'block w-full' },
})
export class WebsiteTracking {
  private readonly api = inject(WebsiteTrackingApi);
  private readonly branding = inject(Branding);
  private readonly locale = inject(LocaleService);
  private request = 0;
  protected readonly ui = UI;
  protected readonly today = getToday();
  protected readonly presets = PRESETS;
  protected readonly selection = signal<TrackingPreset | null>('oneMonth');
  protected readonly from = signal(presetDates('oneMonth', this.today).from);
  protected readonly to = signal(this.today);
  protected readonly search = signal('');
  protected readonly expandedCampaign = signal<string | null>(null);
  protected readonly loading = signal(false);
  protected readonly state = signal<'available' | 'not_configured' | 'unavailable' | null>(null);
  protected readonly report = signal<WebsiteTrackingReport | null>(null);
  protected readonly text = computed(() => TRANSLATIONS[this.locale.language()].websiteTracking);

  protected readonly cards = computed(() => {
    const data = this.report()?.summary;
    if (!data) return [];
    const t = this.text();
    return [
      { label: t.sessions, detail: t.sessionsHint, value: this.number(data.sessions), icon: 'people' },
      { label: t.pageViews, detail: t.pageViewsHint, value: this.number(data.pageViews), icon: 'eye' },
      { label: t.engagement, detail: t.engagementHint, value: this.rate(data.engaged, data.sessions), icon: 'trend' },
      { label: t.bounce, detail: t.bounceHint, value: this.rate(data.sessions - data.engaged, data.sessions), icon: 'chart' },
      { label: t.tagged, detail: t.shareOfSessions.replace('{share}', this.rate(data.tagged, data.sessions)), value: this.number(data.tagged), icon: 'grid' },
      { label: t.checkoutRate, detail: t.completionHint, value: this.rate(data.checkoutCompleted, data.sessions), icon: 'cart' },
    ] satisfies { label: string; detail: string; value: string; icon: IconName }[];
  });

  protected readonly stages = computed(() => {
    const d = this.report()?.summary;
    const t = this.text();
    if (!d) return [];
    return [
      { name: t.sessions, count: d.sessions },
      { name: t.productViewed, count: d.productViews },
      { name: t.addedToCart, count: d.addToCart },
      { name: t.checkoutStarted, count: d.checkoutStarted },
      { name: t.checkoutCompleted, count: d.checkoutCompleted },
    ];
  });

  protected readonly trend = computed(() => {
    const rows = this.report()?.daily ?? [];
    const t = this.text();
    const date = (d: string) => this.date(d);
    return {
      labels: rows.filter((_, i) => i % Math.max(1, Math.ceil((rows.length - 1) / 4)) === 0 || i === rows.length - 1).map(row => date(row.date)),
      sessions: rows.map(row => row.sessions),
      tagged: rows.map(row => row.tagged),
      details: rows.map(row => ({ date: date(row.date), value: this.number(row.sessions), previousDate: '', previous: this.number(row.tagged) })),
      label: t.trendLabel.replace('{sessions}', this.number(this.report()?.summary.sessions ?? 0)).replace('{tagged}', this.number(this.report()?.summary.tagged ?? 0)),
    };
  });

  protected readonly campaigns = computed(() => {
    const entries = this.report()?.campaigns ?? [];
    const filter = this.search().trim().toLowerCase();
    return filter ? entries.filter(row => [row.campaign, row.campaignId, row.adId, row.source, row.medium].some(value => value.toLowerCase().includes(filter))) : entries;
  });

  constructor() {
    effect(() => { document.title = this.text().title + ' | ' + this.branding.name() + ' CRM'; });
    void this.load();
  }

  protected preset(preset: TrackingPreset): void {
    const { from, to } = presetDates(preset, this.today);
    this.selection.set(preset);
    this.from.set(from);
    this.to.set(to);
    void this.load();
  }

  protected apply({ from, to }: { from: string; to: string }): void {
    if (!validDateRange(from, to, this.today)) return;
    this.selection.set(null);
    this.from.set(from);
    this.to.set(to);
    void this.load();
  }

  protected async load(): Promise<void> {
    const request = ++this.request;
    this.loading.set(true);
    this.state.set(null);
    this.report.set(null);
    this.expandedCampaign.set(null);
    try {
      const result = await firstValueFrom(this.api.get(this.from(), this.to()));
      if (request !== this.request) return;
      this.state.set(result.state);
      if (result.state === 'available') this.report.set(result);
    } catch {
      if (request === this.request) this.state.set('unavailable');
    } finally {
      if (request === this.request) this.loading.set(false);
    }
  }

  protected number(n: number): string { return new Intl.NumberFormat(this.locale.language()).format(n); }
  protected rate(n: number, total: number): string {
    return total ? new Intl.NumberFormat(this.locale.language(), { style: 'percent', maximumFractionDigits: 1 }).format(n / total) : '—';
  }
  protected bar(n: number, total: number): string { return (total ? Math.min(100, Math.max(0, n / total * 100)) : 0) + '%'; }
  protected date(value: string): string { return new Intl.DateTimeFormat(this.locale.language(), { dateStyle: 'medium', timeZone: 'Europe/Kyiv' }).format(new Date(value + 'T12:00:00Z')); }

  protected campaignKey(row: TrackingCampaign): string {
    return JSON.stringify([row.source, row.medium, row.campaign, row.campaignId, row.adId]);
  }

  protected toggleCampaign(key: string): void {
    this.expandedCampaign.update(open => open === key ? null : key);
  }

  protected displaySource(row: TrackingChannel): string {
    switch (row.source.toLowerCase()) {
      case 'fb': return 'Facebook';
      case 'ig': return 'Instagram';
      case 'msg': return 'Messenger';
      case 'an': return 'Audience Network';
      default: return row.source || (row.medium ? this.text().unknown : this.text().directUnknown);
    }
  }
}
