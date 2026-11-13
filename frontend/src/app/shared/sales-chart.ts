import { Component, computed, input, output, signal } from '@angular/core';

const WIDTH = 700;
const HEIGHT = 240;

// Plain SVG area chart for the design's sales panel; no chart library is bundled.
@Component({
  selector: 'crm-sales-chart',
  template: `
    <div class="flex flex-wrap gap-4 text-xs text-zinc-600 dark:text-zinc-400" aria-hidden="true">
      <span class="inline-flex items-center gap-1.5"><span class="h-0.5 w-4 rounded-full bg-blue-600 dark:bg-blue-400"></span>{{ currentLabel() }}</span>
      <span class="inline-flex items-center gap-1.5"><span class="h-0.5 w-4 rounded-full border-t-2 border-dashed border-zinc-400"></span>{{ previousLabel() }}</span>
    </div>
    <div class="relative" (pointerleave)="leave()">
    <svg [attr.viewBox]="'0 0 ' + width + ' ' + height" preserveAspectRatio="none" [attr.role]="details().length ? 'group' : 'img'" [attr.aria-label]="label()" [attr.tabindex]="details().length ? 0 : null" class="mt-3 block h-56 w-full text-blue-600 outline-offset-4 focus-visible:outline-2 focus-visible:outline-blue-600 dark:text-blue-400" [class.touch-pan-y]="draggable()" [class.cursor-grab]="draggable() && !dragging()" [class.cursor-grabbing]="dragging()"
      (pointermove)="move($event)" (pointerdown)="start($event)" (pointerup)="end($event)" (pointercancel)="cancel()" (focus)="select(0)" (blur)="leave()" (keydown)="key($event)">
      <defs><linearGradient id="sales-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="currentColor" stop-opacity=".3" /><stop offset="100%" stop-color="currentColor" stop-opacity="0" /></linearGradient></defs>
      @for (line of grid; track line) { <line x1="0" [attr.x2]="width" [attr.y1]="line" [attr.y2]="line" class="stroke-zinc-200 dark:stroke-zinc-800" stroke-width="1" vector-effect="non-scaling-stroke" /> }
      <path [attr.d]="area()" fill="url(#sales-fill)" />
      <path [attr.d]="path(previous())" fill="none" class="stroke-zinc-400" stroke-width="2" stroke-dasharray="6 6" vector-effect="non-scaling-stroke" />
      <path [attr.d]="path(current())" fill="none" stroke="currentColor" stroke-width="3" vector-effect="non-scaling-stroke" />
      @if (active(); as point) {
        <line [attr.x1]="point.x" [attr.x2]="point.x" y1="0" [attr.y2]="height" class="stroke-zinc-500" stroke-dasharray="4 4" vector-effect="non-scaling-stroke" />
        <circle [attr.cx]="point.x" [attr.cy]="point.y" r="4" fill="currentColor" />
      }
    </svg>
    @if (active(); as point) {
      <div data-report-popup class="pointer-events-none absolute top-0 z-10 w-60 max-w-full rounded-lg border border-zinc-300 bg-white p-3 text-xs text-zinc-900 shadow-lg dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-100" [class.right-0]="point.index >= current().length / 2" [class.left-0]="point.index < current().length / 2" aria-live="polite" aria-atomic="true">
        <p class="font-semibold">{{ point.detail.date }}</p>
        <p class="mt-2 flex justify-between gap-3"><span>{{ currentLabel() }}</span><strong class="tabular-nums text-blue-700 dark:text-blue-400">{{ point.detail.value }}</strong></p>
        <p class="mt-2 text-zinc-600 dark:text-zinc-400">{{ point.detail.previousDate }}</p>
        <p class="flex justify-between gap-3"><span>{{ previousLabel() }}</span><strong class="tabular-nums">{{ point.detail.previous }}</strong></p>
      </div>
    }
    </div>
    <div class="mt-2 flex justify-between text-xs text-zinc-600 dark:text-zinc-400" aria-hidden="true">@for (day of days(); track $index) { <span>{{ day }}</span> }</div>`,
  host: { class: 'block' },
})
export class SalesChart {
  readonly days = input.required<readonly string[]>();
  readonly current = input.required<readonly number[]>();
  readonly previous = input<readonly number[]>([]);
  readonly label = input.required<string>();
  readonly currentLabel = input('');
  readonly previousLabel = input('');
  readonly details = input<readonly { date: string; value: string; previousDate: string; previous: string }[]>([]);
  readonly draggable = input(false);
  readonly shift = output<number>();
  protected readonly dragging = signal(false);
  private readonly selected = signal<number | null>(null);
  private origin: { x: number; y: number; width: number; pointer: number } | null = null;
  protected readonly active = computed(() => {
    const index = this.selected();
    const detail = index === null ? undefined : this.details()[index];
    return detail && index !== null ? { index, detail, x: index * WIDTH / Math.max(1, this.current().length - 1), y: HEIGHT - (this.current()[index] ?? 0) / this.max() * HEIGHT } : null;
  });
  protected readonly width = WIDTH;
  protected readonly height = HEIGHT;
  protected readonly grid = [HEIGHT * 0.25, HEIGHT * 0.5, HEIGHT * 0.75];
  private readonly max = computed(() => Math.max(1, ...this.current(), ...this.previous()) * 1.1);
  protected readonly area = computed(() => {
    const line = this.path(this.current());
    return line ? `${line} L${WIDTH} ${HEIGHT} L0 ${HEIGHT} Z` : '';
  });

