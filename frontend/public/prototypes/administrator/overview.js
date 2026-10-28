'use strict';
const OverviewData = (() => {
 const escape=value=>String(value??'').replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
 const copy=key=>messages.overviewData[key];
 let controller, revision=0, snapshot, selectedCurrency='';
 const money=(value,currency)=>currency?new Intl.NumberFormat(locale,{style:'currency',currency}).format(Number(value)):new Intl.NumberFormat(locale).format(Number(value));
 const statusLabel=key=>messages.liveOrders.statuses[key] || key;
 function calendar(){
  const parts=Object.fromEntries(new Intl.DateTimeFormat('en-CA',{timeZone:'Europe/Kyiv',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date()).map(part=>[part.type,part.value]));
  const today=`${parts.year}-${parts.month}-${parts.day}`;
  const from=$('#range-from'),to=$('#range-to');from.max=today;to.max=today;
  if(!to.value)to.value=today;
  if(!from.value){const start=new Date(today+'T12:00:00Z');start.setUTCDate(start.getUTCDate()-6);from.value=start.toISOString().slice(0,10);}
  from.setCustomValidity('');to.setCustomValidity('');$('#range-error').textContent='';
  if(from.value&&to.value&&from.value>to.value)to.setCustomValidity(messages.rangeInvalid);
  $('#custom-range').hidden=$('#period').value!=='custom';
 }

 function render(){
  const formatter=new Intl.DateTimeFormat(locale,{dateStyle:'medium',timeZone:snapshot.timezone});
  const rangeLabel=formatter.format(new Date(snapshot.from))+' – '+formatter.format(new Date(snapshot.until));
  const groups=snapshot.groups;const current=groups.find(group=>group.currency===selectedCurrency)||groups[0];selectedCurrency=current?.currency||'';
  const select=$('#overview-currency');select.innerHTML=groups.map(group=>`<option value="${escape(group.currency)}">${escape(group.currency)}</option>`).join('');select.value=selectedCurrency;$('#currency-control').hidden=groups.length<2;
  const group=current||{orderCount:0,orderValue:'0',averageValue:'0',paidCount:0,awaitingPayment:0,readyToShip:0,failed:0,daily:[],statuses:[]};
  const titles=['orderValue','orderCount','averageValue','paidOrders'];
  const values=[money(group.orderValue,selectedCurrency),number(group.orderCount),money(group.averageValue,selectedCurrency),number(group.paidCount)];
  $('#metrics').innerHTML=titles.map((key,i)=>`<article class="metric"><div class="metric-label"><span>${escape(copy(key))}</span>${icon(['revenue','orders','products','customers'][i])}</div><strong>${escape(values[i])}</strong><div class="metric-bottom">${escape(rangeLabel)}</div></article>`).join('');
  $('#chart-total').textContent=money(group.orderValue,selectedCurrency);$('#reports h2').textContent=copy('orderValue');$('#reports .panel-heading p').textContent=copy('chartHint');$('#reports .legend span').textContent=selectedCurrency || copy('orderValue');
  let note=$('#overview-note');if(!note){note=document.createElement('p');note.id='overview-note';note.className='overview-note';$('#reports').append(note);}note.textContent=copy('basis');
  const series=group.daily;const maximum=Math.max(1,...series.map(point=>Number(point.value)));
  const coordinates=series.map((point,i)=>[series.length===1?350:i*700/(series.length-1),170-Number(point.value)*160/maximum]);
  const path=coordinates.length?coordinates.map(([x,y],i)=>`${i?'L':'M'}${x.toFixed(2)} ${y.toFixed(2)}`).join(' '):'M0 170 L700 170';
  $('#line').setAttribute('d',path);$('#area').setAttribute('d',path+' L700 175 L0 175 Z');$('#sales-chart').setAttribute('aria-label',copy('chartHint'));
  $('#reports .axis').innerHTML=(series.length?[maximum,maximum*2/3,maximum/3,0]:[0,0,0,0]).map(value=>`<span>${new Intl.NumberFormat(locale,{notation:'compact',maximumFractionDigits:1}).format(value)}</span>`).join('');
  const indexes=series.length?Array.from(new Set([0,Math.floor((series.length-1)/3),Math.floor(2*(series.length-1)/3),series.length-1])):[];
  $('#chart-days').innerHTML=indexes.map(index=>`<span>${escape(new Intl.DateTimeFormat(locale,{day:'numeric',month:'short'}).format(new Date(series[index].date+'T12:00:00Z')))}</span>`).join('');
  const alerts=[['awaitingPayment',group.awaitingPayment],['readyToShip',group.readyToShip],['failed',group.failed]];
  $('#attention-items').innerHTML=alerts.map(([key,count])=>`<div class="attention-item"><span class="attention-icon" aria-hidden="true">${count}</span><div><strong>${escape(copy(key))}</strong><p>${escape(copy('selectedPeriod'))}</p></div></div>`).join('');
  $('.attention .count').textContent=number(alerts.reduce((sum,[,count])=>sum+count,0));$('.attention-footer').textContent=copy('selectedPeriod');
  $('#breakdown-count').textContent=number(group.orderCount);
  $('#status-breakdown').innerHTML=group.statuses.length?group.statuses.map(status=>`<div class="status-summary"><span class="status status--${['pending','processing','success','cancelled','failed','refunded','paid','shipped','neutral'].includes(status.tone)?status.tone:'neutral'}">${escape(statusLabel(status.key))}</span><strong>${number(status.count)}</strong><div class="bar-track"><span style="width:${Math.round(status.count/Math.max(1,group.orderCount)*100)}%"></span></div></div>`).join(''):`<p>${escape(copy('empty'))}</p>`;
  $('#date').textContent=new Intl.DateTimeFormat(locale,{dateStyle:'medium',timeStyle:'short',timeZone:snapshot.timezone}).format(new Date(snapshot.updatedAt));
  $('#overview-page .notice span:last-child').textContent=copy('notice');
 }
 async function load(){
  if(!messages.overviewData)return;
  calendar();
  if($('#period').value==='custom'&&!$('#custom-range').reportValidity())return;
  const params=new URLSearchParams({period:$('#period').value});
  if($('#period').value==='custom'){params.set('from',$('#range-from').value);params.set('to',$('#range-to').value);}
  controller?.abort();controller=new AbortController();snapshot=null;const current=++revision;$('#metrics').setAttribute('aria-busy','true');
  OrderData.cancelOverview();
  $('#orders .table-wrap').innerHTML=`<div class="empty-state">${escape(messages.liveOrders.loading)}</div>`;$('#order-count').textContent='';
  $('#metrics').innerHTML=`<div class="overview-alert" role="status">${escape(messages.liveOrders.loading)}</div>`;
  $('#currency-control').hidden=true;$('.attention .count').textContent='—';$('#breakdown-count').textContent='—';$('#reports h2').textContent=copy('orderValue');$('#reports .panel-heading p').textContent=copy('chartHint');$('#reports .axis').innerHTML='<span>—</span><span>—</span><span>—</span><span>—</span>';
  $('#chart-total').textContent='—';$('#line').setAttribute('d','');$('#area').setAttribute('d','');$('#chart-days').textContent='';$('#attention-items').textContent='';$('#status-breakdown').textContent='';
  try{
   const data=await CrmLoading.run(async()=>{const response=await fetch('/api/v1/orders/overview?'+params,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},signal:controller.signal});if(!response.ok){const error=new Error('Overview unavailable');error.status=response.status;throw error;}return response.json();});
   if(current!==revision)return;snapshot=data;render();OrderData.overview({from:data.from,until:data.until});
  }catch(error){if(error.name!=='AbortError'&&current===revision){const message=error.status===422?messages.rangeInvalid:error.status===401?messages.liveOrders.signIn:error.status===403?messages.liveOrders.forbidden:copy('unavailable');$('#metrics').innerHTML=`<div class="overview-alert" role="alert">${escape(message)} <button class="secondary" id="overview-retry">${escape(messages.liveOrders.retry)}</button></div>`;$('#overview-page .notice span:last-child').textContent=copy('unavailable');$('#orders .table-wrap').textContent=message;}}
  finally{if(current===revision)$('#metrics').setAttribute('aria-busy','false');}
 }
 document.addEventListener('submit',event=>{if(event.target.id==='custom-range'){event.preventDefault();load();}});
 document.addEventListener('change',event=>{if(['range-from','range-to'].includes(event.target.id)){calendar();}if(event.target.id==='overview-currency'){selectedCurrency=event.target.value;if(snapshot)render();}});
 document.addEventListener('click',event=>{if(event.target.closest('#overview-retry'))load();});
 return {load};
})();
