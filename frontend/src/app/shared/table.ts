import { Directive } from '@angular/core';
import tableStyles from './table-styles.json';

// Share the same table bands and interaction states with the Administrator pages.
@Directive({ selector: 'table[crmTable]', host: { '[class]': 'classes' } })
export class CrmTable {
  protected readonly classes = tableStyles.classes;
}
