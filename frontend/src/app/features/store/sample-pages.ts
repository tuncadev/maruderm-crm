import { DOCUMENT } from '@angular/common';
import { Component, computed, Directive, effect, inject } from '@angular/core';
import { Branding } from '../../core/branding';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { CrmTable } from '../../shared/table';
import { UI, TONES } from '../../shared/ui';
import { UserLabel } from '../../shared/user-label';
import {
  money, SAMPLE_AUDIT, stockPercent, stockState, STOCK_BARS, STOCK_TONES,
} from '../../shared/sample-data';

// Static design screens for modules that are not connected yet. Every one is labelled as sample data.
@Directive()
abstract class SamplePage {
  protected readonly locale = inject(LocaleService);
  protected readonly ui = UI;
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].atelier);
  protected price(value: number): string { return money(value, this.locale.language()); }
  protected title(key: 'products' | 'audit'): void {
    const document = inject(DOCUMENT);
    const branding = inject(Branding);
    effect(() => { document.title = `${this.copy().nav[key]} | ${branding.name()} CRM`; });
  }
}

const SAMPLE_NOTE = `<p class="mt-4 flex items-center gap-2 text-sm text-amber-900 dark:text-amber-200"><span [class]="ui.sampleBadge">{{ copy().sample.badge }}</span>{{ copy().sample.note }}</p>`;

@Component({
  selector: 'crm-sample-audit', imports: [CrmTable, Icon, UserLabel], host: { class: 'block w-full' },
  template: `
    <nav [class]="ui.crumb" [attr.aria-label]="copy().breadcrumb">{{ copy().navGroups.administration }} / {{ copy().nav.audit }}</nav>
    <h1 [class]="ui.h1">{{ copy().nav.audit }}</h1><p [class]="ui.muted">{{ copy().audit.intro }}</p>${SAMPLE_NOTE}
    <section [class]="ui.card + ' mt-6 overflow-hidden'"><div [class]="ui.tableWrap"><table crmTable [class]="ui.table">
      <thead><tr><th scope="col" [class]="ui.th">{{ copy().audit.when }}</th><th scope="col" [class]="ui.th">{{ copy().audit.actor }}</th><th scope="col" [class]="ui.th">{{ copy().audit.event }}</th><th scope="col" [class]="ui.th">{{ copy().audit.target }}</th></tr></thead>
      <tbody>
        @for (entry of entries; track $index) {
          <tr><td [class]="ui.td + ' whitespace-nowrap text-zinc-600 dark:text-zinc-400'">{{ entry.when }}</td><td [class]="ui.td"><crm-user-label [text]="entry.actor" [roles]="[entry.role]" /></td><td [class]="ui.td"><span class="inline-flex items-center gap-2"><span class="size-2 rounded-full" [class]="tones[entry.tone]" aria-hidden="true"></span>{{ copy().audit.events[entry.event] }}</span></td><td [class]="ui.td + ' font-medium'">{{ entry.target }}</td></tr>
        }
      </tbody>
    </table></div></section>
    <p [class]="ui.info + ' mt-4'"><crm-icon name="info" class="size-4" />{{ copy().audit.notBuilt }}</p>`,
})
export class SampleAudit extends SamplePage {
  protected readonly entries = SAMPLE_AUDIT;
  protected readonly tones = TONES;
  constructor() { super(); this.title('audit'); }
}
