import { Component, computed, inject, input } from '@angular/core';
import { Appearance } from '../core/appearance';
import { LocaleService } from '../core/locale';
import { primaryRole, roleColor } from '../core/role-colors';
import { TRANSLATIONS } from '../../i18n/catalog';

@Component({
  selector: 'crm-user-label',
  template: `<span class="identity" [style.color]="color()" [title]="roleLabel()"><span class="dot" aria-hidden="true"></span><span>{{ text() }}</span></span>`,
  styles: `:host { display:inline-flex; max-width:100%; vertical-align:middle; }
    .identity { display:inline-flex; align-items:center; gap:7px; min-width:0; max-width:100%; line-height:1.5; }
    .identity > span:last-child { overflow-wrap:anywhere; min-width:0; }
    .dot { width:7px; height:7px; flex-shrink:0; border-radius:50%; background:currentColor; }`,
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
