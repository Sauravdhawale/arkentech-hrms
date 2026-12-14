// Progressive enhancements for the administration layout only.
(() => {
 'use strict';
 const shell=document.querySelector('body.admin-shell');
 if(!shell)return;
 const small=matchMedia('(max-width:780px)');
 const menu=document.getElementById('navigation');
 const toggle=document.querySelector('.menu-toggle');
 if(menu&&toggle){
  const close=document.createElement('button');
  close.type='button';close.className='admin-close-menu';close.setAttribute('aria-label','Close navigation');
  close.innerHTML='<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12m0-12L6 18"/></svg>';
  menu.querySelector('.brand')?.after(close);
  close.addEventListener('click',()=>{toggle.click();toggle.focus();});
  toggle.addEventListener('click',()=>{if(small.matches&&shell.classList.contains('nav-open'))close.focus();});
 }
 // Keep the active subpage visible when a strip has more links than space.
 for(const bar of document.querySelectorAll('main nav.tabs,main .settings-section-tabs,main .settings-category-tabs')){
  const active=bar.querySelector('[aria-current]');
  if(!active)continue;
  const reveal=()=>{
   const bounds=bar.getBoundingClientRect(),item=active.getBoundingClientRect();
   if(item.left<bounds.left||item.right>bounds.right)bar.scrollLeft+=item.left-bounds.left-12;
  };
  reveal();window.addEventListener('resize',reveal);
 }
 const jump=document.querySelector('[data-settings-jump]');
 if(jump){
  jump.addEventListener('change',()=>{if(jump.value.startsWith('?page='))location.assign(jump.value);});
  jump.parentElement.classList.add('ready');
  window.addEventListener('pageshow',()=>{jump.selectedIndex=Array.from(jump.options).findIndex(option=>option.defaultSelected);});
 }
 // Use the same controls for desktop rows and narrow-screen cards.
 for(const table of document.querySelectorAll('table[data-card-list]')){
  const heads=Array.from(table.tHead.rows[0].cells,h=>h.textContent.trim());
  for(const row of table.tBodies[0].rows){
   if(row.cells.length!==heads.length)continue;
   for(const cell of row.cells){
    const title=heads[cell.cellIndex];
    if(!title||title==='Employee'||title==='Actions')continue;
    const label=document.createElement('span');
    label.className='cell-label';label.setAttribute('aria-hidden','true');label.textContent=title;
    cell.prepend(label);
   }
  }
  table.closest('.app-table-scroll')?.classList.add('card-list-wrap');
  table.classList.add('labelled');
 }
 const picked=document.querySelector('[data-picked-count]');
 if(picked){
  const update=()=>{
   const count=document.querySelectorAll('[data-employee-select]:checked').length;
   picked.textContent=count+' selected';picked.hidden=count===0;
  };
  document.addEventListener('change',e=>{if(e.target.matches('[data-select-employees],[data-employee-select]'))update();});
  window.addEventListener('pageshow',update);
  const master=document.querySelector('[data-select-employees]');
  if(master){
   master.disabled=!document.querySelector('[data-employee-select]');
   const text=document.createElement('span');text.className='mobile-check-label';text.textContent='Select all on this page';
   const control=document.createElement('label');master.before(control);control.append(master,text);
  }
  const bulk=document.getElementById('employee-bulk'),mode=bulk.elements.operation;
  const syncOptions=()=>{
   const removing=mode.value==='delete';
   for(const key of ['bulk_department','bulk_designation','bulk_role']){
    const field=bulk.elements[key];field.disabled=removing;field.closest('label').hidden=removing;
   }
   bulk.querySelector('[data-bulk-review]').textContent=removing?'Review deletion':'Review changes';
  };
  mode.addEventListener('change',syncOptions);window.addEventListener('pageshow',syncOptions);syncOptions();update();
 }
 // The existing confirmation dialog should name the decision and the request.
 for(const form of document.querySelectorAll('form[data-leave-review]')){
  form.addEventListener('submit',event=>{
   const verb={Approved:'Approve leave for',Rejected:'Reject leave for',Cancelled:'Cancel leave for'}[event.submitter?.value];
   form.dataset.confirm=verb?verb+' '+form.dataset.leaveReview+'?':'Save this leave decision?';
  },true);
 }
 // Wide sheets keep their columns. Provide a visible alternative to dragging.
 for(const region of document.querySelectorAll('main .app-table-scroll')){
  if(region.closest('dialog'))continue;
  const table=region.querySelector('table');
  if(!table)continue;
  const controls=document.createElement('div');controls.className='column-tools';controls.hidden=true;
  const label=document.createElement('span');label.textContent='More columns';
  const move=(direction,name)=>{
   const button=document.createElement('button');button.type='button';button.setAttribute('aria-label',name);
   button.innerHTML='<svg width="17" height="17" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="2" aria-hidden="true"><path d="'+(direction<0?'m15 5-7 7 7 7':'m9 5 7 7-7 7')+'"/></svg>';
   button.addEventListener('click',()=>region.scrollBy({left:direction*Math.max(100,region.clientWidth*.68),behavior:'instant'}));
   return button;
  };
  const prev=move(-1,'Show earlier columns'),next=move(1,'Show later columns');
  controls.append(label,prev,next);region.before(controls);
  const fit=()=>{
   const max=region.scrollWidth-region.clientWidth;
   controls.hidden=region.clientWidth===0||max<=2;
   prev.disabled=region.scrollLeft<=1;next.disabled=region.scrollLeft>=max-1;
  };
  region.addEventListener('scroll',fit,{passive:true});
  if(window.ResizeObserver){const watcher=new ResizeObserver(fit);watcher.observe(region);watcher.observe(table);}
  fit();
 }
})();
