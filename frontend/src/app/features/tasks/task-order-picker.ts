import { Component, computed, inject, input, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { firstValueFrom } from 'rxjs';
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
      <div class="mt-4 flex flex-wrap gap-2"><label class="min-w-0 flex-1"><span class="sr-only">{{ copy().searchOrders }}</span><input [class]="ui.field" [(ngModel)]="search" [ngModelOptions]="{standalone: true}" [placeholder]="copy().searchOrders" (keydown.enter)="$event.preventDefault(); load(1)"></label><button type="button" [class]="ui.secondary" (click)="load(1)" [disabled]="loading()">{{ copy().findOrders }}</button></div>
      @if (error()) { <p role="alert" [class]="ui.error">{{ copy().ordersError }}</p> }
      <div role="status" class="mt-3 text-sm" [attr.aria-busy]="loading()">@if (loading()) { {{ copy().loadingOrders }} } @else if (searched() && !orders().length && !error()) { {{ copy().noOrders }} }</div>
      <ul class="mt-2 space-y-2">@for (order of orders(); track key(order)) { <li><button type="button" [class]="ui.secondary + ' w-full justify-between text-start aria-pressed:border-blue-600 aria-pressed:bg-blue-50 dark:aria-pressed:border-blue-400 dark:aria-pressed:bg-blue-950'" [attr.aria-pressed]="selected() && key(selected()!) === key(order)" (click)="chosen.emit(order)"><span class="flex flex-wrap items-center gap-2"><crm-icon name="cart" class="size-4" /><strong>#{{ order.number }}</strong><span [class]="ui.muted">{{ order.source }}@if (order.account) { / {{ order.account }} }</span></span>@if (selected() && key(selected()!) === key(order)) { <crm-icon name="checkCircle" /> } @else { <span>{{ copy().selectOrder }}</span> }</button></li> }</ul>
      @if (lastPage() > 1) { <div class="mt-3 flex flex-wrap items-center justify-between gap-2"><button type="button" [class]="ui.small" (click)="load(page() - 1)" [disabled]="loading() || page() === 1">{{ copy().previous }}</button><span class="text-sm">{{ copy().page.replace('{page}', '' + page()).replace('{total}', '' + lastPage()) }}</span><button type="button" [class]="ui.small" (click)="load(page() + 1)" [disabled]="loading() || page() === lastPage()">{{ copy().next }}</button></div> }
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
  protected readonly page = signal(1);
  protected readonly lastPage = signal(1);
  protected search = '';
  private request = 0;
  protected key(order: TaskOrder): string { return `${order.source}:${order.account || 0}:${order.id}`; }
  protected async load(page: number): Promise<void> {
    const request = ++this.request;
    this.loading.set(true); this.error.set(false); this.searched.set(true); this.orders.set([]);
    try {
      if (this.live) {
        const data = await firstValueFrom(this.api.list({ page, perPage: 5, search: this.search }));
        if (request !== this.request) return;
        this.orders.set(data.orders.map(({ id, number, source, account }) => ({ id, number, source, account })));
        this.page.set(data.page); this.lastPage.set(data.lastPage);
      } else {
        this.orders.set([401, 402, 403].map(id => ({ id, number: `DEMO-${id}`, source: 'woocommerce', sample: true })).filter(o => o.number.toLowerCase().includes(this.search.toLowerCase())));
        this.page.set(1); this.lastPage.set(1);
      }
    } catch { if (request === this.request) this.error.set(true); }
    finally { if (request === this.request) this.loading.set(false); }
  }
}
