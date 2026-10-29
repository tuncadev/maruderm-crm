import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AiIntegrationsApi, type AiIntegration } from '../../core/ai-integrations';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';

@Component({
  selector: 'crm-ai-integrations', imports: [RouterLink], styleUrl: './ai.css',
  template: `
    <div class="page-heading"><div><span class="eyebrow">{{copy().rootOnly}}</span><h1>{{copy().title}}</h1><p>{{copy().intro}}</p></div></div>
    <p class="security-note">{{copy().security}}</p>
    @if(loading()){<p role="status">{{copy().loading}}</p>}
    @if(failed()){<p role="alert">{{copy().loadError}}</p><button class="secondary" (click)="load()">{{copy().retry}}</button>}
    <div class="provider-grid">
      @for(item of integrations(); track item.provider){
        <a class="provider-card" [routerLink]="['/root/ai-integrations',item.provider]">
          <div class="card-top"><span class="provider-mark" [attr.data-provider]="item.provider">{{initials[item.provider]}}</span><span class="state" [class.enabled]="item.enabled">{{item.enabled?copy().enabled:copy().disabled}}</span></div>
          <h2>{{item.name}}</h2><p>{{copy().descriptions[item.provider]}}</p>
          <dl><div><dt>{{copy().apiKey}}</dt><dd>@if(item.keyPreview){<code class="key-preview">{{item.keyPreview}}</code>}@else{ {{item.hasKey?copy().keySaved:copy().keyMissing}} }</dd></div><div><dt>{{copy().defaultModel}}</dt><dd>{{item.settings['model']||copy().notSelected}}</dd></div><div><dt>{{copy().verification}}</dt><dd>{{copy().testStates[item.testStatus]}}</dd></div></dl>
          <span class="card-action">{{copy().configure}} <span aria-hidden="true">→</span></span>
        </a>
      }
    </div>
    <p class="help-note">{{copy().scope}}</p>
  `,
})
export class AiIntegrations {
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
