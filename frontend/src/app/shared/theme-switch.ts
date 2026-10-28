import { Component, computed, inject } from '@angular/core';
import { Appearance } from '../core/appearance';
import { LocaleService } from '../core/locale';
import { TRANSLATIONS } from '../../i18n/catalog';
import { Icon } from './icon';

@Component({
  selector: 'crm-theme-switch',
  imports: [Icon],
  template: `<div role="group" [attr.aria-label]="copy().appearance">
    <button type="button" [attr.aria-pressed]="appearance.mode() === 'day'" [attr.aria-label]="copy().day" [title]="copy().day" (click)="appearance.set('day')"><crm-icon name="sun" /><span>{{ copy().day }}</span></button>
    <button type="button" [attr.aria-pressed]="appearance.mode() === 'night'" [attr.aria-label]="copy().night" [title]="copy().night" (click)="appearance.set('night')"><crm-icon name="moon" /><span>{{ copy().night }}</span></button>
  </div>`,
  styles: `:host { display:inline-flex; flex-shrink:0; } div { display:flex; padding:3px; gap:2px; border:1px solid var(--line); border-radius:9px; background:var(--panel); }
    button { display:flex; align-items:center; gap:6px; border:0; border-radius:6px; background:transparent; color:var(--muted); padding:7px 9px; font:inherit; font-size:12px; cursor:pointer; }
    button[aria-pressed=true] { background:var(--accent); color:var(--theme-button-ink); }
    button:hover { box-shadow:inset 0 0 0 1px var(--accent); }
    button:focus-visible { outline:2px solid var(--accent); outline-offset:3px; }
    crm-icon { width:16px; height:16px; }
    @media(max-width:800px) { span { display:none; } button { padding:7px; } }`,
})
export class ThemeSwitch {
  protected readonly appearance = inject(Appearance);
  private readonly locale = inject(LocaleService);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].common);
}
