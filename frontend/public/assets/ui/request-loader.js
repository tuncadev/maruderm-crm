/* Shared visual component for Angular and standalone CRM pages. */
class CrmRequestLoader extends HTMLElement {
  static observedAttributes = ['active', 'label'];

  constructor() {
    super();
  }

  connectedCallback() {
    // Light DOM lets Angular and standalone pages use the same compiled Tailwind asset.
    // The fixed markup contains no request data; labels are assigned with textContent.
    this.classList.add(...`fixed right-[22px] bottom-[22px] z-[10000] pointer-events-none
      [--spinner-color:var(--request-accent-day,var(--accent,#31765e))]
      [&[mode=night]]:[--spinner-color:var(--request-accent-night,var(--accent,#9edbbd))]
      [&:not([active])]:hidden max-[600.01px]:right-4 max-[600.01px]:bottom-4`.split(/\s+/).filter(Boolean));
    if (!this.querySelector('[data-loading-label]')) {
      this.innerHTML = `<div role="status" aria-live="polite" aria-atomic="true"
        class="flex items-center gap-[11px] max-w-[min(360px,calc(100vw_-_32px))] px-[17px] py-3 rounded-lg
          [border:1px_solid_var(--line,#bfcec5)] [background:var(--panel,#fff)] [color:var(--ink,#213d34)]
          [box-shadow:0_5px_22px_#0002] [font-family:inherit] text-[13px] leading-[1.4]">
        <span aria-hidden="true" class="block size-[25px] shrink-0 box-border rounded-full
          [border:3px_solid_color-mix(in_srgb,var(--spinner-color)_22%,transparent)]
          border-t-spinner-color animate-spin [animation-duration:.8s]
          motion-reduce:animate-none motion-reduce:[border-style:dotted]"></span>
        <span data-loading-label class="[overflow-wrap:anywhere]"></span>
      </div>`;
    }
    this.updateLabel();
  }

  attributeChangedCallback() { this.updateLabel(); }
  updateLabel() {
    const label = this.querySelector('[data-loading-label]');
    if (!label) return;
    label.textContent = this.hasAttribute('active') ? (this.getAttribute('label') || '') : '';
  }
}
if (!customElements.get('crm-request-loader')) customElements.define('crm-request-loader', CrmRequestLoader);

// Standalone pages explicitly wrap the entire fetch + body read, never patch global fetch.
const CrmLoading = (() => {
  let pending = 0;
  const element = () => document.querySelector('crm-request-loader');
  const update = () => element()?.toggleAttribute('active', pending > 0);
  return {
    async run(work) {
      pending += 1; update();
      try { return await work(); }
      finally { pending -= 1; update(); }
    },
    setLabel(label) { element()?.setAttribute('label', label); },
    setMode(mode) { element()?.setAttribute('mode', mode); },
    setColors(colors) {
      const loader = element();
      if (!loader || !colors) return;
      loader.style.setProperty('--request-accent-day', colors[0]);
      loader.style.setProperty('--request-accent-night', colors[1]);
    },
  };
})();
