import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AiIntegrationsApi, type AiIntegration } from '../../core/ai-integrations';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';

@Component({
  selector: 'crm-ai-integrations', imports: [RouterLink], host: { class: 'block text-root-text [--key-ink:#795000] [--key-surface:#fff3c5] [--key-border:#d6b24b] [--key-glow:#dbb23b38] [[data-theme=night]_&]:[--key-ink:#ffe6a0] [[data-theme=night]_&]:[--key-surface:#51492f] [[data-theme=night]_&]:[--key-border:#a78b49] [[data-theme=night]_&]:[--key-glow:#efc65935]' },
  template: `
    <div class="page-heading box-border flex items-center justify-between mt-2 mb-7 mx-[0] gap-6 max-[700.01px]:items-start max-[700.01px]:flex-col max-[700.01px]:gap-[15px]"><div class="box-border"><span class="eyebrow box-border block text-root-accent text-[11px] mb-3">{{copy().rootOnly}}</span><h1 class="box-border text-[clamp(27px,3vw,36px)] font-medium tracking-[-1px] mt-0 mb-3 mx-[0] max-[700.01px]:text-[27px]">{{copy().title}}</h1><p class="box-border text-root-muted text-[13px] leading-[1.7] mt-0 mb-4 mx-[0]">{{copy().intro}}</p></div></div>
    <p class="security-note box-border text-root-muted text-[13px] leading-[1.7] mt-0 mb-6.5 bg-theme-soft rounded-[7px] py-3.5 px-4.5 mx-[0] [border-width:1px] border-solid border-root-line max-[700.01px]:py-3 max-[700.01px]:px-[15px]">{{copy().security}}</p>
    @if(loading()){<p role="status" class="box-border text-root-muted text-[13px] leading-[1.7] mt-0 mb-4 mx-[0]">{{copy().loading}}</p>}
    @if(failed()){<p role="alert" class="box-border text-root-muted text-[13px] leading-[1.7] mt-0 mb-4 mx-[0]">{{copy().loadError}}</p><button class="secondary box-border [font-family:inherit] [-webkit-tap-highlight-color:transparent] [font-weight:inherit] [font-style:inherit] text-[12px] leading-[inherit] cursor-pointer rounded-[5px] bg-theme-soft text-root-text py-2.5 px-3.5 [border-width:1px] border-solid border-root-line [&:focus-visible]:[outline:2px_solid_var(--root-accent)] [&:focus-visible]:outline-offset-[4px] [&:disabled]:cursor-default [&:disabled]:opacity-[.55]" (click)="load()">{{copy().retry}}</button>}
    <div class="provider-grid box-border grid grid-cols-[repeat(3,minmax(0,1fr))] gap-5 max-[1150.01px]:grid-cols-[1fr]">
      @for(item of integrations(); track item.provider){
        <a class="provider-card box-border [-webkit-tap-highlight-color:transparent] text-root-text underline-offset-[4px] block no-underline rounded-[10px] bg-root-panel [transition:background_.15s] p-[25px] [border-width:1px] border-solid border-root-line [&:focus-visible]:[outline:2px_solid_var(--root-accent)] [&:focus-visible]:outline-offset-[4px] [&:hover]:bg-theme-soft max-[1150.01px]:p-5.5" [routerLink]="['/root/ai-integrations',item.provider]">
          <div class="card-top box-border flex justify-between items-center mb-[25px] gap-3.5 max-[1150.01px]:mb-4.5"><span class="provider-mark box-border grid place-items-center w-[45px] h-[45px] rounded-[11px] bg-theme-soft text-[22px] text-root-accent [border-width:1px] border-solid border-root-line" [attr.data-provider]="item.provider">{{initials[item.provider]}}</span><span class="state box-border text-[11px] rounded-[5px] text-root-muted whitespace-nowrap py-1.5 px-[9px] [border-width:1px] border-solid border-root-line [&.enabled]:text-theme-positive" [class.enabled]="item.enabled">{{item.enabled?copy().enabled:copy().disabled}}</span></div>
          <h2 class="box-border font-medium text-[18px] mt-0 mb-3 mx-[0]">{{item.name}}</h2><p class="box-border text-root-muted text-[13px] leading-[1.7] mt-0 mb-4 mx-[0]">{{copy().descriptions[item.provider]}}</p>
          <dl class="box-border text-[12px] my-5.5 mx-[0]"><div class="box-border flex justify-between [border-bottom-width:1px] [border-bottom-style:solid] border-b-root-line py-[9px] px-[0] gap-4"><dt class="box-border text-root-muted">{{copy().apiKey}}</dt><dd class="box-border [overflow-wrap:anywhere] text-right m-[0]">@if(item.keyPreview){<code class="key-preview box-border [font-family:monospace] text-[13px] text-key-ink tracking-[.5px] [overflow-wrap:anywhere] inline-block w-fit rounded-[6px] bg-key-surface [box-shadow:0_0_15px_var(--key-glow)] [text-shadow:0_0_8px_var(--key-glow)] py-[7px] px-[11px] [border-width:1px] border-solid border-key-border">{{item.keyPreview}}</code>}@else{ {{item.hasKey?copy().keySaved:copy().keyMissing}} }</dd></div><div class="box-border flex justify-between [border-bottom-width:1px] [border-bottom-style:solid] border-b-root-line py-[9px] px-[0] gap-4"><dt class="box-border text-root-muted">{{copy().defaultModel}}</dt><dd class="box-border [overflow-wrap:anywhere] text-right m-[0]">{{item.settings['model']||copy().notSelected}}</dd></div><div class="box-border flex justify-between [border-bottom-width:1px] [border-bottom-style:solid] border-b-root-line py-[9px] px-[0] gap-4"><dt class="box-border text-root-muted">{{copy().verification}}</dt><dd class="box-border [overflow-wrap:anywhere] text-right m-[0]">{{copy().testStates[item.testStatus]}}</dd></div></dl>
          <span class="card-action box-border flex justify-between items-center text-root-accent text-[13px] pt-3">{{copy().configure}} <span aria-hidden="true" class="box-border">→</span></span>
        </a>
      }
    </div>
    <p class="help-note box-border text-root-muted text-[13px] leading-[1.7] mt-6 mb-4 mx-[0]">{{copy().scope}}</p>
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
