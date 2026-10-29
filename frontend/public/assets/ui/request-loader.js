/* Shared visual component for Angular and standalone CRM pages. */
class CrmRequestLoader extends HTMLElement {
  static observedAttributes = ['active', 'label'];

  constructor() {
    super();
  }

  connectedCallback() {
    // Light DOM lets Angular and standalone pages use the same compiled Tailwind asset.
    // The fixed markup contains no request data; labels are assigned with textContent.
    this.classList.add(...`fixed right-4 bottom-4 z-50 pointer-events-none [&:not([active])]:hidden`.split(/\s+/).filter(Boolean));
    if (!this.querySelector('[data-loading-label]')) {
      this.innerHTML = `<div role="status" aria-live="polite" aria-atomic="true"
        class="flex max-w-sm items-center gap-3 rounded-lg border border-slate-300 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100">
        <span aria-hidden="true" class="block size-6 shrink-0 rounded-full border-2 border-slate-300 border-t-blue-600 animate-spin dark:border-slate-600 dark:border-t-blue-400 motion-reduce:animate-none motion-reduce:border-dotted"></span>
        <span data-loading-label class="wrap-anywhere"></span>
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

  };
})();
