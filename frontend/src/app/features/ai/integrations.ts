import { StatusLabels } from '../../shared/status-labels';
import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AiIntegrationsApi, type AiIntegration } from '../../core/ai-integrations';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';

@Component({
  selector: 'crm-ai-integrations', imports: [RouterLink], host: { class: 'block w-full text-zinc-900 dark:text-zinc-100' },
  template: `
    <div class="page-heading box-border flex items-center justify-between mt-2 mb-6 mx-0 gap-6 max-md:items-start max-md:flex-col max-md:gap-4"><div class="box-border"><span class="eyebrow box-border block text-blue-700 dark:text-blue-300 text-xs mb-3">{{copy().rootOnly}}</span><h1 class="box-border text-2xl font-medium tracking-tight mt-0 mb-3 mx-0 max-md:text-2xl">{{copy().title}}</h1><p class="box-border text-zinc-600 dark:text-zinc-400 text-sm leading-relaxed mt-0 mb-4 mx-0">{{copy().intro}}</p></div></div>
    <p class="security-note box-border text-zinc-600 dark:text-zinc-400 text-sm leading-relaxed mt-0 mb-6 bg-zinc-100 dark:bg-zinc-800 rounded-md py-3 px-4 mx-0 border border-solid border-zinc-200 dark:border-zinc-800 max-md:py-3 max-md:px-4">{{copy().security}}</p>
    @if(loading()){<p role="status" class="box-border text-zinc-600 dark:text-zinc-400 text-sm leading-relaxed mt-0 mb-4 mx-0">{{copy().loading}}</p>}
    @if(failed()){<p role="alert" class="box-border text-zinc-600 dark:text-zinc-400 text-sm leading-relaxed mt-0 mb-4 mx-0">{{copy().loadError}}</p><button class="secondary box-border text-xs cursor-pointer rounded-md bg-zinc-100 dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 py-2.5 px-3 border border-solid border-zinc-200 dark:border-zinc-800 focus-visible:outline-2 focus-visible:outline-blue-600 focus-visible:dark:outline-blue-400 focus-visible:outline-offset-2 disabled:cursor-default disabled:opacity-50" (click)="load()">{{copy().retry}}</button>}
    <div class="provider-grid box-border grid grid-cols-3 gap-5 max-xl:grid-cols-1">
      @for(item of integrations(); track item.provider){
        <a class="provider-card box-border text-zinc-900 dark:text-zinc-100 block no-underline rounded-xl bg-white dark:bg-zinc-900 transition-colors duration-150 p-6 border border-solid border-zinc-200 dark:border-zinc-800 focus-visible:outline-2 focus-visible:outline-blue-600 focus-visible:dark:outline-blue-400 focus-visible:outline-offset-2 hover:bg-zinc-100 hover:dark:bg-zinc-800 max-xl:p-5" [routerLink]="['/root/ai-integrations',item.provider]">
          <div class="card-top box-border flex justify-between items-center mb-6 gap-3 max-xl:mb-4"><span class="provider-mark box-border grid place-items-center w-12 h-12 rounded-lg bg-zinc-100 dark:bg-zinc-800 text-xl text-blue-700 dark:text-blue-300 border border-solid border-zinc-200 dark:border-zinc-800" [attr.data-provider]="item.provider">{{initials[item.provider]}}</span><span class="state box-border text-xs rounded-md text-zinc-600 dark:text-zinc-400 whitespace-nowrap py-1.5 px-2 border border-solid border-zinc-200 dark:border-zinc-800 [&.enabled]:text-emerald-700 [&.enabled]:dark:text-emerald-300" [class.enabled]="item.enabled">{{item.enabled?copy().enabled:copy().disabled}}</span></div>
          <h2 class="box-border font-medium text-lg mt-0 mb-3 mx-0">{{item.name}}</h2><p class="box-border text-zinc-600 dark:text-zinc-400 text-sm leading-relaxed mt-0 mb-4 mx-0">{{copy().descriptions[item.provider]}}</p>
          <dl class="box-border text-xs my-5 mx-0"><div class="box-border flex justify-between border-b border-b-zinc-200 dark:border-b-zinc-800 py-2 px-0 gap-4"><dt class="box-border text-zinc-600 dark:text-zinc-400">{{copy().apiKey}}</dt><dd class="box-border wrap-anywhere text-right m-0">@if(item.keyPreview){<code class="key-preview box-border text-sm text-zinc-900 dark:text-zinc-100 tracking-wide wrap-anywhere inline-block w-fit rounded-md bg-zinc-100 dark:bg-zinc-800 py-1.5 px-2.5 border border-solid border-zinc-200 dark:border-zinc-800">{{item.keyPreview}}</code>}@else{ {{item.hasKey?copy().keySaved:copy().keyMissing}} }</dd></div><div class="box-border flex justify-between border-b border-b-zinc-200 dark:border-b-zinc-800 py-2 px-0 gap-4"><dt class="box-border text-zinc-600 dark:text-zinc-400">{{copy().defaultModel}}</dt><dd class="box-border wrap-anywhere text-right m-0">{{item.settings['model']||copy().notSelected}}</dd></div><div class="box-border flex justify-between border-b border-b-zinc-200 dark:border-b-zinc-800 py-2 px-0 gap-4"><dt class="box-border text-zinc-600 dark:text-zinc-400">{{copy().verification}}</dt><dd class="box-border wrap-anywhere text-right m-0">{{labels.label('ai', item.testStatus)}}</dd></div></dl>
          <span class="card-action box-border flex justify-between items-center text-blue-700 dark:text-blue-300 text-sm pt-3">{{copy().configure}} <span aria-hidden="true" class="box-border">→</span></span>
        </a>
      }
    </div>
    <p class="help-note box-border text-zinc-600 dark:text-zinc-400 text-sm leading-relaxed mt-6 mb-4 mx-0">{{copy().scope}}</p>
  `,
})
export class AiIntegrations {
  protected readonly labels = inject(StatusLabels);
  private readonly api = inject(AiIntegrationsApi);
  private readonly locale = inject(LocaleService);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].ai);
  protected readonly integrations = signal<AiIntegration[]>([]);
  protected readonly loading = signal(true);
  protected readonly failed = signal(false);
  protected readonly initials = { openai: 'O', anthropic: 'A', gemini: 'G' };
  constructor() { const document = inject(DOCUMENT); effect(() => { document.title = `${this.copy().title} | CRM`; }); this.load(); }
  protected load(): void {
    this.loading.set(true); this.failed.set(false);
    this.api.list().subscribe({ next: items => { this.integrations.set(items); this.loading.set(false); }, error: () => { this.failed.set(true); this.loading.set(false); } });
  }
}
