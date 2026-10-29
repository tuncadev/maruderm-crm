import { Component, computed, inject, input } from '@angular/core';
import { LocaleService } from '../core/locale';
import { type StaffRole } from '../core/roles';
import { TRANSLATIONS } from '../../i18n/catalog';

@Component({
  selector: 'crm-role-badge',
  template: `<span class="inline-flex max-w-full items-center rounded-md border border-slate-300 bg-slate-100 px-2 py-1 text-xs font-medium text-slate-700 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200">{{ label() }}</span>`,
  host: { class: 'inline-flex max-w-full align-middle' },
})
export class RoleBadge {
  readonly role = input.required<string>();
  private readonly locale = inject(LocaleService);
  protected readonly label = computed(() => {
    const labels = TRANSLATIONS[this.locale.language()].root.roleLabels;
    return labels[this.role() as StaffRole] || this.role();
  });
}
