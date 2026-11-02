import { StatusLabels } from '../../shared/status-labels';
import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, ElementRef, inject, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { firstValueFrom } from 'rxjs';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { StoreApi, type Product, type ProductDetails, type ProductFilters, type ProductStock } from '../../core/store';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { orderMoney } from '../../shared/order-format';
import { CrmTable } from '../../shared/table';
import { ToneBadge } from '../../shared/tone-badge';
import { UI, type Tone } from '../../shared/ui';

const STOCK_TONES: Record<string, Tone> = { instock: 'green', outofstock: 'red', onbackorder: 'amber' };
const STOCK_STATUSES = ['instock', 'outofstock', 'onbackorder'] as const;
const TYPES = ['simple', 'variable', 'grouped', 'external'] as const;

// Live, read-only WooCommerce catalog: products, stock, images and variations.
@Component({
  selector: 'crm-products',
  imports: [FormsModule, Icon, CrmTable, ToneBadge],
  templateUrl: './products.html',
  host: { class: 'block w-full' },
})
export class Products {
  protected readonly labels = inject(StatusLabels);
  private readonly api = inject(StoreApi);
  private readonly locale = inject(LocaleService);
  protected readonly ui = UI;
  protected readonly stockStatuses = STOCK_STATUSES;
  protected readonly types = TYPES;
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected readonly text = computed(() => TRANSLATIONS[this.locale.language()].store.products);
  protected readonly rows = signal<Product[]>([]);
  protected readonly currency = signal('');
  protected readonly loading = signal(true);
  protected readonly error = signal(false);
  protected readonly lastPage = signal(1);
  protected readonly total = signal(0);
  protected readonly selected = signal<ProductDetails | null>(null);
  protected readonly detailLoading = signal(false);
  protected readonly detailError = signal(false);
  protected filters: ProductFilters = { page: 1, search: '', stock_status: '', type: '' };
  private request = 0;
  private opener: HTMLElement | null = null;
  private readonly drawerClose = viewChild<ElementRef<HTMLButtonElement>>('drawerClose');

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { document.title = `${this.copy().nav.products} | ${branding.name()} CRM`; });
    effect(() => this.drawerClose()?.nativeElement.focus());
    void this.load(1);
  }

  protected price(value: string, currency = this.currency()): string { return value === '' ? '—' : orderMoney(value, currency, this.locale.language()); }
  protected stockTone(status: string): Tone { return STOCK_TONES[status] ?? 'zinc'; }
  protected stockLabel(status: string): string { return this.labels.label('stock', status); }
  protected typeLabel(type: string): string { return this.text().types[type as typeof TYPES[number]] ?? type; }
  protected quantity(item: ProductStock): string { return item.manageStock && item.stockQuantity !== null ? String(item.stockQuantity) : this.text().notTracked; }
  protected count(template: string, value: number): string { return template.replace('{count}', String(value)); }

  protected async load(page: number): Promise<void> {
    const id = ++this.request;
    this.filters.page = page;
    this.loading.set(true);
    this.error.set(false);
    try {
      const result = await firstValueFrom(this.api.products({ ...this.filters }));
      if (id !== this.request) return;
      this.rows.set(result.products);
      this.currency.set(result.currency);
      this.lastPage.set(result.lastPage);
      this.total.set(result.total);
    } catch {
      if (id === this.request) this.error.set(true);
    } finally {
      if (id === this.request) this.loading.set(false);
    }
  }

  protected async open(product: Product, event: Event): Promise<void> {
    this.opener = event.currentTarget as HTMLElement;
    this.detailError.set(false);
    this.detailLoading.set(true);
    this.selected.set({ ...product, currency: this.currency(), variations: [] });
    try { this.selected.set(await firstValueFrom(this.api.product(product.id))); }
    catch { this.detailError.set(true); }
    finally { this.detailLoading.set(false); }
  }

  protected close(): void {
    this.selected.set(null);
    this.opener?.focus();
  }
}
