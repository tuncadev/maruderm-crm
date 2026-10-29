import { Component, computed, inject, input } from '@angular/core';
import { Appearance } from '../core/appearance';
import { LocaleService } from '../core/locale';
import { primaryRole, roleColor } from '../core/role-colors';
import { TRANSLATIONS } from '../../i18n/catalog';

@Component({
  selector: 'crm-user-label',
  template: `<span class="identity text-[color:var(--identity-color)] box-border inline-flex items-center min-w-0 max-w-full leading-[1.5] gap-[7px]" [style.--identity-color]="color()" [title]="roleLabel()"><span class="dot box-border w-[7px] h-[7px] shrink-0 rounded-[50%] bg-current [&:last-child]:[overflow-wrap:anywhere] [&:last-child]:min-w-0" aria-hidden="true"></span><span class="box-border [&:last-child]:[overflow-wrap:anywhere] [&:last-child]:min-w-0">{{ text() }}</span></span>`,
  host: { class: '[:where(&)]:inline-flex [:where(&)]:max-w-full [:where(&)]:align-middle' },
})
export class UserLabel {
  readonly text = input<string | null | undefined>('');
  readonly roles = input<readonly string[] | null | undefined>([]);
  private readonly appearance = inject(Appearance);
  private readonly locale = inject(LocaleService);
  private readonly role = computed(() => primaryRole(this.roles() || []));
  protected readonly color = computed(() => roleColor(this.role(), this.appearance.mode()));
  protected readonly roleLabel = computed(() => {
    const role = this.role();
    return role ? TRANSLATIONS[this.locale.language()].root.roleLabels[role] : '';
  });
}
