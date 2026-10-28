import { DOCUMENT } from '@angular/common';
import { computed, inject, Injectable, signal } from '@angular/core';
import { Auth } from './auth';
import { STAFF_THEMES, type StaffRole } from './roles';

type Mode = 'day' | 'night';
const STORAGE_KEY = 'crm.appearance';
const NIGHT_ACCENTS: Record<StaffRole, string> = {
  root: '#b8d1ff', administrator: '#9edbbd', manager: '#a9cfff', sales_agent: '#ebd18c',
  warehouse_operator: '#ffc0a4', accountant: '#d9b8fa', viewer: '#c2d6e5',
};

@Injectable({ providedIn: 'root' })
export class Appearance {
  private readonly window = inject(DOCUMENT).defaultView;
  private readonly auth = inject(Auth);
  private readonly preference = signal<Mode | null>(this.read());
  readonly mode = computed<Mode>(() => this.preference() || (this.auth.isRoot() ? 'night' : 'day'));
  readonly styles = computed(() => {
    const day = STAFF_THEMES[this.auth.primaryRole()];
    const night = this.mode() === 'night';
    const accent = night ? NIGHT_ACCENTS[this.auth.primaryRole()] : day.accent;
    const page = night ? `color-mix(in srgb, ${accent} 5%, #333a45)` : day.page;
    const header = night ? '#303742' : day.header;
    const panel = night ? '#414a57' : '#ffffff';
    const line = night ? '#617084' : day.line;
    const ink = night ? '#f3f6fb' : day.ink;
    const muted = night ? '#c2ccd9' : day.muted;
    const soft = `color-mix(in srgb, ${accent} ${night ? '19%' : '12%'}, ${panel})`;
    const buttonInk = night ? '#202b3b' : '#ffffff';
    return {
      'color-scheme': night ? 'dark' : 'light',
      '--accent': accent, '--page': page, '--header': header, '--panel': panel,
      '--line': line, '--ink': ink, '--muted': muted,
      '--root-bg': page, '--root-panel': panel, '--root-sidebar': header,
      '--root-line': line, '--root-text': ink, '--root-muted': muted, '--root-accent': accent,
      '--theme-soft': soft, '--theme-button-ink': buttonInk,
      '--theme-positive': night ? '#b5e3ca' : '#256347',
      '--form-panel': panel, '--form-input': night ? '#343d49' : '#ffffff',
      '--form-ink': ink, '--form-muted': muted, '--form-line': line,
      '--form-accent': accent, '--form-button-ink': buttonInk,
      '--form-danger': night ? '#ffc0c0' : '#a42d2d',
      '--table-row-hover': `color-mix(in srgb, ${accent} ${night ? '27%' : '24%'}, ${panel})`,
    };
  });

  set(mode: Mode): void {
    this.preference.set(mode);
    try { this.window?.localStorage.setItem(STORAGE_KEY, mode); }
    catch { /* Retain the in-memory preference if browser storage is disabled. */ }
  }

  private read(): Mode | null {
    try {
      const saved = this.window?.localStorage.getItem(STORAGE_KEY);
      return saved === 'day' || saved === 'night' ? saved : null;
    } catch { return null; }
  }
}
