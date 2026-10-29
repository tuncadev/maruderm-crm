import { Component, computed, inject } from '@angular/core';
import { Appearance } from '../core/appearance';
import { LocaleService } from '../core/locale';
import { TRANSLATIONS } from '../../i18n/catalog';
import { Icon } from './icon';

@Component({
  selector: 'crm-theme-switch',
  imports: [Icon],
  template: `<div class="inline-flex gap-1 rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-600 dark:bg-slate-800" role="group" [attr.aria-label]="copy().appearance">
    <button class="inline-flex min-h-8 items-center gap-2 rounded-md px-2 text-sm text-slate-600 hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 aria-pressed:bg-slate-200 aria-pressed:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-700 dark:focus-visible:outline-blue-400 dark:aria-pressed:bg-slate-600 dark:aria-pressed:text-white" type="button" [attr.aria-pressed]="appearance.mode() === 'day'" [attr.aria-label]="copy().day" [title]="copy().day" (click)="appearance.set('day')"><crm-icon name="sun" class="size-4" /><span class="max-md:hidden">{{ copy().day }}</span></button>
    <button class="inline-flex min-h-8 items-center gap-2 rounded-md px-2 text-sm text-slate-600 hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 aria-pressed:bg-slate-200 aria-pressed:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-700 dark:focus-visible:outline-blue-400 dark:aria-pressed:bg-slate-600 dark:aria-pressed:text-white" type="button" [attr.aria-pressed]="appearance.mode() === 'night'" [attr.aria-label]="copy().night" [title]="copy().night" (click)="appearance.set('night')"><crm-icon name="moon" class="size-4" /><span class="max-md:hidden">{{ copy().night }}</span></button>
  </div>`,
  host: { class: 'inline-flex shrink-0' },
})
export class ThemeSwitch {
  protected readonly appearance = inject(Appearance);
  private readonly locale = inject(LocaleService);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].common);
}
