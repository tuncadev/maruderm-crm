'use strict';
// WooCommerce credentials never leave Laravel; only allowlisted order DTOs reach this view.
const OrderData = (() => {
 const escape = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
 const copy=key=>messages.liveOrders[key];
 let statuses=[];
 const statusLabel=(status,key)=>messages.liveOrders.statuses[key || status] || status;
 const optionLabel=status=>(status.slug.startsWith('keycrm-')?'KeyCRM · ':'')+statusLabel(status.slug,status.key);
 let state={page:1,per_page:10,search:'',status:''}, controller, overviewController, timer, revision=0, recentRange;
 const amount=(value,code)=>{try{return new Intl.NumberFormat(locale,{style:'currency',currency:code}).format(Number(value));}catch{return escape(value)+' '+escape(code);}};
 const date=value=>value?new Intl.DateTimeFormat(locale,{dateStyle:'medium',timeStyle:'short'}).format(new Date(value)):'—';
 const badge=order=>{const tone=['pending','processing','success','cancelled','failed','refunded','paid','shipped','neutral'].includes(order.statusTone)?order.statusTone:'neutral';return `<span class="status status--${tone}">${escape(statusLabel(order.status,order.statusKey))}</span>`;};
 async function api(path,signal){
  return CrmLoading.run(async () => {
   const response=await fetch('/api/v1/orders'+path,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},signal});
   if(!response.ok){const error=new Error('Order request failed');error.status=response.status;throw error;}
   return response.json();
  });
 }
 function errorView(error){
  const key=error.status===401?'signIn':error.status===403?'forbidden':error.status===404?'notFound':'unavailable';
  return `<div class="empty-state"><p>${escape(copy(key))}</p>${error.status===401?`<a class="primary live-login" href="/login">${escape(copy('login'))}</a>`:`<button class="secondary" data-order-retry>${escape(copy('retry'))}</button>`}</div>`;
 }
 function table(orders,compact=false){
  return `<div class="table-wrap"><table><thead><tr><th>${escape(messages.order)}</th><th>${escape(messages.customer)}</th><th>${escape(messages.status)}</th><th>${escape(messages.items)}</th><th class="numeric">${escape(messages.total)}</th>${compact?'':`<th>${escape(copy('created'))}</th>`}</tr></thead><tbody>${orders.length?orders.map(order=>`<tr><td><a class="record-link" href="#orders/${order.id}">#${escape(order.number)}</a></td><td>${escape(order.customer || copy('guest'))}<span class="customer-city">${escape(order.city)}</span></td><td>${badge(order)}</td><td>${order.itemCount}</td><td class="numeric">${amount(order.total,order.currency)}</td>${compact?'':`<td>${escape(date(order.createdAt))}</td>`}</tr>`).join(''):`<tr><td colspan="${compact?5:6}" class="empty-state">${escape(copy('empty'))}</td></tr>`}</tbody></table></div>`;
 }
 function page(id){
  state={page:1,per_page:10,search:'',status:''};
  const html=`<div class="live-banner"><span class="connection"></span><span>${escape(copy('source'))}</span><strong>${escape(copy('readOnly'))}</strong></div>${id?`<a href="#orders" class="back-link">← ${escape(messages.pages.backOrders)}</a>`:`<div class="page-toolbar live-toolbar"><label class="search-box"><span aria-hidden="true">⌕</span><input id="live-search" type="search" maxlength="100" placeholder="${escape(messages.pages.search)}" aria-label="${escape(messages.pages.search)}"></label><select id="live-status" aria-label="${escape(messages.filter)}"><option value="">${escape(messages.all)}</option>${statuses.map(status=>`<option value="${escape(status.slug)}">${escape(optionLabel(status))}</option>`).join('')}</select><label class="page-size">${escape(copy('showOnPage'))}<select id="live-size">${[10,20,50,100].map(size=>`<option value="${size}">${size}</option>`).join('')}</select></label><button class="secondary" data-order-retry>${escape(copy('refresh'))}</button></div>`}<div id="live-order-content" aria-live="polite">${escape(copy('loading'))}</div>`;
  queueMicrotask(()=>{if($('#live-order-content')){if(id)loadDetail(id);else loadList();}});
  return html;
 }
 async function loadList(){
  controller?.abort();controller=new AbortController();const current=++revision;
  const target=$('#live-order-content');if(!target)return;
  target.setAttribute('aria-busy','true');target.innerHTML=`<div class="empty-state">${escape(copy('loading'))}</div>`;
  try{
   const result=await api('?'+new URLSearchParams(Object.entries(state).filter(([,value])=>value!=='')),controller.signal);
   if(current!==revision||!target.isConnected)return;
   statuses=result.statuses || [];
   const filter=$('#live-status');if(filter){filter.innerHTML=`<option value="">${escape(messages.all)}</option>`+statuses.map(status=>`<option value="${escape(status.slug)}">${escape(optionLabel(status))}</option>`).join('');filter.value=state.status;}
   target.innerHTML=`<div class="metrics three live-metrics"><article class="metric"><div class="metric-label">${escape(copy('matching'))}</div><strong>${number(result.total)}</strong></article><article class="metric"><div class="metric-label">${escape(copy('onPage'))}</div><strong>${number(result.orders.length)}</strong></article><article class="metric"><div class="metric-label">${escape(copy('page'))}</div><strong>${result.page} / ${result.lastPage}</strong></article></div><section class="panel">${table(result.orders)}<div class="panel-footer"><span>${escape(copy('matching'))}: ${number(result.total)}</span><div class="pager"><button class="secondary" data-live-page="${result.page-1}" ${result.page<=1?'disabled':''}>${escape(copy('previous'))}</button><button class="secondary" data-live-page="${result.page+1}" ${result.page>=result.lastPage?'disabled':''}>${escape(copy('next'))}</button></div></div></section>`;
   const count=$('.nav-count');if(count)count.textContent=number(result.total);
  }catch(error){if(error.name!=='AbortError'&&current===revision&&target.isConnected)target.innerHTML=errorView(error);}
  finally{target.removeAttribute('aria-busy');}
 }
 async function loadDetail(id){
  controller?.abort();controller=new AbortController();const current=++revision;
  const target=$('#live-order-content');if(!target)return;
  if(!/^[1-9]\d*$/.test(id)){target.innerHTML=errorView({status:404});return;}
  try{
   const order=await api('/'+id,controller.signal);if(current!==revision||!target.isConnected)return;
   const address=data=>Object.values(data).filter(Boolean).map(escape).join('<br>') || '—';
   const fact=(label,value)=>`<div><dt>${escape(label)}</dt><dd>${value}</dd></div>`;
   target.innerHTML=`<div class="detail-grid"><section class="panel page-panel"><div class="panel-heading"><h2>${escape(messages.pages.orderSummary)} #${escape(order.number)}</h2>${badge(order)}</div><div class="panel-body"><dl class="facts">${fact(copy('created'),escape(date(order.createdAt)))}${fact(messages.customer,escape(order.customer || copy('guest')))}${fact(messages.pages.payment,escape(order.paymentMethod || '—'))}${fact(copy('paidAt'),escape(date(order.paidAt)))}${fact(messages.pages.delivery,order.shippingMethods.map(escape).join(', ') || '—')}${fact(messages.total,amount(order.total,order.currency))}</dl></div></section><section class="panel page-panel"><div class="panel-heading"><h2>${escape(copy('addresses'))}</h2></div><div class="panel-body"><h3>${escape(copy('billing'))}</h3><p>${address(order.billing)}</p><h3>${escape(copy('shipping'))}</h3><p>${address(order.shipping)}</p></div></section></div><section class="panel page-panel"><div class="panel-heading"><h2>${escape(messages.pages.orderItems)}</h2></div><div class="table-wrap"><table><thead><tr><th>${escape(messages.products)}</th><th>SKU</th><th>${escape(messages.pages.quantity)}</th><th class="numeric">${escape(messages.total)}</th></tr></thead><tbody>${order.lines.map(line=>`<tr><td>${escape(line.name)}</td><td>${escape(line.sku)}</td><td>${line.quantity}</td><td class="numeric">${amount(line.total,order.currency)}</td></tr>`).join('')}</tbody></table></div><div class="panel-body"><dl class="facts">${fact(copy('shippingTotal'),amount(order.shippingTotal,order.currency))}${fact(copy('discount'),amount(order.discountTotal,order.currency))}${fact(copy('tax'),amount(order.taxTotal,order.currency))}${fact(messages.total,amount(order.total,order.currency))}</dl><p class="form-note">${escape(copy('taxNote'))}</p></div></section>`;
  }catch(error){if(error.name!=='AbortError'&&current===revision&&target.isConnected)target.innerHTML=errorView(error);}
 }
 async function loadIdentity(){
  try {
   const user=await CrmLoading.run(async () => {
    const response=await fetch('/api/v1/auth/user',{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
    return response.ok ? response.json() : null;
   });
   if(!user){document.querySelectorAll('.user').forEach(node=>node.textContent=copy('notSignedIn'));return;}
   const role=['root','administrator','manager','sales_agent','warehouse_operator','accountant','viewer'].find(role=>user.roles.includes(role));
   const colors={root:['#3655a5','#b8caff'],administrator:['#236344','#9cddb6'],manager:['#086b7b','#8edce9'],sales_agent:['#795706','#f1d17f'],warehouse_operator:['#993c1e','#ffb89f'],accountant:['#733899','#dfb4ff'],viewer:['#505d6b','#c7d0d9']};
   CrmLoading.setColors(colors[role]);
   document.querySelectorAll('.user').forEach(node=>{node.textContent='● '+user.username;node.style.setProperty('--identity-day',colors[role]?.[0] || 'var(--muted)');node.style.setProperty('--identity-night',colors[role]?.[1] || 'var(--muted)');node.classList.add('role-user');});
   const badge=$('.profile .role');badge.textContent=role==='root'?copy('root'):messages.pages[role];badge.classList.add('role-user');badge.style.cssText=$('.user').style.cssText;
   document.querySelectorAll('.avatar').forEach(node=>{if(node.closest('.profile')||node.closest('.header-actions'))node.textContent=user.username.slice(0,2).toUpperCase();});
  }catch{ /* Orders independently report authentication and availability errors. */ }
 }
 async function overview(range){
  range=range || recentRange;if(range)recentRange=range;
  if(!messages.liveOrders)return;
  overviewController?.abort();overviewController=new AbortController();
  const section=$('#orders');if(!section)return;
  $('#overview-page .notice span:last-child').textContent=copy('otherSample');
  const wrapper=section.querySelector('.table-wrap');wrapper.innerHTML=`<div class="empty-state">${escape(copy('loading'))}</div>`;
  section.querySelector('h2').textContent=messages.recentOrders;
  section.querySelector('.panel-heading p').textContent=copy('source');
  const filter=$('#filter');filter.hidden=true;filter.disabled=true;
  $('#order-count').textContent='';section.querySelector('.panel-footer>span:last-child').textContent=copy('readOnly');
  try{
   const params=new URLSearchParams({page:1});
   if(range){params.set('after',range.from);params.set('before',range.until);}
   const data=await api('?'+params,overviewController.signal);
   wrapper.innerHTML=table(data.orders.slice(0,5),true);$('#order-count').textContent=copy('matching')+': '+number(data.total);
   const count=$('.nav-count');if(count)count.textContent=number(data.total);
  }catch(error){if(error.name!=='AbortError')wrapper.innerHTML=errorView(error);}
 }
 document.addEventListener('input',event=>{if(event.target.id==='live-search'){clearTimeout(timer);state.search=event.target.value;state.page=1;timer=setTimeout(loadList,350);}});
 document.addEventListener('change',event=>{if(event.target.id==='live-size'){state.per_page=Number(event.target.value);state.page=1;loadList();}if(event.target.id==='live-status'){state.status=event.target.value;state.page=1;loadList();}});
 document.addEventListener('click',event=>{
  const pageButton=event.target.closest('[data-live-page]');if(pageButton){state.page=Number(pageButton.dataset.livePage);loadList();}
  if(event.target.closest('[data-order-retry]')){if(location.hash.startsWith('#orders/'))loadDetail(location.hash.split('/')[1]);else if(location.hash==='#orders')loadList();else overview();}
 });
 window.addEventListener('hashchange',()=>{clearTimeout(timer);controller?.abort();});
 return {page,overview,initialize:loadIdentity,cancelOverview:()=>overviewController?.abort()};
})();
