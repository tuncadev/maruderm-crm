import { Component, computed, inject, input } from '@angular/core';
import { roleColor } from '../core/role-colors';
import { Appearance } from '../core/appearance';
import { LocaleService } from '../core/locale';
import { type StaffRole } from '../core/roles';
import { TRANSLATIONS } from '../../i18n/catalog';

@Component({
  selector: 'crm-role-badge',
  template: `<span class="badge box-border inline-flex items-center max-w-full rounded-[6px] [background-color:color-mix(in_srgb,var(--role-color)_13%,var(--panel,#fff))] text-role-color text-[12px] font-medium leading-[1.4] whitespace-normal [overflow-wrap:anywhere] py-[5px] px-[9px] [border-width:1px] border-solid [border-color:color-mix(in_srgb,var(--role-color)_50%,var(--panel,#fff))] gap-[7px]" [style.--role-color]="color()"><span class="dot box-border w-[7px] h-[7px] rounded-[50%] bg-current shrink-0" aria-hidden="true"></span>{{ label() }}</span>`,
  host: { class: '[:where(&)]:inline-flex [:where(&)]:align-middle [:where(&)]:max-w-full [:where(&)]:mr-[3px] [:where(&)]:ml-0 [:where(&)]:my-0.5' },
})
export class RoleBadge {
  readonly role = input.required<string>();
  private readonly locale = inject(LocaleService);
  private readonly appearance = inject(Appearance);
  protected readonly color = computed(() => roleColor(this.role(), this.appearance.mode()));
  protected readonly label = computed(() => {
    const labels = TRANSLATIONS[this.locale.language()].root.roleLabels;
    return labels[this.role() as StaffRole] || this.role();
  });
}
