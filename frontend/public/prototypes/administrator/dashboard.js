'use strict';
// Complete Tailwind class strings stay literal so both build pipelines can detect them.
const dashboardUi = Object.freeze({
  icon: "box-border [.nav-item_&]:w-4.5 [.nav-item_&]:h-4.5 [.nav-item_&]:shrink-0 [.metric-label_&]:h-[17px] [.metric-label_&]:w-[17px] [.metric-label_&]:text-accent [.plot_&]:block [.plot_&]:w-full [.plot_&]:h-[175px] [.plot_&]:text-accent [.plot_&]:[background:repeating-linear-gradient(to_top,transparent_0,transparent_calc(33.333%_-_1px),var(--line)_calc(33.333%_-_1px),var(--line)_33.333%)]",
  navBreak: "nav-break box-border h-[1px] bg-line my-5 mx-3 [.facts>&]:flex [.facts>&]:justify-between [.facts>&]:[border-top-width:1px] [.facts>&]:[border-top-style:solid] [.facts>&]:border-t-line [.facts>&]:text-[12px] [.facts>&]:py-[13px] [.facts>&]:px-[0] [.facts>&]:gap-4 [.ranking>&]:grid [.ranking>&]:grid-cols-[1fr_auto] [.ranking>&]:mb-[23px] [.ranking>&]:text-[12px] [.ranking>&]:gap-2.5 [.ranking>&:last-child]:m-[0] [.breakdown>&:not(.info-note)]:flex [.breakdown>&:not(.info-note)]:items-center [.breakdown>&:not(.info-note)]:[border-bottom-width:1px] [.breakdown>&:not(.info-note)]:[border-bottom-style:solid] [.breakdown>&:not(.info-note)]:border-b-line [.breakdown>&:not(.info-note)]:text-[12px] [.breakdown>&:not(.info-note)]:py-4 [.breakdown>&:not(.info-note)]:px-[0] [.breakdown>&:not(.info-note)]:gap-3.5 [.breakdown>&:first-child]:pt-0 max-[720.01px]:[.facts>&]:flex-wrap max-[720.01px]:[#overview-page>.heading>&]:[flex-basis:100%]",
  text: "box-border [.store_div>&]:block [.store_div>&]:text-[11px] [.store_div>&]:text-muted max-[720.01px]:[.breadcrumb>&:not(.slash)]:hidden [.timeline_&]:block [.timeline_&]:text-[11px] [.timeline_&]:text-muted [.timeline_&]:mt-[5px] [.bar-track_&]:block [.bar-track_&]:h-full [.bar-track_&]:bg-accent [.bar-track_&]:rounded-[3px] [.breakdown>div>&:last-child]:min-w-7 [.breakdown>div>&:last-child]:text-right [.breakdown>div>&:last-child]:text-muted [.order-products_li>&]:overflow-hidden [.order-products_li>&]:text-ellipsis [.order-products_li>&]:whitespace-nowrap",
  navCount: "nav-count box-border [.store_div>&]:block [.store_div>&]:text-[11px] [.store_div>&]:text-muted [.nav-item_&]:ml-auto [.nav-item_&]:text-[11px] [.nav-item_&]:bg-soft [.nav-item_&]:rounded-[4px] [.nav-item_&]:py-[0] [.nav-item_&]:px-1.5 max-[720.01px]:[.breadcrumb>&:not(.slash)]:hidden [.timeline_&]:block [.timeline_&]:text-[11px] [.timeline_&]:text-muted [.timeline_&]:mt-[5px] [.bar-track_&]:block [.bar-track_&]:h-full [.bar-track_&]:bg-accent [.bar-track_&]:rounded-[3px] [.breakdown>div>&:last-child]:min-w-7 [.breakdown>div>&:last-child]:text-right [.breakdown>div>&:last-child]:text-muted [.order-products_li>&]:overflow-hidden [.order-products_li>&]:text-ellipsis [.order-products_li>&]:whitespace-nowrap",
});

