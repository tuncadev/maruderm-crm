import { Component } from '@angular/core';

/** Decorative 300ms comet with a slower fading wake; the group parent supplies its bounds and accent colour. */
@Component({
  selector: 'crm-border-glow',
  host: { class: 'pointer-events-none absolute inset-0 z-10 overflow-hidden', 'aria-hidden': 'true' },
  template: `
    <span class="absolute inset-x-0 top-0 h-1 origin-left bg-current opacity-0 blur-xs motion-safe:group-hover:animate-integration-wake motion-safe:group-focus-within:animate-integration-wake"></span>
    <span class="absolute inset-x-0 bottom-0 h-1 origin-left bg-current opacity-0 blur-xs motion-safe:group-hover:animate-integration-wake motion-safe:group-focus-within:animate-integration-wake"></span>
    <span class="absolute end-0 top-0 h-1/2 w-1 origin-top bg-current opacity-0 blur-xs motion-safe:group-hover:animate-integration-wake-turn motion-safe:group-focus-within:animate-integration-wake-turn"></span>
    <span class="absolute end-0 bottom-0 h-1/2 w-1 origin-bottom bg-current opacity-0 blur-xs motion-safe:group-hover:animate-integration-wake-turn motion-safe:group-focus-within:animate-integration-wake-turn"></span>
    <span class="absolute start-0 top-0 h-1 w-1/3 opacity-0 motion-safe:group-hover:animate-integration-edge motion-safe:group-focus-within:animate-integration-edge">
      <span class="absolute inset-x-0 top-0 h-0.5 bg-linear-to-r from-transparent via-current/40 to-current shadow-md shadow-current"></span>
      <span class="absolute end-0 top-0 size-1 rounded-full bg-white shadow-md shadow-current ring-1 ring-current"></span>
    </span>
    <span class="absolute start-0 bottom-0 h-1 w-1/3 opacity-0 motion-safe:group-hover:animate-integration-edge motion-safe:group-focus-within:animate-integration-edge">
      <span class="absolute inset-x-0 bottom-0 h-0.5 bg-linear-to-r from-transparent via-current/40 to-current shadow-md shadow-current"></span>
      <span class="absolute end-0 bottom-0 size-1 rounded-full bg-white shadow-md shadow-current ring-1 ring-current"></span>
    </span>
    <span class="absolute end-0 top-0 h-1/2 w-2 overflow-hidden">
      <span class="absolute end-0 top-0 h-1/2 w-1 opacity-0 motion-safe:group-hover:animate-integration-edge-down motion-safe:group-focus-within:animate-integration-edge-down">
        <span class="absolute inset-y-0 end-0 w-0.5 bg-linear-to-b from-transparent via-current/40 to-current shadow-md shadow-current"></span>
        <span class="absolute end-0 bottom-0 size-1 rounded-full bg-white shadow-md shadow-current ring-1 ring-current"></span>
      </span>
    </span>
    <span class="absolute end-0 bottom-0 h-1/2 w-2 overflow-hidden">
      <span class="absolute end-0 bottom-0 h-1/2 w-1 opacity-0 motion-safe:group-hover:animate-integration-edge-up motion-safe:group-focus-within:animate-integration-edge-up">
        <span class="absolute inset-y-0 end-0 w-0.5 bg-linear-to-t from-transparent via-current/40 to-current shadow-md shadow-current"></span>
        <span class="absolute end-0 top-0 size-1 rounded-full bg-white shadow-md shadow-current ring-1 ring-current"></span>
      </span>
    </span>`,
})
export class BorderGlow {}
