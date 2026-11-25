import { Component, computed, inject, input, output, signal } from '@angular/core';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';
import { Icon } from '../../shared/icon';
import { UI } from '../../shared/ui';
import { monday, shiftDay, shiftMonth, validDateRange } from './website-tracking-dates';

const MIN = '2000-01-01';

@Component({
  selector: 'crm-website-tracking-calendar',
  imports: [Icon],
  templateUrl: './website-tracking-calendar.html',
})
export class WebsiteTrackingCalendar {
  readonly from = input.required<string>();
  readonly to = input.required<string>();
  readonly today = input.required<string>();
  readonly selected = input(false);
  readonly range = output<{ from: string; to: string }>();
  private readonly locale = inject(LocaleService);
  protected readonly text = computed(() => TRANSLATIONS[this.locale.language()].websiteTracking);
  protected readonly ui = UI;
  protected readonly focusDay = signal('2000-01-01');
  protected readonly first = signal('');
  protected readonly last = signal('');
  protected readonly month = computed(() => this.focusDay().slice(0, 7));
  protected readonly valid = computed(() => validDateRange(this.first(), this.last(), this.today()));
  protected readonly weekdays = computed(() => {
    const label = new Intl.DateTimeFormat(this.locale.language(), { weekday: 'short', timeZone: 'UTC' });
    return Array.from({ length: 7 }, (_, index) => label.format(this.dateOf(shiftDay('2026-01-05', index))));
  });
  protected readonly cells = computed(() => {
    const firstDay = this.month() + '-01';
    const gridStart = monday(firstDay);
    return Array.from({ length: 42 }, (_, index) => shiftDay(gridStart, index));
  });

  protected open(dialog: HTMLDialogElement): void {
    this.first.set(this.from());
    this.last.set(this.to());
    this.focusDay.set(this.to());
    dialog.showModal();
    this.focusCell(dialog);
  }

  protected pick(day: string): void {
    this.focusDay.set(day);
    if (!this.first() || this.last()) {
      this.first.set(day);
      this.last.set('');
    } else if (day < this.first()) {
      this.last.set(this.first());
      this.first.set(day);
    } else {
      this.last.set(day);
    }
  }

  protected apply(dialog: HTMLDialogElement): void {
    if (!this.valid()) return;
    this.range.emit({ from: this.first(), to: this.last() });
    dialog.close();
  }

  protected moveMonth(offset: number): void {
    this.focusDay.set(this.bound(shiftMonth(this.focusDay(), offset)));
  }

  protected handleKeys(event: KeyboardEvent, dialog: HTMLDialogElement): void {
    if (!(event.target instanceof HTMLElement) || !event.target.hasAttribute('data-calendar-day')) return;
    const current = this.focusDay();
    let next: string;
    switch (event.key) {
      case 'ArrowLeft': next = shiftDay(current, -1); break;
      case 'ArrowRight': next = shiftDay(current, 1); break;
      case 'ArrowUp': next = shiftDay(current, -7); break;
      case 'ArrowDown': next = shiftDay(current, 7); break;
      case 'Home': next = monday(current); break;
      case 'End': next = shiftDay(monday(current), 6); break;
      case 'PageUp': next = shiftMonth(current, -1); break;
      case 'PageDown': next = shiftMonth(current, 1); break;
      default: return;
    }
    event.preventDefault();
    this.focusDay.set(this.bound(next));
    this.focusCell(dialog);
  }

  protected label(day: string, format: 'full' | 'medium' | 'month'): string {
    const options: Intl.DateTimeFormatOptions = format === 'month' ? { month: 'long', year: 'numeric' } : { dateStyle: format };
    return new Intl.DateTimeFormat(this.locale.language(), { ...options, timeZone: 'UTC' }).format(this.dateOf(day));
  }

  protected disabledDay(day: string): boolean { return !day.startsWith(this.month()) || day > this.today() || day < MIN; }
  protected edge(day: string): boolean { return day === this.first() || day === this.last(); }
  protected between(day: string): boolean { return day > this.first() && day < this.last(); }
  protected readonly firstMonth = MIN.slice(0, 7);

  private dateOf(value: string): Date { return new Date(value + 'T12:00:00Z'); }
  private bound(day: string): string { return day < MIN ? MIN : day > this.today() ? this.today() : day; }
  private focusCell(dialog: HTMLDialogElement): void {
    requestAnimationFrame(() => dialog.querySelector<HTMLButtonElement>('button[data-calendar-day][tabindex="0"]')?.focus());
  }
}
