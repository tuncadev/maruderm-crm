import { Component, computed, inject, input } from '@angular/core';
import { roleColor } from '../core/role-colors';
import { Appearance } from '../core/appearance';
import { LocaleService } from '../core/locale';
import { type StaffRole } from '../core/roles';
import { TRANSLATIONS } from '../../i18n/catalog';

@Component({
  selector: 'crm-role-badge',
  template: `<span class="badge" [style.--role-color]="color()"><span class="dot" aria-hidden="true"></span>{{ label() }}</span>`,
  styles: `:host { display:inline-flex; vertical-align:middle; max-width:100%; margin:2px 3px 2px 0; }
    .badge { display:inline-flex; align-items:center; gap:7px; max-width:100%; padding:5px 9px; border:1px solid color-mix(in srgb,var(--role-color) 50%,var(--panel,#fff)); border-radius:6px; background:color-mix(in srgb,var(--role-color) 13%,var(--panel,#fff)); color:var(--role-color); font-size:12px; font-weight:500; line-height:1.4; white-space:normal; overflow-wrap:anywhere; }
    .dot { width:7px; height:7px; border-radius:50%; background:currentColor; flex-shrink:0; }`,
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
