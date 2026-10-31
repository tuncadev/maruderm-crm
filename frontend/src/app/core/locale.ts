import { DOCUMENT } from '@angular/common';
import { effect, inject, Injectable, signal } from '@angular/core';
import { SUPPORTED_LOCALES, type Locale } from './locales';

export type { Locale } from './locales';

const STORAGE_KEY = 'crm.language';

@Injectable({ providedIn: 'root' })
export class LocaleService {
  private readonly document = inject(DOCUMENT);
  readonly locales = SUPPORTED_LOCALES;
  readonly language = signal<Locale>(this.read() ?? 'uk');

  constructor() {
    effect(() => {
      this.document.documentElement.lang = this.language();
    });
  }

  /** A language the person picked; remembered by this browser across reloads and sign-ins. */
  setLanguage(language: Locale): void {
    this.language.set(language);
    try { this.document.defaultView?.localStorage.setItem(STORAGE_KEY, language); }
    catch { /* Keep the selection in memory when browser storage is unavailable. */ }
  }

  /** The account's saved language applies only until the person picks one in this browser. */
  useAccountLanguage(language: Locale): void {
    if (!this.read()) this.language.set(language);
  }

  private read(): Locale | null {
    try {
      const stored = this.document.defaultView?.localStorage.getItem(STORAGE_KEY);
      return this.locales.some(locale => locale.code === stored) ? stored as Locale : null;
    } catch { return null; }
  }
}
