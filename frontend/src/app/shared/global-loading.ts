import { NgStyle } from '@angular/common';
import { Component, computed, CUSTOM_ELEMENTS_SCHEMA, inject } from '@angular/core';
import { Appearance } from '../core/appearance';
import { LocaleService } from '../core/locale';
import { RequestLoading } from '../core/request-loading';
import { TRANSLATIONS } from '../../i18n/catalog';

@Component({
  selector: 'crm-global-loading',
  imports: [NgStyle],
  schemas: [CUSTOM_ELEMENTS_SCHEMA],
  template: `<crm-request-loader [attr.active]="loading.active() ? '' : null"
    [attr.label]="label()" [attr.mode]="appearance.mode()" [ngStyle]="appearance.styles()" />`,
})
export class GlobalLoading {
  protected readonly loading = inject(RequestLoading);
  protected readonly appearance = inject(Appearance);
  private readonly locale = inject(LocaleService);
  protected readonly label = computed(() => TRANSLATIONS[this.locale.language()].common.loadingRequests);
}
