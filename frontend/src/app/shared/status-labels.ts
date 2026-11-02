import { inject, Injectable } from '@angular/core';
import { LocaleService } from '../core/locale';
import { TRANSLATIONS, type Messages } from '../../i18n/catalog';
import mappings from './status-mappings.json';

export type StatusDomain = Exclude<keyof Messages['statuses'], 'unknown'>;

/** Source codes/descriptions are identifiers, never display copy. Unknown values never leak into the interface. */
export function canonicalStatus(domain: StatusDomain, value: string): string {
  const key = value.trim().toLowerCase().replaceAll('ё', 'е').replace(/[‐‑–—]/g, '-').replace(/\s+/g, ' ');
  const aliases = (mappings as Record<string, Record<string, string>>)[domain] ?? {};
  return Object.hasOwn(aliases, key) ? aliases[key] : key;
}

@Injectable({ providedIn: 'root' })
export class StatusLabels {
  private readonly locale = inject(LocaleService);

  label(domain: StatusDomain, value: string): string {
    const copy = TRANSLATIONS[this.locale.language()].statuses;
    const labels = copy[domain] as Readonly<Record<string, string>>;
    const key = canonicalStatus(domain, value);
    if (Object.hasOwn(labels, key)) return labels[key];
    return domain === 'method' ? copy.method.other : copy.unknown;
  }
}
