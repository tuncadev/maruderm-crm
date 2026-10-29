import { Component, computed, inject } from '@angular/core';
import { Appearance } from '../core/appearance';
import { LocaleService } from '../core/locale';
import { TRANSLATIONS } from '../../i18n/catalog';
import { Icon } from './icon';

@Component({
  selector: 'crm-theme-switch',
  imports: [Icon],
  template: `<div role="group" [attr.aria-label]="copy().appearance" class="box-border flex rounded-[9px] bg-panel p-[3px] [border-width:1px] border-solid border-line gap-0.5">
    <button type="button" [attr.aria-pressed]="appearance.mode() === 'day'" [attr.aria-label]="copy().day" [title]="copy().day" (click)="appearance.set('day')" class="box-border [font-family:inherit] [-webkit-tap-highlight-color:transparent] flex items-center rounded-[6px] bg-transparent text-muted [font-weight:inherit] [font-style:inherit] text-[12px] leading-[inherit] cursor-pointer py-[7px] px-[9px] [border-width:0] border-none border-current gap-1.5 [&:focus-visible]:[outline:2px_solid_var(--accent)] [&:focus-visible]:outline-offset-[3px] [&[aria-pressed=true]]:bg-accent [&[aria-pressed=true]]:text-theme-button-ink [&:hover]:[box-shadow:inset_0_0_0_1px_var(--accent)] max-[800.01px]:p-[7px]"><crm-icon name="sun" class="box-border w-4 h-4" /><span class="box-border max-[800.01px]:hidden">{{ copy().day }}</span></button>
    <button type="button" [attr.aria-pressed]="appearance.mode() === 'night'" [attr.aria-label]="copy().night" [title]="copy().night" (click)="appearance.set('night')" class="box-border [font-family:inherit] [-webkit-tap-highlight-color:transparent] flex items-center rounded-[6px] bg-transparent text-muted [font-weight:inherit] [font-style:inherit] text-[12px] leading-[inherit] cursor-pointer py-[7px] px-[9px] [border-width:0] border-none border-current gap-1.5 [&:focus-visible]:[outline:2px_solid_var(--accent)] [&:focus-visible]:outline-offset-[3px] [&[aria-pressed=true]]:bg-accent [&[aria-pressed=true]]:text-theme-button-ink [&:hover]:[box-shadow:inset_0_0_0_1px_var(--accent)] max-[800.01px]:p-[7px]"><crm-icon name="moon" class="box-border w-4 h-4" /><span class="box-border max-[800.01px]:hidden">{{ copy().night }}</span></button>
  </div>`,
  host: { class: '[:where(&)]:inline-flex [:where(&)]:shrink-0' },
})
export class ThemeSwitch {
  protected readonly appearance = inject(Appearance);
  private readonly locale = inject(LocaleService);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].common);
}
