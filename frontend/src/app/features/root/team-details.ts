import { DOCUMENT } from '@angular/common';
import { Component, computed, effect, inject } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { Icon } from '../../shared/icon';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { PREVIEW_TEAMS } from './preview-teams';

@Component({
  selector: 'crm-team-details',
  imports: [Icon, RouterLink],
  templateUrl: './team-details.html',
  styleUrl: './root-content.css',
})
export class TeamDetails {
  private readonly locale = inject(LocaleService);
  private readonly params = toSignal(inject(ActivatedRoute).paramMap);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].root);
  protected readonly team = computed(() => PREVIEW_TEAMS.find(team => team.id === this.params()?.get('teamId')));

  constructor() {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => {
      const team = this.team();
      document.title = `${team ? this.copy()[team.nameKey] : this.copy().teamNotFound} | ${branding.name()} CRM`;
    });
  }
}