const $ = selector => document.querySelector(selector);
const icons = {
 overview:'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
 orders:'M6 3h12l2 4v14H4V7z M4 7h16 M9 11h6', customers:'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 3a4 4 0 1 0 0 8a4 4 0 0 0 0-8 M17 4a4 4 0 0 1 0 8 M22 21v-2a4 4 0 0 0-3-4',
 products:'m12 3 9 5v9l-9 5-9-5V8z M3 8l9 5 9-5 M12 13v9 M7 5l10 6', inventory:'M3 21V8l9-5 9 5v13 M7 21V11h10v10 M7 16h10', reports:'M4 3v18h17 M8 16v-4 M13 16V7 M18 16v-7', team:'M4 21v-3a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v3 M10 3a4 4 0 1 0 0 8a4 4 0 0 0 0-8 M18 8h4 M20 6v4',settings:'M12 8a4 4 0 1 0 0 8a4 4 0 0 0 0-8 M12 2v3 M12 19v3 M2 12h3 M19 12h3 M5 5l2 2 M17 17l2 2 M19 5l-2 2 M7 17l-2 2', revenue:'M12 3v18 M17 7H9a3 3 0 0 0 0 6h6a3 3 0 0 1 0 6H6'
};
const icon = name => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="${dashboardUi.icon}"><path d="${icons[name] || icons.overview}" class="box-border"/></svg>`;
const storage = { get(key) { try { return localStorage.getItem(key); } catch { return null; } }, set(key,value) { try { localStorage.setItem(key,value); } catch { /* The controls also work without storage. */ } } };
let locale = ['uk','en','ru','tr'].includes(storage.get('crm.prototype.locale')) ? storage.get('crm.prototype.locale') : 'uk';
let messages = {}, request = 0;
const currency = value => new Intl.NumberFormat(locale,{style:'currency',currency:'UAH',maximumFractionDigits:0}).format(value);
const number = value => new Intl.NumberFormat(locale).format(value);
const rows = [
 ['1048','Олена Коваль','Kyiv','processing',3,1840],['1047','Андрій Мельник','Lviv','shipped',2,1260],['1046','Марія Бондар','Odesa','pending',4,2480],['1045','Ірина Шевченко','Kyiv','processing',1,680],['1044','Денис Ткаченко','Dnipro','shipped',2,1420]
];
function renderOrders() { OrderData.initialize(); }
function renderPeriod() { OverviewData.load(); }
function setTheme(mode) {
 document.documentElement.dataset.theme = mode;
 CrmLoading.setMode(mode);
 storage.set('crm.appearance',mode);
 $('#theme').textContent = mode === 'night' ? '☀' : '☾';
 $('#theme').setAttribute('aria-label', mode === 'night' ? messages.day : messages.night);
 $('#theme').title = mode === 'night' ? messages.day || '' : messages.night || '';
}
function showModule(key) {
 $('#dialog-title').textContent = messages[key];
 $('#dialog-copy').textContent = key === 'team' ? messages.teamPreview : key === 'settings' ? messages.settingsPreview : messages.modulePreview;
 $('#module-dialog').showModal();
}
async function translate(code) {
 const current = ++request;
 try {
  const data = await CrmLoading.run(async () => {
   const response = await fetch(`locales/${code}/administrator.json`);
   if (!response.ok) throw new Error('Translation unavailable');
   return response.json();
  });
  if (current !== request) return;
  messages = data; CrmLoading.setLabel(messages.loadingRequests); locale = code; storage.set('crm.prototype.locale',code);
  document.documentElement.lang = code; document.title = `${messages.title} | CRM`;
  document.querySelectorAll('[data-t]').forEach(element => { element.textContent = messages[element.dataset.t]; });
  $('#language').value = code; $('#navigation').innerHTML = ['overview','orders','customers','products','inventory','reports','team','settings'].map((key,i) => `${i === 6 ? ("<div class=\"" + dashboardUi.navBreak + "\"></div>") : ''}<button class="nav-item ${i === 0 ? 'active' : ''} box-border [font-family:inherit] [font-weight:inherit] [font-style:inherit] text-[inherit] leading-[inherit] text-muted [-webkit-tap-highlight-color:transparent] cursor-pointer w-full flex items-center text-left bg-transparent rounded-[6px] relative py-[11px] px-3.5 my-[3px] mx-[0] [border-width:0] border-none border-current gap-3 [&:focus-visible]:[outline:3px_solid_var(--accent)] [&:focus-visible]:outline-offset-[3px] [&:hover]:[filter:brightness(.96)] [&.active]:text-role [&.active]:bg-panel [&.active]:font-bold [&.active:before]:[content:''] [&.active:before]:absolute [&.active:before]:left-[-18px] [&.active:before]:top-[11px] [&.active:before]:bottom-[11px] [&.active:before]:w-[3px] [&.active:before]:bg-accent [&.active:before]:rounded-[0_3px_3px_0] max-[1200.01px]:[&.active:before]:left-[-14px] [.pager_&:disabled]:opacity-[.45] [.pager_&:disabled]:cursor-default max-[540.01px]:[.custom-range_&]:w-full [.column-popover_&]:[font-family:inherit] [.column-popover_&]:[font-weight:inherit] [.column-popover_&]:[font-style:inherit] [.column-popover_&]:text-[inherit] [.column-popover_&]:leading-[inherit] [.column-popover_&]:text-left [.column-popover_&]:rounded-[4px] [.column-popover_&]:bg-soft [.column-popover_&]:text-ink [.column-popover_&]:cursor-pointer [.column-popover_&]:p-[7px] [.column-popover_&]:[border-width:1px] [.column-popover_&]:border-solid [.column-popover_&]:border-line [.column-popover_&:hover]:bg-hover" data-nav="${key}" ${i === 0 ? 'aria-current="page"' : ''}>${icon(key)}<span class="${dashboardUi.text}">${messages[key]}</span>${key === 'orders' ? ("<span class=\"" + dashboardUi.navCount + "\">…</span>") : ''}</button>`).join('');
  $('#date').textContent = new Intl.DateTimeFormat(code,{weekday:'long',day:'numeric',month:'long',year:'numeric'}).format(new Date());
  $('#close-dialog').setAttribute('aria-label',messages.close); $('#menu').setAttribute('aria-label',messages.menu);
  $('nav').setAttribute('aria-label',messages.menu); $('#metrics').setAttribute('aria-label',messages.summary);
  setTheme(document.documentElement.dataset.theme); renderOrders(); renderPage();
 } catch { $('#language').value = locale; }
}
$('#theme').addEventListener('click',() => setTheme(document.documentElement.dataset.theme === 'night' ? 'day' : 'night'));
$('#language').addEventListener('change',event => translate(event.target.value));
$('#filter').addEventListener('change',renderOrders); $('#period').addEventListener('change',renderPeriod);
function closeMenu() { document.body.classList.remove('menu-open'); $('#menu').setAttribute('aria-expanded','false'); }
$('#menu').addEventListener('click',() => { const open = document.body.classList.toggle('menu-open'); $('#menu').setAttribute('aria-expanded',String(open)); });
document.addEventListener('keydown',event => { if (event.key === 'Escape') closeMenu(); });
document.addEventListener('click',event => {
 const navigation = event.target.closest('[data-nav]');
 if (navigation) {
  const key = navigation.dataset.nav;
  location.hash = key === 'overview' ? '' : key;
  renderPage();
  closeMenu();
 }
 const module = event.target.closest('[data-module]'); if (module) { if (module.dataset.module === 'profile') showModule('profile'); else { location.hash = module.dataset.module; renderPage(); } }
 if (document.body.classList.contains('menu-open') && !event.target.closest('aside,#menu')) closeMenu();
});
$('#close-dialog').addEventListener('click',() => $('#module-dialog').close());
$('#dialog-done').addEventListener('click',() => $('#module-dialog').close());
setTheme(storage.get('crm.appearance') === 'night' ? 'night' : 'day');
window.addEventListener('DOMContentLoaded', () => translate(locale), {once:true});
