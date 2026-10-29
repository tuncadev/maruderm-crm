import { DOCUMENT } from '@angular/common';
import { computed, effect, inject, Injectable, signal } from '@angular/core';

type Mode = 'day' | 'night';
const STORAGE_KEY = 'crm.appearance';

@Injectable({ providedIn: 'root' })
export class Appearance {
  private readonly document = inject(DOCUMENT);
  private readonly preference = signal<Mode>(this.read());
  readonly mode = computed(() => this.preference());

  constructor() {
    effect(() => this.document.documentElement.classList.toggle('dark', this.mode() === 'night'));
  }

  set(mode: Mode): void {
    this.preference.set(mode);
    try { this.document.defaultView?.localStorage.setItem(STORAGE_KEY, mode); }
    catch { /* Keep the selection in memory when browser storage is unavailable. */ }
  }

  private read(): Mode {
    try { return this.document.defaultView?.localStorage.getItem(STORAGE_KEY) === 'night' ? 'night' : 'day'; }
    catch { return 'day'; }
  }
}
