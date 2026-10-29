import { Component, computed, input } from '@angular/core';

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
    <svg [attr.viewBox]="'0 0 ' + width + ' ' + height" preserveAspectRatio="none" role="img" [attr.aria-label]="label()" class="mt-3 block h-56 w-full text-blue-600 dark:text-blue-400">
      <defs><linearGradient id="sales-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="currentColor" stop-opacity=".3" /><stop offset="100%" stop-color="currentColor" stop-opacity="0" /></linearGradient></defs>
      @for (line of grid; track line) { <line x1="0" [attr.x2]="width" [attr.y1]="line" [attr.y2]="line" class="stroke-zinc-200 dark:stroke-zinc-800" stroke-width="1" vector-effect="non-scaling-stroke" /> }
      <path [attr.d]="area()" fill="url(#sales-fill)" />
      <path [attr.d]="path(previous())" fill="none" class="stroke-zinc-400" stroke-width="2" stroke-dasharray="6 6" vector-effect="non-scaling-stroke" />
      <path [attr.d]="path(current())" fill="none" stroke="currentColor" stroke-width="3" vector-effect="non-scaling-stroke" />
    </svg>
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
  protected readonly width = WIDTH;
  protected readonly height = HEIGHT;
  protected readonly grid = [HEIGHT * 0.25, HEIGHT * 0.5, HEIGHT * 0.75];
  private readonly max = computed(() => Math.max(1, ...this.current(), ...this.previous()) * 1.1);
  protected readonly area = computed(() => {
    const line = this.path(this.current());
    return line ? `${line} L${WIDTH} ${HEIGHT} L0 ${HEIGHT} Z` : '';
  });

  protected path(values: readonly number[]): string {
    if (values.length < 2) return '';
    const step = WIDTH / (values.length - 1);
    return values.map((value, index) => `${index ? 'L' : 'M'}${(index * step).toFixed(1)} ${(HEIGHT - (value / this.max()) * HEIGHT).toFixed(1)}`).join(' ');
  }
}
