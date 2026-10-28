/* Shared visual component for Angular and standalone CRM pages. */
class CrmRequestLoader extends HTMLElement {
  static observedAttributes = ['active', 'label'];

  constructor() {
    super();
    const root = this.attachShadow({mode: 'open'});
    root.innerHTML = `<style>
      :host { position:fixed; right:22px; bottom:22px; z-index:10000; pointer-events:none;
        --spinner-color:var(--request-accent-day,var(--accent,#31765e)); }
      :host([mode=night]) { --spinner-color:var(--request-accent-night,var(--accent,#9edbbd)); }
      :host(:not([active])) { display:none; }
      .indicator { display:flex; align-items:center; gap:11px; max-width:min(360px,calc(100vw - 32px));
        padding:12px 17px; border-radius:8px; border:1px solid var(--line,#bfcec5);
        background:var(--panel,#fff); color:var(--ink,#213d34); box-shadow:0 5px 22px #0002;
        font-family:inherit; font-size:13px; line-height:1.4; }
      .circle { display:block; width:25px; height:25px; flex-shrink:0; box-sizing:border-box;
        border:3px solid color-mix(in srgb,var(--spinner-color) 22%,transparent);
        border-top-color:var(--spinner-color); border-radius:50%; animation:turn .8s linear infinite; }
      .label { overflow-wrap:anywhere; }
      @keyframes turn { to { transform:rotate(360deg); } }
      @media(max-width:600px) { :host { right:16px; bottom:16px; } }
      @media(prefers-reduced-motion:reduce) { .circle { animation:none; border-style:dotted; } }
    </style><div class="indicator" role="status" aria-live="polite" aria-atomic="true"><span class="circle" aria-hidden="true"></span><span class="label"></span></div>`;
  }

  connectedCallback() { this.updateLabel(); }
  attributeChangedCallback() { this.updateLabel(); }
  updateLabel() {
    this.shadowRoot.querySelector('.label').textContent = this.hasAttribute('active') ? (this.getAttribute('label') || '') : '';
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
