import { Component } from '@angular/core';

/** Decorative 300ms border trail; the positioned group parent supplies its bounds and accent colour. */
@Component({
  selector: 'crm-border-glow',
  host: { class: 'pointer-events-none absolute inset-0 z-10 overflow-hidden', 'aria-hidden': 'true' },
  template: `
    <span class="absolute start-0 top-0 h-0.5 w-1/3 rounded-full bg-current opacity-0 shadow-md shadow-current motion-safe:group-hover:animate-integration-edge motion-safe:group-focus-within:animate-integration-edge"></span>
    <span class="absolute start-0 bottom-0 h-0.5 w-1/3 rounded-full bg-current opacity-0 shadow-md shadow-current motion-safe:group-hover:animate-integration-edge motion-safe:group-focus-within:animate-integration-edge"></span>
    <span class="absolute end-0 top-0 h-1/2 w-2 overflow-hidden">
      <span class="absolute end-0 top-0 h-1/2 w-0.5 rounded-full bg-current opacity-0 shadow-md shadow-current motion-safe:group-hover:animate-integration-edge-down motion-safe:group-focus-within:animate-integration-edge-down"></span>
    </span>
    <span class="absolute end-0 bottom-0 h-1/2 w-2 overflow-hidden">
      <span class="absolute end-0 bottom-0 h-1/2 w-0.5 rounded-full bg-current opacity-0 shadow-md shadow-current motion-safe:group-hover:animate-integration-edge-up motion-safe:group-focus-within:animate-integration-edge-up"></span>
    </span>`,
})
export class BorderGlow {}
