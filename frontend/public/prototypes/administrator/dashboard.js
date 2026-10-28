'use strict';
const $ = selector => document.querySelector(selector);
const icons = {
 overview:'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
 orders:'M6 3h12l2 4v14H4V7z M4 7h16 M9 11h6', customers:'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 3a4 4 0 1 0 0 8a4 4 0 0 0 0-8 M17 4a4 4 0 0 1 0 8 M22 21v-2a4 4 0 0 0-3-4',
 products:'m12 3 9 5v9l-9 5-9-5V8z M3 8l9 5 9-5 M12 13v9 M7 5l10 6', inventory:'M3 21V8l9-5 9 5v13 M7 21V11h10v10 M7 16h10', reports:'M4 3v18h17 M8 16v-4 M13 16V7 M18 16v-7', team:'M4 21v-3a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v3 M10 3a4 4 0 1 0 0 8a4 4 0 0 0 0-8 M18 8h4 M20 6v4',settings:'M12 8a4 4 0 1 0 0 8a4 4 0 0 0 0-8 M12 2v3 M12 19v3 M2 12h3 M19 12h3 M5 5l2 2 M17 17l2 2 M19 5l-2 2 M7 17l-2 2', revenue:'M12 3v18 M17 7H9a3 3 0 0 0 0 6h6a3 3 0 0 1 0 6H6'
};
const icon = name => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${icons[name] || icons.overview}"/></svg>`;
const storage = { get(key) { try { return localStorage.getItem(key); } catch { return null; } }, set(key,value) { try { localStorage.setItem(key,value); } catch { /* The controls also work without storage. */ } } };
let locale = ['uk','en','ru','tr'].includes(storage.get('crm.prototype.locale')) ? storage.get('crm.prototype.locale') : 'uk';
let messages = {}, request = 0;
const currency = value => new Intl.NumberFormat(locale,{style:'currency',currency:'UAH',maximumFractionDigits:0}).format(value);
const number = value => new Intl.NumberFormat(locale).format(value);
const rows = [
 ['1048','Олена Коваль','Kyiv','processing',3,1840],['1047','Андрій Мельник','Lviv','shipped',2,1260],['1046','Марія Бондар','Odesa','pending',4,2480],['1045','Ірина Шевченко','Kyiv','processing',1,680],['1044','Денис Ткаченко','Dnipro','shipped',2,1420]
];
function renderOrders() {
 const visible = rows.filter(row => $('#filter').value === 'all' || row[3] === $('#filter').value);
 $('#order-rows').innerHTML = visible.map(row => `<tr><td>#${row[0]}</td><td><span class="customer-name">${row[1]}</span><span class="customer-city">${row[2]}</span></td><td><span class="status ${row[3]}">${messages[row[3]]}</span></td><td>${row[4]}</td><td class="numeric">${currency(row[5])}</td></tr>`).join('');
 $('#order-count').textContent = messages.showing.replace('{count}',number(visible.length));
}
function renderPeriod() {
 const month = $('#period').value === 'month';
 const values = month ? [1248560,846,1476,218] : [284650,192,1483,47];
 $('#metrics').innerHTML = ['totalSales','totalOrders','averageOrder','newCustomers'].map((key,i) => `<article class="metric"><div class="metric-label"><span>${messages[key]}</span>${icon(['revenue','orders','products','customers'][i])}</div><strong>${i === 0 || i === 2 ? currency(values[i]) : number(values[i])}</strong><div class="metric-bottom"><span class="trend">↗ ${['12.8','8.2','4.3','16.4'][i]}%</span><span>${messages.comparison}</span></div></article>`).join('');
 $('#chart-total').textContent = currency(values[0]);
 const path = month ? 'M0 140 C30 140 40 110 65 118 S110 150 140 100 S190 130 230 85 S280 115 325 64 S365 110 410 65 S465 80 505 40 S565 72 600 30 S665 50 700 10' : 'M0 140 C40 140 65 112 100 120 S165 151 200 105 S265 113 300 74 S365 95 400 86 S465 116 500 56 S565 82 600 42 S665 62 700 15';
 $('#line').setAttribute('d',path); $('#area').setAttribute('d',`${path} L700 175 L0 175 Z`);
 $('#sales-chart').setAttribute('aria-label',messages.chartDescription);
 $('#chart-days').innerHTML = Array.from({length:7},(_,i) => `<span>${month ? [1,5,10,15,20,25,28][i] : new Intl.DateTimeFormat(locale,{weekday:'short'}).format(new Date(2026,9,22+i))}</span>`).join('');
}
function setTheme(mode) {
 document.documentElement.dataset.theme = mode;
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
  const response = await fetch(`locales/${code}/administrator.json`);
  if (!response.ok) throw new Error('Translation unavailable');
  const data = await response.json();
  if (current !== request) return;
  messages = data; locale = code; storage.set('crm.prototype.locale',code);
  document.documentElement.lang = code; document.title = `${messages.title} | CRM`;
  document.querySelectorAll('[data-t]').forEach(element => { element.textContent = messages[element.dataset.t]; });
  $('#language').value = code; $('#navigation').innerHTML = ['overview','orders','customers','products','inventory','reports','team','settings'].map((key,i) => `${i === 6 ? '<div class="nav-break"></div>' : ''}<button class="nav-item ${i === 0 ? 'active' : ''}" data-nav="${key}" ${i === 0 ? 'aria-current="page"' : ''}>${icon(key)}<span>${messages[key]}</span>${key === 'orders' ? '<span class="nav-count">192</span>' : ''}</button>`).join('');
  $('#date').textContent = new Intl.DateTimeFormat(code,{weekday:'long',day:'numeric',month:'long',year:'numeric'}).format(new Date(2026,9,28));
  $('#attention-items').innerHTML = [['!','awaitingPayment','awaitingPaymentHint'],['↗','readyToShip','readyToShipHint'],['↓','lowStock','lowStockHint']].map(([symbol,title,hint]) => `<div class="attention-item"><span class="attention-icon" aria-hidden="true">${symbol}</span><div><strong>${messages[title]}</strong><p>${messages[hint]}</p></div></div>`).join('');
  $('#stock-items').innerHTML = ['serum','cleanser','toner'].map((key,i) => `<div class="stock-item"><div class="product-art" aria-hidden="true"><span class="bottle"></span></div><div><span class="stock-name">${messages[key]}</span><span class="sku">MRD-00${i+1} · ${[30,200,250][i]} ml</span></div><span class="stock-qty">${messages.remaining.replace('{count}',[4,7,3][i])}</span></div>`).join('');
  $('#close-dialog').setAttribute('aria-label',messages.close); $('#menu').setAttribute('aria-label',messages.menu);
  $('nav').setAttribute('aria-label',messages.menu); $('#metrics').setAttribute('aria-label',messages.summary);
  setTheme(document.documentElement.dataset.theme); renderOrders(); renderPeriod();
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
  if (['orders','inventory','reports','overview'].includes(key)) {
   document.querySelectorAll('[data-nav]').forEach(button => { button.classList.toggle('active',button === navigation); button.removeAttribute('aria-current'); }); navigation.setAttribute('aria-current','location');
   $(`#${key === 'overview' ? 'main' : key}`).scrollIntoView({block:'start'});
  } else showModule(key);
  closeMenu();
 }
 const module = event.target.closest('[data-module]'); if (module) showModule(module.dataset.module);
 if (document.body.classList.contains('menu-open') && !event.target.closest('aside,#menu')) closeMenu();
});
$('#close-dialog').addEventListener('click',() => $('#module-dialog').close());
$('#dialog-done').addEventListener('click',() => $('#module-dialog').close());
setTheme(storage.get('crm.appearance') === 'night' ? 'night' : 'day');
translate(locale);
