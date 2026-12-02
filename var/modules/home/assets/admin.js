(() => {
'use strict';

function dialog(title){const d=document.createElement('dialog');d.className='home-dialog';const h=document.createElement('h2');h.textContent=title;const close=document.createElement('button');close.type='button';close.textContent='Fermer';close.title='Fermer';close.addEventListener('click',()=>d.close());d.append(h,close);document.body.append(d);d.addEventListener('close',()=>d.remove(),{once:true});d.showModal();return d;}

async function pick(form){
 const d=dialog('Choisir une image'), search=document.createElement('input'), status=document.createElement('p'),grid=document.createElement('div');
 search.type='search';search.placeholder='Rechercher une image';search.setAttribute('aria-label','Rechercher une image');status.setAttribute('role','status');grid.className='home-media-grid';d.append(search,status,grid);search.focus();let seq=0,timer;
 async function load(){const serial=++seq;status.textContent='Chargement…';try{
  const data=new FormData();data.set('operation','list');data.set('family','image');data.set('search',search.value);data.set('csrf_token',form.elements.csrf_token.value);
  const response=await fetch('Admin-media-api.html',{method:'POST',body:data,credentials:'same-origin',headers:{Accept:'application/json'}}),payload=await response.json();
  if(!response.ok||!payload.ok)throw Error(payload.error||'Médiathèque indisponible.');if(serial!==seq||!d.open)return;
  grid.replaceChildren();payload.result.filter(row=>row.family==='image'&&/^var\/uploads\/images\/[^?#]+\.(?:jpe?g|png|webp)$/i.test(row.public_path)).forEach(row=>{
   const button=document.createElement('button'),img=document.createElement('img'),label=document.createElement('span');button.type='button';button.title='Choisir '+row.original_name;button.setAttribute('aria-label',button.title);img.src=new URL(row.public_path,document.baseURI);img.alt='';img.loading='lazy';label.textContent=row.original_name;button.append(img,label);
   button.addEventListener('click',()=>{const select=form.elements.image_path;let option=Array.from(select.options).find(o=>o.value===row.public_path);if(!option){option=new Option(row.original_name,row.public_path);select.add(option);}select.value=row.public_path;form.dispatchEvent(new Event('home-image-changed'));d.close();});grid.append(button);
  });status.textContent=grid.children.length?'Sélectionnez une image.':'Aucune image trouvée.';
 }catch(error){if(d.open&&serial===seq)status.textContent=error.message;}}
 search.addEventListener('input',()=>{clearTimeout(timer);timer=setTimeout(load,350);});d.addEventListener('close',()=>{clearTimeout(timer);seq++;});await load();
}

// --- Overview: drag/up-down reorder + enable toggling, published via the existing
// preview/publish JSON mechanism (here always "publish": a plain, non-AJAX submit). ---
const orderList=document.querySelector('[data-home-order-list]');
if (orderList) {
 const orderForm=orderList.closest('form');
 const items=()=>Array.from(orderList.querySelectorAll('[data-home-order-item]'));
 function moveItem(item,direction){
  const sibling=direction==='up'?item.previousElementSibling:item.nextElementSibling;
  if(!sibling)return;
  if(direction==='up')orderList.insertBefore(item,sibling);else orderList.insertBefore(sibling,item);
 }
 items().forEach(item=>{
  const up=item.querySelector('[data-home-move="up"]'),down=item.querySelector('[data-home-move="down"]');
  if(up)up.addEventListener('click',()=>{moveItem(item,'up');up.focus();});
  if(down)down.addEventListener('click',()=>{moveItem(item,'down');down.focus();});
 });
 let dragged=null;
 orderList.addEventListener('dragstart',e=>{
  const handle=e.target.closest('[data-home-drag]');
  if(!handle){e.preventDefault();return;}
  dragged=handle.closest('[data-home-order-item]');
  e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain',dragged.dataset.homeOrderId||'');
 });
 orderList.addEventListener('dragover',e=>{if(dragged){e.preventDefault();e.dataTransfer.dropEffect='move';}});
 orderList.addEventListener('drop',e=>{
  e.preventDefault();const target=e.target.closest('[data-home-order-item]');
  if(dragged&&target&&target!==dragged)orderList.insertBefore(dragged,target);
  dragged=null;
 });
 orderList.addEventListener('dragend',()=>{dragged=null;});
 function rowData(item){
  const data={};
  item.querySelectorAll('[data-home-field]').forEach(field=>{
   const key=field.dataset.homeField;
   if(field.type==='checkbox'){if(field.checked)data[key]='1';return;}
   if((key==='descendants'||key==='weighted')&&field.value!=='1')return;
   data[key]=field.value;
  });
  return data;
 }
 orderForm.addEventListener('submit',()=>{
  items().forEach((item,index)=>{
   const position=item.querySelector('[data-home-field="position"]');
   if(position)position.value=String(index*10);
  });
  orderForm.querySelector('[data-home-sections-field]').value=JSON.stringify(items().map(rowData));
 });
}

// --- Single-zone edit/new form: kind-based field visibility, image picker. ---
const zoneForm=document.querySelector('[data-home-zone-form]');
if (zoneForm) {
 const kind=zoneForm.elements.kind, help=zoneForm.querySelector('[data-home-kind-help]');
 const helpByKind={};
 Array.from(kind.options).forEach(option=>{helpByKind[option.value]=option.dataset.help||'';});
 function fields(){
  const category=kind.value==='articles',text=kind.value==='text';
  ['category_id','descendants','weighted'].forEach(name=>{const field=zoneForm.elements[name];if(field)field.closest('label').hidden=!category;});
  zoneForm.elements.body.closest('label').hidden=!text;
  zoneForm.elements.item_count.closest('label').hidden=text;
  if(help)help.textContent=helpByKind[kind.value]||'';
 }
 fields();
 kind.addEventListener('change',()=>{if(kind.value==='latest')zoneForm.elements.item_count.value=3;fields();});
 function imagePreview(){
  const value=zoneForm.elements.image_path.value,img=zoneForm.querySelector('[data-home-image-preview]');
  img.hidden=!value;if(value)img.src=new URL(value,document.baseURI);else img.removeAttribute('src');
 }
 zoneForm.elements.image_path.addEventListener('change',imagePreview);
 zoneForm.addEventListener('home-image-changed',imagePreview);
 const pickButton=zoneForm.querySelector('[data-home-pick]');
 if(pickButton)pickButton.addEventListener('click',()=>pick(zoneForm));
 const clearButton=zoneForm.querySelector('[data-home-clear]');
 if(clearButton)clearButton.addEventListener('click',()=>{zoneForm.elements.image_path.value='';imagePreview();});
}
})();
