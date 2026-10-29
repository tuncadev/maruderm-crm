import { Component, computed, inject, input } from '@angular/core';
import { LocaleService } from '../core/locale';
import { primaryRole } from '../core/roles';
import { TRANSLATIONS } from '../../i18n/catalog';

@Component({
  selector: 'crm-user-label',
  template: `<span class="min-w-0 max-w-full wrap-anywhere font-medium text-slate-900 dark:text-slate-100" [title]="roleLabel()">{{ text() }}</span>`,
  host: { class: 'inline-flex max-w-full align-middle' },
})
export class UserLabel {
  readonly text = input<string | null | undefined>('');
  readonly roles = input<readonly string[] | null | undefined>([]);
  private readonly locale = inject(LocaleService);
  protected readonly roleLabel = computed(() => {
    const role = primaryRole(this.roles() || []);
    return role ? TRANSLATIONS[this.locale.language()].root.roleLabels[role] : '';
  });
}
