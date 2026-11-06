import { Component, computed, inject, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { CrmTable } from '../../shared/table';
import { UI } from '../../shared/ui';

interface AuditPage { events: { id: number; action: string; actor: string; target: string; created_at: string }[]; page: number; lastPage: number; total: number; }
@Component({
  selector: 'crm-audit', imports: [CrmTable], host: { class: 'block w-full' },
  template: `
    <h1 [class]="ui.h1">{{ copy().title }}</h1><p [class]="ui.muted">{{ copy().intro }}</p>
    <button type="button" [class]="ui.secondary" [disabled]="loading()" (click)="load(page())">{{ copy().refresh }}</button>
    @if (failed()) { <p role="alert" [class]="ui.error">{{ copy().failed }}</p> }
    <section [class]="ui.card + ' mt-6 overflow-hidden'" [attr.aria-busy]="loading()"><div [class]="ui.tableWrap"><table crmTable [class]="ui.table">
      <thead><tr><th scope="col" [class]="ui.th">{{ copy().when }}</th><th scope="col" [class]="ui.th">{{ copy().actor }}</th><th scope="col" [class]="ui.th">{{ copy().action }}</th><th scope="col" [class]="ui.th">{{ copy().target }}</th></tr></thead>
      <tbody>@for (entry of events(); track entry.id) { <tr><td [class]="ui.td">{{ entry.created_at }}</td><td [class]="ui.td">{{ entry.actor }}</td><td [class]="ui.td"><code>{{ entry.action }}</code></td><td [class]="ui.td">{{ entry.target }}</td></tr> }
      @empty { <tr><td colspan="4" [class]="ui.td">{{ loading() ? copy().loading : copy().empty }}</td></tr> }</tbody>
    </table></div></section>
    <div class="mt-4 flex items-center gap-3"><button type="button" [class]="ui.secondary" [disabled]="loading() || page() <= 1" (click)="load(page() - 1)">{{ copy().previous }}</button><span>{{ page() }} / {{ lastPage() }}</span><button type="button" [class]="ui.secondary" [disabled]="loading() || page() >= lastPage()" (click)="load(page() + 1)">{{ copy().next }}</button></div>`,
})
export class Audit {
  private readonly http = inject(HttpClient);
  private readonly locale = inject(LocaleService);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].audit);
  protected readonly ui = UI;
  protected readonly events = signal<AuditPage['events']>([]);
  protected readonly page = signal(1);
  protected readonly lastPage = signal(1);
  protected readonly loading = signal(false);
  protected readonly failed = signal(false);
  constructor() { void this.load(1); }
  protected async load(page: number): Promise<void> {
    if (this.loading()) return;
    this.loading.set(true); this.failed.set(false);
    try {
      const data = await firstValueFrom(this.http.get<AuditPage>('/api/v1/audit-events', { params: { page } }));
      this.events.set(data.events); this.page.set(data.page); this.lastPage.set(data.lastPage);
    } catch { this.events.set([]); this.failed.set(true); }
    finally { this.loading.set(false); }
  }
}
