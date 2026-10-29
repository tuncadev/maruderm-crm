import { Component, input } from '@angular/core';

const paths = {
  ai: 'm12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5L12 3zM20 2v4m-2-2h4',
  sun: 'M12 3V1m0 22v-2M3 12H1m22 0h-2M4.2 4.2l1.4 1.4m12.8 12.8 1.4 1.4M4.2 19.8l1.4-1.4M18.4 5.6l1.4-1.4M17 12a5 5 0 1 1-10 0 5 5 0 0 1 10 0',
  moon: 'M21 13.2A9 9 0 0 1 10.8 3 9 9 0 1 0 21 13.2',
  panel: 'M3 4h18v16H3zM9 4v16m6-12-4 4 4 4',
  logout: 'M9 4H4v16h5m6-12 4 4-4 4M9 12h11',
  shield: 'm12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6l8-3zM8 12l3 3 5-6',
  chevron: 'm9 5 7 7-7 7',
  lock: 'M7 10V7a5 5 0 0 1 10 0v3M5 10h14v11H5zM12 14v3',
  eye: 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12zM15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0',
  eyeOff: 'm3 3 18 18M10.6 5.1 12 5c6.5 0 10 7 10 7a18 18 0 0 1-3.1 4M6.3 6.3A21 21 0 0 0 2 12s3.5 7 10 7c1.5 0 2.9-.4 4.1-1M10 10a3 3 0 0 0 4 4',
  bag: 'M5 7h14l1 14H4L5 7zM9 8V6a3 3 0 0 1 6 0v2',
  people: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M13 3a4 4 0 0 1 0 8M22 21v-2a4 4 0 0 0-3-3.9M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0',
  box: 'm12 3 9 5-9 5-9-5 9-5zM3 8v10l9 5 9-5V8M12 13v10M7.5 5.5l9 5',
  arrow: 'M5 12h14m-6-6 6 6-6 6',
  info: 'M12 11v6M12 7v.01M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0',
} as const;

@Component({
  selector: 'crm-icon',
  template: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="box-border w-full h-full"><path [attr.d]="paths[name()]" class="box-border" /></svg>',
  host: { class: '[:where(&)]:inline-flex [:where(&)]:w-5.5 [:where(&)]:h-5.5 [:where(&)]:shrink-0' },
})
export class Icon {
  readonly name = input.required<keyof typeof paths>();
  protected readonly paths = paths;
}
