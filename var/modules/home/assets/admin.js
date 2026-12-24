(() => {
'use strict';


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
  const value=kind.value,category=value==='articles',hero=value==='hero',fromModule=value.startsWith('module:');
  ['descendants','weighted'].forEach(name=>{const field=zoneForm.elements[name];if(field)field.closest('label').hidden=!category;});
  const show=(name,visible)=>{const field=zoneForm.elements[name];if(field)field.closest('label').hidden=!visible;};
  show('category_id',category||value==='rubrics');
  show('series_id',value==='series');
  show('body',value==='text'||hero||value==='series');
  show('item_count',!(value==='text'||hero||value==='series'));
  show('button_label',hero);show('button_url',hero);
  show('layout',!(hero||value==='rubrics'||value==='series'));
  show('image_path',!(value==='rubrics'||value==='series'||fromModule));show('image_alt',!(value==='rubrics'||value==='series'||fromModule));
  if(help)help.textContent=helpByKind[kind.value]||'';
 }
 fields();
 kind.addEventListener('change',()=>{if(kind.value==='latest'||kind.value==='rubrics')zoneForm.elements.item_count.value=3;fields();});
}
})();
