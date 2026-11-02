import { StatusLabels } from '../../shared/status-labels';
import { DOCUMENT } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { afterNextRender, Component, computed, effect, inject, Injector, input, signal, OnInit, OnDestroy } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { AiIntegrationsApi, type AiIntegration, type AiProvider, type AiSettingsInput } from '../../core/ai-integrations';
import { ConnectionsHealth } from '../../core/connections';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';

@Component({ selector: 'crm-ai-provider-settings', imports: [FormsModule, RouterLink], templateUrl: './provider-settings.html', host: { class: 'block w-full text-zinc-900 dark:text-zinc-100' } })
export class AiProviderSettings implements OnInit, OnDestroy {
  protected readonly labels = inject(StatusLabels);
  readonly provider = input.required<AiProvider>();
  /** Rendered inside the Integrations hub panel: no page header. */
  readonly embedded = input(false);
  private readonly api = inject(AiIntegrationsApi);
  private readonly locale = inject(LocaleService);
  private readonly document = inject(DOCUMENT);
  private readonly injector = inject(Injector);
  private readonly connections = inject(ConnectionsHealth);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].ai);
  protected readonly integration = signal<AiIntegration | null>(null);
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);
  protected readonly dirty = signal(false);
  protected readonly error = signal('');
  protected readonly notice = signal('');
  protected readonly models = signal<string[]>([]);
  private readonly modelReasoning = signal<Record<string, string[]>>({});
  protected readonly editingFields = signal<string[]>([]);
  protected form: AiSettingsInput = { enabled: false, api_key: '', settings: {}, revision: 0 };
  constructor() {
    const document = inject(DOCUMENT);
    effect(() => { if (!this.embedded()) document.title = `${this.integration()?.name || this.copy().title} | CRM`; });
  }
  ngOnInit(): void { void this.load(); }
  ngOnDestroy(): void { this.form.api_key = ''; }
  protected async load(): Promise<void> {
    this.loading.set(true); this.error.set(''); this.form.api_key = ''; this.models.set([]); this.modelReasoning.set({});
    try {
      this.accept(await firstValueFrom(this.api.get(this.provider())));
      if (this.integration()?.hasKey) await this.test(true);
    }
    catch { this.error.set(this.copy().loadError); }
    finally { this.loading.set(false); }
  }
  private accept(item: AiIntegration): void {
    this.integration.set(item);
    this.form = { enabled: item.enabled, settings: { ...item.settings }, api_key: '', revision: item.revision };
    this.dirty.set(false);
    this.editingFields.set([]);
  }
  protected change(): void { this.dirty.set(true); this.notice.set(''); }
  protected fieldLabel(field: string): string { return this.copy().fields[field as 'organization' | 'project' | 'workspace']; }
  protected editField(field: string): void {
    this.editingFields.update(fields => [...fields, field]);
    this.focusField(field);
  }
  private focusField(field: string): void {
    afterNextRender(() => this.document.getElementById('ai-' + field)?.focus(), { injector: this.injector });
  }
  protected maskedValue(value: string | number | boolean): string {
    const text = String(value);
    return text.length > 6 ? text.slice(0, 3) + '••••••••' + text.slice(-3) : '••••••••';
  }
  protected setField(field: string, value: string | boolean): void {
    if (field === 'model' && this.form.settings['model'] !== value) this.form.settings['reasoning_effort'] = '';
    this.form.settings[field] = value; this.change();
  }
  protected reasoningLevels(): string[] {
    const model = String(this.form.settings['model'] || '');
    return this.modelReasoning()[model] ?? (this.integration()?.settings['model'] === model ? this.integration()?.reasoningLevels ?? [] : []);
  }
  protected reasoningIndex(): number { return Math.max(0, ['', ...this.reasoningLevels()].indexOf(String(this.form.settings['reasoning_effort'] || ''))); }
  protected reasoningLabel(level: string): string { return this.copy().reasoningLabels[(level || 'default') as 'default' | 'none' | 'minimal' | 'low' | 'medium' | 'high' | 'xhigh' | 'max']; }
  protected setReasoning(index: number): void { this.form.settings['reasoning_effort'] = ['', ...this.reasoningLevels()][index] ?? ''; this.change(); }
  protected async save(): Promise<void> {
    this.busy.set(true); this.error.set(''); this.notice.set('');
    try {
      const current = this.integration();
      const refresh = !!this.form.api_key || current?.fields.some(field => this.form.settings[field] !== current.settings[field]);
      const item = await firstValueFrom(this.api.save(this.provider(), this.form));
      this.accept(item);
      if (refresh && item.hasKey) await this.test(true);
      if (!this.error()) this.notice.set(this.copy().saved);
    }
    catch (error) { this.form.api_key = ''; this.fail(error); }
    finally { this.busy.set(false); void this.connections.load(); }
  }
  protected async test(quiet = false): Promise<void> {
    this.busy.set(true); this.error.set(''); this.notice.set(''); this.models.set([]);
    try {
      const result = await firstValueFrom(this.api.test(this.provider()));
      this.integration.set(result.integration); this.models.set(result.models); this.modelReasoning.set(result.modelReasoning);
      if(result.status==='verified') { if(!quiet) this.notice.set(this.copy().testSuccess); } else this.error.set(this.labels.label('ai', result.status));
    } catch (error) { this.fail(error); }
    finally { this.busy.set(false); void this.connections.load(); }
  }
  protected async removeKey(): Promise<void> {
    const item = this.integration(); if(!item) return;
    this.busy.set(true); this.error.set(''); this.notice.set('');
    try { this.accept(await firstValueFrom(this.api.removeKey(item))); this.models.set([]); this.modelReasoning.set({}); this.notice.set(this.copy().removed); this.focusField('key'); }
    catch (error) { this.fail(error); }
    finally { this.busy.set(false); void this.connections.load(); }
  }
  private fail(error: unknown): void {
    this.error.set(error instanceof HttpErrorResponse && error.status===409 ? this.copy().conflict : error instanceof HttpErrorResponse && error.status===422 ? this.copy().validationError : this.copy().saveError);
  }
  protected testedAt(value: string): string { return new Intl.DateTimeFormat(this.locale.language(), { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)); }
}
