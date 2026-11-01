import { Component, computed, input } from '@angular/core';
import type { ConnectionState } from '../core/connections';
import { DOTS, TONES, UI, type Tone } from './ui';

export const CONNECTION_TONES: Record<ConnectionState, Tone> = {
  connected: 'green', partial: 'amber', untested: 'zinc', disabled: 'zinc', rejected: 'red', server: 'blue',
};
export const ACCOUNT_TONES: Record<string, Tone> = {
  active: 'green', invited: 'blue', disabled: 'zinc', blocked: 'red', removed: 'zinc',
};
export const REQUEST_TONES: Record<string, Tone> = { pending: 'amber', approved: 'green', rejected: 'red' };

// Rounded status pill from the design; the dot is decorative and the label carries the meaning.
@Component({
  selector: 'crm-tone-badge',
  template: `<span [class]="classes()">@if (dot()) {<span class="size-1.5 rounded-full" [class]="dotClass()" aria-hidden="true"></span>}{{ label() }}</span>`,
  host: { class: 'inline-flex max-w-full align-middle' },
})
export class ToneBadge {
  readonly label = input.required<string>();
  readonly tone = input<Tone>('zinc');
  readonly dot = input(true);
  protected readonly classes = computed(() => `${UI.pill} ${TONES[this.tone()]}`);
  protected readonly dotClass = computed(() => DOTS[this.tone()]);
}
export const ORDER_TONES: Record<string, Tone> = {
  pending: 'amber', processing: 'indigo', success: 'green', cancelled: 'zinc', failed: 'red', refunded: 'pink', paid: 'green', shipped: 'sky', neutral: 'zinc',
};
export const FISCAL_TONES: Record<string, Tone> = { issued: 'green', probable: 'amber', none: 'zinc' };
export const PAYMENT_TONES: Record<string, Tone> = { paid: 'green', refunded: 'pink', unrecorded: 'amber' };
