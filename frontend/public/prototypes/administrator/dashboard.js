'use strict';
// Complete Tailwind class strings stay literal so both build pipelines can detect them.
const dashboardUi = Object.freeze({
  icon: "size-5 shrink-0",
  navBreak: "nav-break box-border h-0 bg-white dark:bg-zinc-900 my-5 mx-3 [.facts>&]:flex [.facts>&]:justify-between [.facts>&]:border-t [.facts>&]:border-t-zinc-200 [.facts>&]:dark:border-t-zinc-800 [.facts>&]:text-xs [.facts>&]:py-3 [.facts>&]:px-0 [.facts>&]:gap-4 [.ranking>&]:grid [.ranking>&]:grid-cols-2 [.ranking>&]:mb-6 [.ranking>&]:text-xs [.ranking>&]:gap-2.5 [.ranking>&:last-child]:m-0 max-md:[.facts>&]:flex-wrap max-md:[#overview-page>.heading>&]:basis-full",
  text: "box-border",
  navCount: "nav-count box-border",
});

const $ = selector => document.querySelector(selector);
document.querySelectorAll('[data-crm-table]').forEach(table => table.classList.add(...sharedTableClasses.split(' ')));
document.querySelectorAll('[data-role-badge]').forEach(badge => { badge.className='role '+roleBadgeClasses(badge.dataset.roleBadge); });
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
 document.documentElement.classList.toggle('dark',mode === 'night');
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
  $('#language').value = code; $('#navigation').innerHTML = ['overview','orders','customers','products','inventory','reports','team','settings'].map((key,i) => `${i === 6 ? ("<div class=\"" + dashboardUi.navBreak + "\"></div>") : ''}<button class="nav-item ${i === 0 ? 'active' : ''} box-border text-sm dark:text-zinc-400 cursor-pointer w-full flex items-center text-left bg-transparent rounded-md relative py-2.5 px-3 my-0.5 mx-0 border-0 border-none border-current gap-3 focus-visible:outline-2 focus-visible:outline-blue-600 focus-visible:dark:outline-blue-400 focus-visible:outline-offset-2 [&.active]:text-blue-700 [&.active]:dark:text-zinc-100 [&.active]:bg-blue-50 [&.active]:dark:bg-blue-950 [&.active]:font-bold [.pager_&:disabled]:opacity-50 [.pager_&:disabled]:cursor-default max-sm:[.custom-range_&]:w-full [.column-popover_&]:text-sm [.column-popover_&]:rounded-sm [.column-popover_&]:bg-zinc-100 [.column-popover_&]:dark:bg-zinc-800 [.column-popover_&]:text-zinc-900 [.column-popover_&]:dark:text-zinc-100 [.column-popover_&]:cursor-pointer [.column-popover_&]:p-1.5 [.column-popover_&]:border [.column-popover_&]:border-solid [.column-popover_&]:border-zinc-200 [.column-popover_&]:dark:border-zinc-800 [.column-popover_&:hover]:bg-zinc-200 [.column-popover_&:hover]:dark:bg-zinc-800" data-nav="${key}" ${i === 0 ? 'aria-current="page"' : ''}>${icon(key)}<span class="${dashboardUi.text}">${messages[key]}</span>${key === 'orders' ? ("<span class=\"" + dashboardUi.navCount + "\">…</span>") : ''}</button>`).join('');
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