  protected select(index: number): void {
    this.selected.set(this.details().length ? Math.max(0, Math.min(this.details().length - 1, index)) : null);
  }
  protected leave(): void { if (!this.origin) this.selected.set(null); }
  protected move(event: PointerEvent): void {
    const box = (event.currentTarget as SVGSVGElement).getBoundingClientRect();
    this.select(Math.round((event.clientX - box.left) / box.width * (this.current().length - 1)));
    if (this.origin && Math.abs(event.clientX - this.origin.x) > 8) this.dragging.set(true);
  }
  protected start(event: PointerEvent): void {
    if (!event.isPrimary || event.button !== 0) return;
    this.move(event);
    if (!this.draggable()) return;
    const svg = event.currentTarget as SVGSVGElement;
    this.origin = { x: event.clientX, y: event.clientY, width: svg.getBoundingClientRect().width, pointer: event.pointerId };
    svg.setPointerCapture(event.pointerId);
  }
  protected end(event: PointerEvent): void {
    const origin = this.origin;
    if (!origin || origin.pointer !== event.pointerId) return;
    const delta = event.clientX - origin.x;
    const days = Math.round(-delta / origin.width * Math.max(1, this.current().length - 1));
    this.cancel();
    (event.currentTarget as SVGSVGElement).releasePointerCapture(event.pointerId);
    if (Math.abs(delta) > 8 && Math.abs(delta) > Math.abs(event.clientY - origin.y) && days) this.shift.emit(days);
  }
  protected cancel(): void { this.origin = null; this.dragging.set(false); this.selected.set(null); }
  protected key(event: KeyboardEvent): void {
    if (!this.details().length) return;
    const index = this.selected() ?? 0;
    if (event.key === 'ArrowRight') this.select(index + 1);
    else if (event.key === 'ArrowLeft') this.select(index - 1);
    else if (event.key === 'Home') this.select(0);
    else if (event.key === 'End') this.select(this.details().length - 1);
    else if (event.key === 'Escape') this.selected.set(null);
    else return;
    event.preventDefault();
  }

  protected path(values: readonly number[]): string {
    if (values.length < 2) return '';
    const step = WIDTH / (values.length - 1);
    return values.map((value, index) => `${index ? 'L' : 'M'}${(index * step).toFixed(1)} ${(HEIGHT - (value / this.max()) * HEIGHT).toFixed(1)}`).join(' ');
  }
}
