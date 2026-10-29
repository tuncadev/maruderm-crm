import { Component, computed, inject, input } from '@angular/core';
import { LocaleService } from '../core/locale';
import { type StaffRole } from '../core/roles';
import { TRANSLATIONS } from '../../i18n/catalog';
import { roleBadgeClasses } from './role-badge-classes';

@Component({
  selector: 'crm-role-badge',
  template: `<span [class]="classes()">{{ label() }}</span>`,
  host: { class: 'inline-flex max-w-full align-middle' },
})
export class RoleBadge {
  readonly role = input.required<string>();
  protected readonly classes = computed(() => roleBadgeClasses(this.role()));
  private readonly locale = inject(LocaleService);
  protected readonly label = computed(() => {
    const labels = TRANSLATIONS[this.locale.language()].root.roleLabels;
    return labels[this.role() as StaffRole] || this.role();
  });
}
