import { WooPollingHealth } from './woo-polling-health';
import { DataQuality } from '../../shared/data-quality';
import { Router } from '@angular/router';
import { Auth } from '../../core/auth';
import { TaskData } from '../tasks/task-data';
import { StatusLabels } from '../../shared/status-labels';
import { DOCUMENT } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, ElementRef, inject, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { firstValueFrom } from 'rxjs';
import { Branding } from '../../core/branding';
import { INTEGRATION_BRANDS } from '../../shared/integration-brands';
import { LocaleService } from '../../core/locale';
import { OrdersApi, type OrderAddress, type OrderCounts, type OrderDetails, type OrderRow, type OrderStep, type StatusOption } from '../../core/orders';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon, type IconName } from '../../shared/icon';
import { CrmTable } from '../../shared/table';
import { FISCAL_TONES, ORDER_TONES, PAYMENT_TONES, ToneBadge } from '../../shared/tone-badge';
import { DOTS, TONES, UI, type Tone } from '../../shared/ui';
import { isMarketplace, ORDER_SOURCES } from '../../shared/order-sources';
import { orderDate, orderMoney } from '../../shared/order-format';

const SOURCES: Record<string, string> = { prom: 'Prom.ua', rozetka: 'Rozetka', eva: 'EVA', kasta: 'Kasta', epicentr: 'Epicentr' };
// Owner-supplied wordmarks with light/dark variants; the store uses only the WordPress site logo (see sourceLogo).
const SOURCE_LOGOS: Record<string, { light: string; dark: string }> = {
  prom: { light: '/assets/integrations/prom-wordmark.png', dark: '/assets/integrations/prom-wordmark-dark.png' },
  rozetka: { light: '/assets/integrations/rozetka-wordmark.png', dark: '/assets/integrations/rozetka-wordmark-dark.png' },
  eva: { light: '/assets/integrations/eva.svg', dark: '/assets/integrations/eva.svg' },
  kasta: { light: '/assets/integrations/kasta.svg', dark: '/assets/integrations/kasta-dark.svg' },
};
// Expanded order details per source: a very faint brand tint behind the details (edge comes from rowEdge).
const DETAIL_TINTS: Record<string, string> = {
  woocommerce: 'bg-white/5', prom: 'bg-violet-600/5 dark:bg-violet-400/10', rozetka: 'bg-green-600/5 dark:bg-green-500/10',
  eva: 'bg-lime-700/5 dark:bg-lime-500/10', kasta: 'bg-rose-600/5 dark:bg-rose-400/10',
};
const CARRIER_LOGOS: Record<string, string> = {
  nova_poshta: '/assets/integrations/nova-poshta.png', ukrposhta: '/assets/integrations/ukrposhta.png', meest: '/assets/integrations/meest.png', rozetka: '/assets/integrations/rozetka.png',
};
// Shape and colour both change per stage, and every icon carries a text label, so colour is never the only cue.
const DELIVERY_ICONS: Record<string, { icon: IconName; tone: string }> = {
  label_created: { icon: 'receipt', tone: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200' },
  in_transit: { icon: 'truck', tone: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200' },
  arrived: { icon: 'map', tone: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200' },
  delivered: { icon: 'check', tone: 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200' },
  returned: { icon: 'arrow', tone: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200' },
  unknown: { icon: 'info', tone: 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' },
};
// Order step icons; each step's label is always written out next to it.
const STEP_ICONS: Record<OrderStep['key'], IconName> = { received: 'cart', payment: 'card', ttn: 'receipt', delivering: 'truck', delivered: 'check' };
// Pressed filter chips take the provider's brand colour; complete literal classes for the Tailwind source scan.
const SOURCE_CHIPS: Record<string, string> = {
  woocommerce: 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900', prom: INTEGRATION_BRANDS.prom.band, rozetka: INTEGRATION_BRANDS.rozetka.band,
  eva: INTEGRATION_BRANDS.eva.band, kasta: INTEGRATION_BRANDS.kasta.band,
};
const CARRIER_CHIPS: Record<string, string> = {
  nova_poshta: INTEGRATION_BRANDS.nova_poshta.band, ukrposhta: 'bg-amber-400 text-zinc-950', meest: 'bg-blue-800 text-white', rozetka: INTEGRATION_BRANDS.rozetka.band,
};
const PLAIN_CHIP = 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900';
type ChipGroup = 'status' | 'source' | 'carrier' | 'payment' | 'fiscal';
interface Chip { value: string; label: string; count: number; on: boolean; pressed: string; logo?: string; dot?: string; }
// Text columns start A→Z; dates and numbers start with the largest first, as in a WordPress list table.
type SortColumn = 'source' | 'createdAt' | 'customer' | 'paymentStatus' | 'carrier' | 'itemCount' | 'total';
const DESC_FIRST: readonly SortColumn[] = ['createdAt', 'itemCount', 'total'];

// Live, read-only store and marketplace orders with filter chips, sortable headers, pagination and expandable order details.
@Component({
  selector: 'crm-orders',
  imports: [DataQuality, FormsModule, Icon, CrmTable, ToneBadge, WooPollingHealth],
  templateUrl: './orders.html',
  host: { class: 'block w-full' },
})
export class Orders {
  private readonly taskPreview = inject(TaskData);
  private readonly router = inject(Router);
  private readonly auth = inject(Auth);
  protected readonly showWooPollingHealth = computed(() => {
    const user = this.auth.user();
    return user?.status === 'active' && !user.passwordSetupRequired && (user.isRoot || user.roles.includes('administrator'));
  });
  protected readonly taskCopy = computed(() => TRANSLATIONS[this.locale.language()].tasks);
  protected createTask(order: Pick<OrderRow, 'id' | 'number' | 'source' | 'account' | 'origin'>): void {
    this.taskPreview.orderDraft.set({ id: order.id, number: order.number, source: order.origin ?? order.source, ...(order.account ? { account: order.account } : {}) });
    void this.router.navigateByUrl(`${this.auth.isRoot() ? '/root' : '/dashboard'}/tasks/new`);
  }

  protected readonly labels = inject(StatusLabels);
  private readonly api = inject(OrdersApi);
  private readonly locale = inject(LocaleService);
  protected readonly ui = UI;
  protected readonly orderTones = ORDER_TONES;
  protected readonly paymentTones = PAYMENT_TONES;
  protected readonly fiscalTones = FISCAL_TONES;
  protected readonly fiscalStates = ['issued', 'probable', 'none'] as const;
  protected smsLabel(order: OrderRow): string { return order.sms ? this.labels.label('sms', order.sms.state) : this.live().sms.loading; }
  protected smsTone(order: OrderRow): Tone {
    return order.sms?.state === 'delivered' ? 'green' : order.sms?.state === 'failed' ? 'red'
      : order.sms?.state === 'sent' ? 'blue' : order.sms?.state === 'queued' ? 'amber' : 'zinc';
  }
  /** True while Checkbox is connected and returned receipts; the column and its filter hide otherwise. */
  protected readonly fiscalisation = signal(false);
  protected readonly carriers = ['nova_poshta', 'ukrposhta', 'meest', 'rozetka', 'pickup', 'courier', 'other'] as const;
  protected readonly sources = ORDER_SOURCES;
  protected readonly payments = ['paid', 'unrecorded', 'refunded'] as const;
  protected deliveryIcon(key: string): { icon: IconName; tone: string } { return DELIVERY_ICONS[key] ?? DELIVERY_ICONS['unknown']; }
  protected readonly copied = signal<string | null>(null);
  /** Order whose manual Checkbox receipt field is open, with its input, save state and error. */
  protected readonly fiscalEditing = signal<string | null>(null);
  protected readonly fiscalBusy = signal(false);
  protected readonly fiscalError = signal('');
  protected fiscalInput = '';
  protected stepIcon(step: OrderStep): IconName { return STEP_ICONS[step.key]; }
  /** The payment step is named by its state: paid, cash on delivery, or waiting for a bank transfer. */
  protected step(step: OrderStep): string {
    const steps = this.live().steps;
    return step.key === 'payment' ? this.labels.label('timeline', step.state ?? 'unpaid') : steps[step.key];
  }
  protected readonly statusOptions = signal<StatusOption[]>([]);
  /** One choice per CRM stage; several store/marketplace slugs can share a stage. */
  protected readonly stages = computed(() => [...new Map(this.statusOptions().map(option => [option.key, option])).values()]);
  /** Toggle chips: an empty group means every value is shown. */
  protected readonly picked = signal<Record<ChipGroup, readonly string[]>>({ status: [], source: [], carrier: [], payment: [], fiscal: [] });
  protected readonly counts = signal<OrderCounts>({ statusKey: {}, source: {}, carrier: {}, paymentStatus: {} });
  protected readonly sort = signal<{ column: SortColumn; direction: 'asc' | 'desc' }>({ column: 'createdAt', direction: 'desc' });
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly live = computed(() => TRANSLATIONS[this.locale.language()].administrator.liveOrders);
  protected readonly quality = computed(() => TRANSLATIONS[this.locale.language()].common.dataQuality);
  protected readonly snapshot = signal<import('../../shared/data-quality').ReadSnapshot | undefined>(undefined);
  protected readonly fiscalComplete = signal(true);
  protected readonly rows = signal<OrderRow[]>([]);
  protected readonly loading = signal(true);
  protected readonly error = signal('');
  protected readonly page = signal(1);
  protected readonly lastPage = signal(1);
  protected readonly total = signal(0);
  protected readonly promMissing = signal(false);
  protected readonly rozetkaMissing = signal(false);
  protected readonly missing = signal<string[]>([]);
  /** Details carry the list row's payment state, which the detail endpoints do not return. */
  protected readonly selected = signal<(OrderDetails & Pick<OrderRow, 'paymentStatus' | 'account' | 'origin'>) | null>(null);
  protected readonly detailLoading = signal(false);
  protected readonly detailError = signal('');
  protected search = '';
  private request = 0;
  private readonly filtersButton = viewChild<ElementRef<HTMLButtonElement>>('filtersButton');

  private readonly branding = inject(Branding);
  /** Set when the WordPress site logo fails to load; the store then shows its site name as text. */
  protected readonly siteLogoFailed = signal(false);

  constructor() {
    const document = inject(DOCUMENT);
    effect(() => { document.title = `${this.copy().nav.orders} | ${this.branding.name()} CRM`; });
    void this.load();
  }

  protected status(key: string): string { return this.labels.label('order', key); }
  protected payment(state: string): string { return this.labels.label('payment', state); }
  protected paymentMethod(value: string): string { return this.labels.label('method', value); }
  protected fiscal(state: string): string { return this.labels.label('fiscal', state); }
  /** The store is shown by the site's own name (owner request 2026-10-30: no "WooCommerce" label on Orders). */
  protected source(key: string): string { return key === 'woocommerce' ? this.branding.name() : SOURCES[key] || key; }
  /** The store's site logo is tinted for the theme; marketplaces swap their light/dark wordmark. */
  protected sourceLogo(key: string): { light: string; dark: string; site: boolean } | null {
    const site = key === 'woocommerce' && !this.siteLogoFailed() ? this.branding.data()?.logoUrl : null;
    return site ? { light: site, dark: site, site: true } : SOURCE_LOGOS[key] ? { ...SOURCE_LOGOS[key], site: false } : null;
  }
  /** Solid brand left edge (as on the Integrations cards) and faint top/bottom lines; colours target their own sides so they never override each other. */
  protected rowEdge(source: string, cell: 'first' | 'middle' | 'last'): string {
    // Owner request 2026-10-30: the store's rows are always edged in white, in both themes.
    const brand = source === 'woocommerce' ? { card: 'border-s-white', line: 'border-y-white/10 dark:border-y-white/15' }
      : isMarketplace(source) ? INTEGRATION_BRANDS[source] : null;
    const line = brand?.line ?? 'border-y-zinc-200 dark:border-y-zinc-800';
    return `border-y ${line}` + (cell === 'first' ? ` rounded-s-lg border-s-4 ${brand?.card ?? 'border-s-zinc-300 dark:border-s-zinc-600'}` : cell === 'last' ? ' rounded-e-lg' : '');
  }
  protected detailTint(source: string): string { return DETAIL_TINTS[source] ?? ''; }
  protected carrierLogo(key: string): string | null { return CARRIER_LOGOS[key] ?? null; }
  protected carrier(key: string): string { return this.labels.label('carrier', key); }
  protected delivery(key: string): string { return this.labels.label('delivery', key); }
  protected async copyTracking(value: string): Promise<void> {
    try { await navigator.clipboard.writeText(value); this.copied.set(value); setTimeout(() => { if (this.copied() === value) this.copied.set(null); }, 2000); }
    catch { this.copied.set(null); }
  }
  /** The chip panel starts closed. Closed with chips on, it keeps every category that has one on; turning off the last one hides it. */
  protected readonly filtersOpen = signal(false);
  protected readonly pickedCount = computed(() => Object.values(this.picked()).reduce((sum, values) => sum + values.length, 0));
  protected readonly filtersShown = computed(() => this.filtersOpen() || this.pickedCount() > 0);
  protected toggleFilters(): void { this.filtersOpen.update(open => !open); }
  protected readonly visibleGroups = computed(() => this.filtersOpen() ? this.chipGroups()
    : this.chipGroups().filter(group => group.active));
  /** Clicking a chip adds or removes its value; clicking it again clears that filter. */
  protected toggle(group: ChipGroup, value: string): void {
    const current = this.picked()[group];
    this.picked.set({ ...this.picked(), [group]: current.includes(value) ? current.filter(item => item !== value) : [...current, value] });
    // A category that disappears (closed panel, or the last chip) returns focus to the Filters button instead of losing it.
    if (!this.pickedCount()) this.filtersOpen.set(false);
    if (!this.filtersOpen() && !this.picked()[group].length) this.filtersButton()?.nativeElement.focus();
    void this.load(1);
  }
  protected readonly chipGroups = computed(() => {
    const live = this.live(), picked = this.picked(), counts = this.counts();
    const chip = (group: ChipGroup, value: string, label: string, count: number, pressed: string, extra: Partial<Chip> = {}): Chip =>
      ({ value, label, count, pressed, on: picked[group].includes(value), ...extra });
    // A category heading turns green, like a completed timeline step, while any of its chips is on.
    return ([
      { key: 'status' as const, icon: 'sliders' as IconName, label: this.copy().orders.status, chips: this.stages().map(stage => {
        const tone = ORDER_TONES[stage.tone];
        return chip('status', stage.key, this.status(stage.key), counts.statusKey[stage.key] ?? 0, TONES[tone], { dot: DOTS[tone] });
      }) },
      { key: 'source' as const, icon: 'globe' as IconName, label: live.channel, chips: this.sources.map(key =>
        chip('source', key, this.source(key), counts.source[key] ?? 0, SOURCE_CHIPS[key], { logo: key === 'woocommerce' ? undefined : INTEGRATION_BRANDS[key].logo })) },
      { key: 'carrier' as const, icon: 'truck' as IconName, label: live.carrier, chips: this.carriers.map(key =>
        chip('carrier', key, this.carrier(key), counts.carrier[key] ?? 0, CARRIER_CHIPS[key] ?? PLAIN_CHIP, { logo: CARRIER_LOGOS[key], dot: CARRIER_LOGOS[key] ? undefined : DOTS.zinc })) },
      { key: 'payment' as const, icon: 'card' as IconName, label: live.paymentState, chips: this.payments.map(state => {
        const tone = PAYMENT_TONES[state];
        return chip('payment', state, this.payment(state), counts.paymentStatus[state] ?? 0, TONES[tone], { dot: DOTS[tone] });
      }) },
      ...(this.fiscalisation() ? [{ key: 'fiscal' as const, icon: 'receipt' as IconName, label: live.fiscalisation, chips: this.fiscalStates.map(state => {
        const tone = FISCAL_TONES[state];
        return chip('fiscal', state, this.fiscal(state), counts.fiscal?.[state] ?? 0, TONES[tone], { dot: DOTS[tone] });
      }) }] : []),
    ]).map(group => ({ ...group, active: picked[group.key].length > 0 }));
  });
  /** Pressed chips are filled and show a check mark, so the state never relies on colour alone. */
  protected chipClass(chip: Chip): string {
    const base = 'inline-flex min-h-7 items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:focus-visible:outline-blue-400 ';
    return base + (chip.on ? `border-transparent ${chip.pressed}`
      : 'border-zinc-300 bg-white text-zinc-700 hover:border-zinc-400 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:border-zinc-500 dark:hover:bg-zinc-800');
  }
  protected readonly columns = computed(() => {
    const copy = this.copy(), live = this.live();
    const column = (key: string, label: string, sort?: SortColumn, end = false, center = false) => ({ key, label, sort, end, center });
    return [
      column('source', live.channel, 'source'), column('order', copy.orders.order, 'createdAt'), column('customer', copy.orders.customer, 'customer'),
      column('status', copy.orders.status), column('payment', live.paymentState, 'paymentStatus'), column('carrier', live.carrier, 'carrier'),
      column('sms', live.sms.title),
      ...(this.fiscalisation() ? [column('fiscal', live.fiscalisation, undefined, false, true)] : []),
      column('items', copy.ordersPage.items, 'itemCount', true), column('total', copy.orders.total, 'total', true), column('actions', live.actions, undefined, true),
    ];
  });
  /** Clicking the sorted header flips its direction; another header starts in its natural direction. */
  protected sortBy(column: SortColumn): void {
    const current = this.sort();
    this.sort.set(current.column === column ? { column, direction: current.direction === 'asc' ? 'desc' : 'asc' } : { column, direction: DESC_FIRST.includes(column) ? 'desc' : 'asc' });
    void this.load(1);
  }
  protected ariaSort(column: SortColumn): 'ascending' | 'descending' | 'none' {
    const current = this.sort();
    return current.column !== column ? 'none' : current.direction === 'asc' ? 'ascending' : 'descending';
  }
  protected price(value: string, currency: string): string { return orderMoney(value, currency, this.locale.language()); }
  protected date(value: string | null): string { return orderDate(value, this.locale.language()); }
  /** Owner request 2026-11-01: the receipt date reads 12.10.2026 (Kyiv time) above its fiscal code, in every language. */
  protected receiptDate(value: string): string {
    return new Intl.DateTimeFormat('uk-UA', { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'Europe/Kyiv' }).format(new Date(value));
  }
  protected name(address: OrderAddress): string { return [address.first_name, address.last_name].filter(Boolean).join(' '); }
  protected lines(address: OrderAddress): string[] {
    return [address.company, address.address_1, address.address_2, [address.postcode, address.city].filter(Boolean).join(' '), address.state, address.country]
      .filter((value): value is string => !!value && !!value.trim());
  }

  protected nonZero(value: string): boolean { return Number(value) !== 0; }

  protected async load(page = 1): Promise<void> {
    const current = ++this.request;
    this.loading.set(true);
    this.error.set('');
    try {
      const picked = this.picked();
      const statuses = picked.status.length ? this.statusOptions().filter(option => picked.status.includes(option.key)).map(option => option.slug) : [];
      const columns = { paymentStatus: picked.payment.join(','), source: picked.source.join(','), carrier: picked.carrier.join(','), fiscal: picked.fiscal.join(',') };
      const { column: sort, direction } = this.sort();
      const data = await firstValueFrom(this.api.list({ page, search: this.search, statuses, columns, sort, direction }));
      if (current !== this.request) return;
      this.rows.set(data.orders);
      this.page.set(data.page);
      this.lastPage.set(data.lastPage);
      this.total.set(data.total);
      this.statusOptions.set(data.statuses);
      if (data.counts) this.counts.set(data.counts);
      this.fiscalisation.set(!!data.fiscalisation);
      this.snapshot.set(data.snapshot);
      this.fiscalComplete.set(data.fiscalComplete !== false);
      this.promMissing.set(!!data.unavailableSources?.includes('prom'));
      this.rozetkaMissing.set(!!data.unavailableSources?.includes('rozetka'));
      this.missing.set(data.unavailableSources ?? []);
      void this.loadSms(data.orders, current);
    } catch (e) {
      if (current === this.request) { this.rows.set([]); this.snapshot.set(undefined); this.fiscalComplete.set(true); this.error.set(this.message(e)); }
    } finally {
      if (current === this.request) this.loading.set(false);
    }
  }

  ngOnDestroy(): void { this.request++; }

  /** Enrich small batches after the table loads; stale page/search responses never update the current rows. */
  private async loadSms(orders: readonly OrderRow[], request: number): Promise<void> {
    for (let start = 0; start < orders.length && request === this.request; start += 3) {
      const batch = orders.slice(start, start + 3);
      let items: (Pick<OrderRow, 'id' | 'source' | 'account'> & { sms: NonNullable<OrderRow['sms']> })[];
      try { items = (await firstValueFrom(this.api.smsStatuses(batch))).items; }
      catch { items = batch.map(order => ({ ...order, sms: { state: 'unknown', count: 0, counts: {} } })); }
      if (request !== this.request) return;
      this.rows.update(rows => rows.map(order => {
        const result = items.find(item => this.rowKey(item as OrderRow) === this.rowKey(order));
        return result ? { ...order, sms: result.sms } : order;
      }));
    }
  }

  protected rowKey(order: OrderRow): string { return `${order.origin ?? order.source}:${order.account ?? ''}:${order.id}`; }

  /** Owner request 2026-11-01: completed, paid orders without a found receipt can get one by hand. */
  protected canLinkFiscal(order: OrderRow): boolean {
    return (order.fiscal === 'none' || order.fiscal == null) && order.statusKey === 'completed' && order.paymentStatus === 'paid';
  }

  protected startFiscal(order: OrderRow): void {
    this.fiscalInput = '';
    this.fiscalError.set('');
    this.fiscalEditing.set(this.rowKey(order));
  }

  protected cancelFiscal(): void { this.fiscalEditing.set(null); this.fiscalError.set(''); }

  protected async saveFiscal(order: OrderRow): Promise<void> {
    const code = this.fiscalInput.trim();
    if (!code) { this.fiscalError.set(this.live().fiscal_required); return; }
    this.fiscalBusy.set(true);
    this.fiscalError.set('');
    try {
      const result = await firstValueFrom(this.api.linkFiscal(order, code));
      this.updateRow(order, result);
      this.fiscalEditing.set(null);
    } catch (e) {
      const status = e instanceof HttpErrorResponse ? e.status : 0;
      const reason = e instanceof HttpErrorResponse ? (e.error as { code?: string } | null)?.code : undefined;
      const copy = this.live();
      this.fiscalError.set(reason === 'receipt_not_found' ? copy.fiscal_notFound : reason === 'receipt_already_linked' ? copy.fiscal_taken
        : status === 422 ? copy.fiscal_invalid : copy.fiscal_failed);
    } finally {
      this.fiscalBusy.set(false);
    }
  }

  protected async unlinkFiscal(order: OrderRow): Promise<void> {
    this.fiscalBusy.set(true);
    try {
      await firstValueFrom(this.api.unlinkFiscal(order));
      // The automatic match runs again on the next load; until then the order shows as without a receipt.
      this.updateRow(order, { fiscal: 'none', fiscalCode: null, fiscalDate: null, fiscalManual: false });
    } catch {
      this.fiscalError.set(this.live().fiscal_failed);
      this.fiscalEditing.set(this.rowKey(order));
    } finally {
      this.fiscalBusy.set(false);
    }
  }

  private updateRow(order: OrderRow, change: Partial<OrderRow>): void {
    const key = this.rowKey(order);
    this.rows.update(rows => rows.map(row => this.rowKey(row) === key ? { ...row, ...change } : row));
  }

  protected isOpen(order: OrderRow): boolean {
    const open = this.selected();
    return !!open && open.source === order.source && open.id === order.id;
  }

  /** Expands the order's details under its row; clicking an open order folds it again. */
  protected async open(order: OrderRow): Promise<void> {
    if (this.isOpen(order)) { this.close(); return; }
    this.detailError.set('');
    this.detailLoading.set(true);
    this.selected.set({ ...order, billing: {}, shipping: {}, paidAt: null, shippingTotal: '0', taxTotal: '0', discountTotal: '0', lines: [] });
    try {
      // The list row's source brands the details even when a detail response omits it.
      const details = await firstValueFrom(this.api.get(order));
      if (this.isOpen(order)) this.selected.set({ ...details, source: order.source, origin: order.origin, account: order.account, paymentStatus: order.paymentStatus });
    } catch (e) {
      if (this.isOpen(order)) this.detailError.set(e instanceof HttpErrorResponse && e.status === 404 ? this.live().notFound : this.message(e));
    } finally {
      // A slower response for an order that was folded or replaced leaves the current one alone.
      if (this.isOpen(order)) this.detailLoading.set(false);
    }
  }

  protected close(): void { this.selected.set(null); }

  private message(error: unknown): string {
    const copy = this.live();
    if (error instanceof HttpErrorResponse) {
      if (error.status === 401) return copy.signIn;
      if (error.status === 403) return copy.forbidden;
    }
    return copy.unavailable;
  }
}
