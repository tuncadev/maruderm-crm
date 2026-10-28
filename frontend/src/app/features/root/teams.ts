import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { Icon } from '../../shared/icon';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { PREVIEW_TEAMS } from './preview-teams';

@Component({
  selector: 'crm-teams',
  imports: [Icon, RouterLink],
  templateUrl: './teams.html',
  styleUrl: './root-content.css',
})
export class Teams {
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].root);
  protected readonly teams = PREVIEW_TEAMS;
  private readonly locale = inject(LocaleService);

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { document.title = `${this.copy().teams} | ${branding.name()} CRM`; });
  }
}
