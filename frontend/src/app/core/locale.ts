import { DOCUMENT } from '@angular/common';
import { effect, inject, Injectable, signal } from '@angular/core';
import { SUPPORTED_LOCALES, type Locale } from './locales';

export type { Locale } from './locales';

@Injectable({ providedIn: 'root' })
export class LocaleService {
  private readonly document = inject(DOCUMENT);
  readonly locales = SUPPORTED_LOCALES;
  readonly language = signal<Locale>('uk');

  constructor() {
    effect(() => {
      this.document.documentElement.lang = this.language();
    });
  }

  setLanguage(language: Locale): void {
    this.language.set(language);
  }
}
