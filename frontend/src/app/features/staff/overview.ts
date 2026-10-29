import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Auth } from '../../core/auth';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { greeting, longDate } from '../../shared/dates';
import { Icon, type IconName } from '../../shared/icon';
import { SalesChart } from '../../shared/sales-chart';
import { money, SAMPLE_ORDERS, SAMPLE_SALES, STATUS_TONES, type SampleStatus } from '../../shared/sample-data';
import { CrmTable } from '../../shared/table';
import { ToneBadge } from '../../shared/tone-badge';
import { DOTS, TONES, UI, type Tone } from '../../shared/ui';

// Atelier overview for non-Root staff. Store figures are design samples until a module is connected.
@Component({
  selector: 'crm-staff-overview',
  imports: [RouterLink, Icon, SalesChart, CrmTable, ToneBadge],
  templateUrl: './overview.html',
  host: { class: 'mx-auto block max-w-7xl' },
})
export class StaffOverview {
  protected readonly auth = inject(Auth);
  private readonly locale = inject(LocaleService);
  protected readonly ui = UI;
  protected readonly tones = TONES;
  protected readonly dots = DOTS;
  protected readonly statusTones = STATUS_TONES;
  protected readonly orders = SAMPLE_ORDERS;
  protected readonly sales = SAMPLE_SALES;
  protected readonly periods = ['today', 'week', 'month'] as const;
  protected readonly period = signal<'today' | 'week' | 'month'>('week');
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly today = computed(() => longDate(this.locale.language()));
  protected readonly hello = computed(() => greeting(this.copy().greetings, this.auth.user()?.name.split(' ')[0] || this.auth.user()?.username || ''));
  protected readonly kpis: { key: 'orderValue' | 'orders' | 'averageOrder' | 'paidOrders'; value: number; money: boolean; change: string; up: boolean; icon: IconName }[] = [
    { key: 'orderValue', value: 171500, money: true, change: '18.4%', up: true, icon: 'trend' },
    { key: 'orders', value: 132, money: false, change: '11.2%', up: true, icon: 'cart' },
    { key: 'averageOrder', value: 1299, money: true, change: '6.5%', up: true, icon: 'receipt' },
    { key: 'paidOrders', value: 118, money: false, change: '2.1%', up: false, icon: 'card' },
  ];
  protected readonly attention: { key: 'awaitingPayment' | 'readyToShip' | 'lowStock' | 'accountRequest'; count: number; tone: Tone; icon: IconName; route: string }[] = [
    { key: 'awaitingPayment', count: 2, tone: 'amber', icon: 'card', route: '/dashboard' },
    { key: 'readyToShip', count: 3, tone: 'teal', icon: 'truck', route: '/dashboard' },
    { key: 'lowStock', count: 4, tone: 'red', icon: 'alert', route: '/dashboard/products' },
    { key: 'accountRequest', count: 1, tone: 'violet', icon: 'users', route: '/dashboard/team' },
  ];
  protected readonly breakdown: { status: SampleStatus; count: number }[] = [
    { status: 'processing', count: 3 }, { status: 'awaitingPrepayment', count: 2 }, { status: 'inTransit', count: 2 },
    { status: 'completed', count: 2 }, { status: 'cancelled', count: 2 }, { status: 'onHold', count: 1 },
  ];

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { document.title = `${this.copy().nav.overview} | ${branding.name()} CRM`; });
  }

  protected format(value: number, asMoney: boolean): string {
    return asMoney ? money(value, this.locale.language()) : new Intl.NumberFormat(this.locale.language()).format(value);
  }

  protected share(count: number): string { return Math.round((count / 12) * 100) + '%'; }
}
