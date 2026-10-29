import { Component, computed, inject, input } from '@angular/core';
import { LocaleService } from '../core/locale';
import { primaryRole } from '../core/roles';
import { TRANSLATIONS } from '../../i18n/catalog';
import { roleTextClasses } from './role-badge-classes';

@Component({
  selector: 'crm-user-label',
  template: `<span class="inline-flex min-w-0 max-w-full items-center font-medium" [class]="colors()" [title]="roleLabel()"><span class="me-1 h-1.5 w-1.5 shrink-0 rounded-full bg-current" aria-hidden="true"></span><span class="min-w-0 wrap-anywhere">{{ text() }}</span></span>`,
  host: { class: 'inline-flex max-w-full align-middle' },
})
export class UserLabel {
  readonly text = input<string | null | undefined>('');
  readonly roles = input<readonly string[] | null | undefined>([]);
  private readonly locale = inject(LocaleService);
  private readonly role = computed(() => primaryRole(this.roles() || []));
  protected readonly colors = computed(() => roleTextClasses(this.role()));
  protected readonly roleLabel = computed(() => {
    const role = this.role();
    return role ? TRANSLATIONS[this.locale.language()].root.roleLabels[role] : '';
  });
}
