import { DOCUMENT } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, inject, input, signal, OnInit, OnDestroy } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { AiIntegrationsApi, type AiIntegration, type AiProvider, type AiSettingsInput } from '../../core/ai-integrations';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';

@Component({ selector: 'crm-ai-provider-settings', imports: [FormsModule, RouterLink], templateUrl: './provider-settings.html', styleUrl: './ai.css' })
export class AiProviderSettings implements OnInit, OnDestroy {
  readonly provider = input.required<AiProvider>();
  private readonly api = inject(AiIntegrationsApi);
  private readonly locale = inject(LocaleService);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].ai);
  protected readonly integration = signal<AiIntegration | null>(null);
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);
  protected readonly dirty = signal(false);
  protected readonly error = signal('');
  protected readonly notice = signal('');
  protected readonly models = signal<string[]>([]);
  protected readonly modelsLimited = signal(false);
  protected readonly confirmRemoval = signal(false);
  protected form: AiSettingsInput = { enabled: false, api_key: '', settings: {}, revision: 0 };
  constructor() {
    const document = inject(DOCUMENT);
    effect(() => { document.title = `${this.integration()?.name || this.copy().title} | CRM`; });
  }
  ngOnInit(): void { void this.load(); }
  ngOnDestroy(): void { this.form.api_key = ''; }
  protected async load(): Promise<void> {
    this.loading.set(true); this.error.set(''); this.form.api_key = '';
    try { this.accept(await firstValueFrom(this.api.get(this.provider()))); }
    catch { this.error.set(this.copy().loadError); }
    finally { this.loading.set(false); }
  }
  private accept(item: AiIntegration): void {
    this.integration.set(item);
    this.form = { enabled: item.enabled, settings: { ...item.settings }, api_key: '', revision: item.revision };
    this.dirty.set(false); this.confirmRemoval.set(false);
  }
  protected change(): void { this.dirty.set(true); this.notice.set(''); this.confirmRemoval.set(false); }
  protected fieldLabel(field: string): string { return this.copy().fields[field as 'organization' | 'project' | 'workspace']; }
  protected setField(field: string, value: string): void { this.form.settings[field] = value; this.change(); }
  protected async save(): Promise<void> {
    this.busy.set(true); this.error.set(''); this.notice.set('');
    try { const item = await firstValueFrom(this.api.save(this.provider(), this.form)); this.accept(item); this.models.set([]); this.notice.set(this.copy().saved); }
    catch (error) { this.form.api_key = ''; this.fail(error); }
    finally { this.busy.set(false); }
  }
  protected async test(): Promise<void> {
    this.busy.set(true); this.error.set(''); this.notice.set(''); this.models.set([]);
    try {
      const result = await firstValueFrom(this.api.test(this.provider()));
      this.integration.set(result.integration); this.models.set(result.models); this.modelsLimited.set(result.modelsLimited);
      if(result.status==='verified') this.notice.set(this.copy().testSuccess); else this.error.set(this.copy().testStates[result.status]);
    } catch (error) { this.fail(error); }
    finally { this.busy.set(false); }
  }
  protected async removeKey(): Promise<void> {
    const item = this.integration(); if(!item) return;
    this.busy.set(true); this.error.set(''); this.notice.set('');
    try { this.accept(await firstValueFrom(this.api.removeKey(item))); this.models.set([]); this.notice.set(this.copy().removed); }
    catch (error) { this.fail(error); }
    finally { this.busy.set(false); }
  }
  private fail(error: unknown): void {
    this.error.set(error instanceof HttpErrorResponse && error.status===409 ? this.copy().conflict : error instanceof HttpErrorResponse && error.status===422 ? this.copy().validationError : this.copy().saveError);
  }
  protected testedAt(value: string): string { return new Intl.DateTimeFormat(this.locale.language(), { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)); }
}
