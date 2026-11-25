import { HttpClient } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import type { WebsiteOrderStats, WebsiteSocialVisit } from '../features/staff/website-tracking-audience-types';

export interface TrackingSummary {
  sessions: number;
  pageViews: number;
  engaged: number;
  tagged: number;
  productViews: number;
  addToCart: number;
  checkoutStarted: number;
  checkoutCompleted: number;
}

export interface TrackingDay { date: string; sessions: number; tagged: number; }
export interface TrackingChannel { source: string; medium: string; sessions: number; checkoutStarted: number; }
export interface TrackingLanding { path: string; sessions: number; addToCart: number; checkoutStarted: number; }
export interface TrackingCampaign extends TrackingChannel { campaign: string; campaignId: string; adId: string; checkoutCompleted: number; }

export interface WebsiteTrackingReport {
  state: 'available';
  from: string;
  to: string;
  timezone: 'Europe/Kyiv';
  partial: boolean;
  availableFrom: string;
  summary: TrackingSummary;
  daily: TrackingDay[];
  channels: TrackingChannel[];
  socials: WebsiteSocialVisit[];
  orderStats?: WebsiteOrderStats;
  landingPages: TrackingLanding[];
  campaigns: TrackingCampaign[];
}

export type WebsiteTrackingResponse = WebsiteTrackingReport | { state: 'not_configured' | 'unavailable' };

@Injectable({ providedIn: 'root' })
export class WebsiteTrackingApi {
  private readonly http = inject(HttpClient);

  get(from: string, to: string) {
    return this.http.get<WebsiteTrackingResponse>('/api/v1/website-tracking/report', { params: { from, to } });
  }
}
