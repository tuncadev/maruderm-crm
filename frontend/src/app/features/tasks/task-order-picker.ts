import { Component, computed, DestroyRef, inject, input, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import type { Subscription } from 'rxjs';
import { Auth } from '../../core/auth';
import { LocaleService } from '../../core/locale';
import { OrdersApi } from '../../core/orders';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { UI } from '../../shared/ui';
import type { TaskOrder } from './task-model';

@Component({
  selector: 'crm-task-order-picker', imports: [FormsModule, Icon],
  template: `
    <div class="rounded-xl border border-zinc-300 bg-zinc-50 p-4 dark:border-zinc-600 dark:bg-zinc-950">
      <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="flex items-center gap-2 font-semibold"><crm-icon name="cart" />{{ copy().addOrder }}</h3><span [class]="ui.sampleBadge">{{ live ? copy().readOnlyOrders : copy().sampleOrders }}</span></div>
      <p [class]="ui.muted + ' mt-2'">{{ live ? copy().orderHint : copy().sampleOrderHint }}</p>
      @if (selected(); as order) { <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-blue-400 bg-blue-50 p-3 dark:border-blue-500 dark:bg-blue-950"><div><span class="block text-xs font-medium text-blue-800 dark:text-blue-200">{{ copy().selectedOrder }}</span><span class="font-semibold">#{{ order.number }}</span><span [class]="ui.muted + ' ms-2'">{{ order.source }}@if (order.account) { / {{ order.account }} }</span></div><button type="button" [class]="ui.small" (click)="chosen.emit(null)">{{ copy().removeOrder }}</button></div> }
      <div class="relative mt-4">
        <label for="task-order-search" [class]="ui.label">{{ copy().searchOrders }}</label>
        <input id="task-order-search" [class]="ui.field" [ngModel]="search" (ngModelChange)="searchChanged($event)" [ngModelOptions]="{standalone: true}" [placeholder]="copy().searchOrders" maxlength="100" autocomplete="off" role="combobox" aria-autocomplete="list" aria-haspopup="listbox" [attr.aria-expanded]="open()" aria-controls="task-order-results" aria-describedby="task-order-search-hint" [attr.aria-activedescendant]="open() && active() >= 0 ? 'task-order-option-' + active() : null" (keydown)="keydown($event)" (focus)="focus()" (blur)="open.set(false)">
        <p id="task-order-search-hint" [class]="ui.faint + ' mt-2'">{{ copy().autocompleteHint }}</p>
        @if (open()) {
          <div class="absolute start-0 top-full z-20 mt-1 w-full overflow-hidden rounded-lg border border-zinc-400 bg-white shadow-lg dark:border-zinc-600 dark:bg-zinc-900">
            @if (loading() || error() || !orders().length) { <p class="px-4 py-3 text-sm text-zinc-700 dark:text-zinc-200">{{ loading() ? copy().loadingOrders : error() ? copy().ordersError : copy().noOrders }}</p> }
            <ul id="task-order-results" role="listbox" [attr.aria-label]="copy().searchOrders" [attr.aria-busy]="loading()">
              @for (order of orders(); track key(order); let i = $index) {
                <li role="presentation"><button type="button" role="option" [id]="'task-order-option-' + i" tabindex="-1" [attr.aria-selected]="active() === i" class="flex min-h-12 w-full items-center justify-between gap-3 border-b border-zinc-200 px-4 py-3 text-start text-sm last:border-b-0 hover:bg-blue-50 aria-selected:bg-blue-50 aria-selected:text-blue-900 dark:border-zinc-700 dark:hover:bg-blue-950 dark:aria-selected:bg-blue-950 dark:aria-selected:text-blue-100" (pointerdown)="$event.preventDefault()" (click)="choose(order)"><span class="flex min-w-0 flex-wrap items-center gap-2"><crm-icon name="cart" class="size-4" /><strong class="wrap-anywhere">#{{ order.number }}</strong><span [class]="ui.muted">{{ order.source }}@if (order.account) { / {{ order.account }} }</span></span><span class="shrink-0 font-medium text-blue-700 dark:text-blue-300">{{ copy().selectOrder }}</span></button></li>
              }
            </ul>
          </div>
        }
        <p role="status" aria-live="polite" class="sr-only">{{ loading() ? copy().loadingOrders : error() ? copy().ordersError : searched() ? (orders().length ? copy().resultsFound.replace('{count}', '' + orders().length) : copy().noOrders) : '' }}</p>
      </div>
    </div>`, host: { class: 'block' },
})
export class TaskOrderPicker {
  readonly selected = input<TaskOrder | null>(null);
  readonly chosen = output<TaskOrder | null>();
  protected readonly ui = UI;
  private readonly locale = inject(LocaleService);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].tasks);
  private readonly auth = inject(Auth);
  private readonly api = inject(OrdersApi);
  protected readonly live = this.auth.isRoot() || this.auth.primaryRole() === 'administrator';
  protected readonly orders = signal<TaskOrder[]>([]);
  protected readonly loading = signal(false);
  protected readonly error = signal(false);
  protected readonly searched = signal(false);
  protected readonly open = signal(false);
  protected readonly active = signal(-1);
  protected search = '';
  private timer?: ReturnType<typeof setTimeout>;
  private subscription?: Subscription;
  constructor() { inject(DestroyRef).onDestroy(() => this.cancel()); }
  protected key(order: TaskOrder): string { return `${order.source}:${order.account || 0}:${order.id}`; }
  protected searchChanged(value: string): void {
    this.search = value; this.cancel(); this.orders.set([]); this.error.set(false); this.searched.set(false); this.active.set(-1);
    const query = value.trim().replace(/^#/, '').trim();
    this.open.set(query.length >= 2); this.loading.set(query.length >= 2);
    if (query.length < 2) return;
    this.timer = setTimeout(() => this.load(query), 300);
  }
  protected focus(): void { if (this.search.trim().replace(/^#/, '').trim().length >= 2) this.open.set(true); }
  protected choose(order: TaskOrder): void { this.cancel(); this.loading.set(false); this.chosen.emit(order); this.open.set(false); this.active.set(-1); }
  protected keydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); this.open.set(false); this.active.set(-1); }
    else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      if (!this.orders().length) return;
      this.open.set(true);
      const count = this.orders().length;
      this.active.set(event.key === 'ArrowDown' ? (this.active() + 1) % count : (this.active() < 0 ? count - 1 : (this.active() + count - 1) % count));
    } else if (event.key === 'Enter') {
      event.preventDefault();
      const order = this.orders()[Math.max(0, this.active())];
      if (this.open() && order) this.choose(order);
    }
  }
  private cancel(): void { clearTimeout(this.timer); this.subscription?.unsubscribe(); }
  private load(query: string): void {
    if (this.live) {
      // Use the endpoint's smallest valid page; relevance is ranked before pagination.
      this.subscription = this.api.list({ perPage: 10, search: query, sort: 'relevance' }).subscribe({
        next: data => { this.orders.set(data.orders.slice(0, 3).map(({ id, number, source, account }) => ({ id, number, source, account }))); this.loading.set(false); this.searched.set(true); },
        error: () => { this.error.set(true); this.loading.set(false); },
      });
    } else {
      const needle = query.toLowerCase();
      this.orders.set([401, 402, 403].map(id => ({ id, number: `DEMO-${id}`, source: 'woocommerce', sample: true })).filter(o => o.number.toLowerCase().includes(needle)).sort((a, b) => a.number.localeCompare(b.number)).slice(0, 3));
      this.loading.set(false); this.searched.set(true);
    }
  }
}
