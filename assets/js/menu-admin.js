(() => {
  'use strict';
  const tree=document.querySelector('[data-menu-tree]'), form=document.querySelector('#menu-move-form');
  if(!tree||!form)return;
  let source=null;
  const clear=()=>tree.querySelectorAll('[data-drop-position]').forEach(el=>delete el.dataset.dropPosition);
  for(const toggle of tree.querySelectorAll('[data-menu-collapse]')){
    toggle.addEventListener('click',()=>{
      const list=toggle.closest('li').querySelector(':scope > ul');
      if(!list)return;
      const open=toggle.getAttribute('aria-expanded')==='true';
      list.hidden=open;toggle.setAttribute('aria-expanded',String(!open));toggle.textContent=open?'+':'−';
    });
  }
  tree.addEventListener('dragstart',e=>{
    const handle=e.target.closest('[data-menu-drag]');if(!handle)return;
    source=handle.dataset.menuDrag;e.dataTransfer.setData('text/plain',source);e.dataTransfer.effectAllowed='move';
  });
  function destination(e){
    if(!source)return null;
    const root=e.target.closest('[data-menu-root-drop]');if(root)return {el:root,id:'0',position:'root'};
    const row=e.target.closest('[data-menu-row]');if(!row||row.dataset.menuRow===source)return null;
    const sourceNode=tree.querySelector('[data-menu-node="'+source+'"]');
    if(sourceNode?.contains(row))return null;
    const r=row.getBoundingClientRect(), relative=(e.clientY-r.top)/r.height;
    return {el:row,id:row.dataset.menuRow,position:relative<.27?'before':relative>.73?'after':'inside'};
  }
  tree.addEventListener('dragover',e=>{
    clear();const dest=destination(e);if(!dest)return;
    e.preventDefault();e.dataTransfer.dropEffect='move';dest.el.dataset.dropPosition=dest.position;
  });
  tree.addEventListener('drop',e=>{
    const dest=destination(e);clear();if(!dest)return;
    e.preventDefault();form.elements.move_id.value=source;form.elements.drop_id.value=dest.id;form.elements.position.value=dest.position;source=null;form.requestSubmit();
  });
  tree.addEventListener('dragend',()=>{source=null;clear();});
})();
