(() => {
  'use strict';
  const menus=[...document.querySelectorAll('[data-site-menu]')];
  const fine=matchMedia('(hover: hover) and (pointer: fine) and (min-width: 821px)');
  for(const menu of menus){
    if(menu.classList.contains('site-menu-tree'))continue;
    menu.classList.add('site-menu-enhanced');
    const branches=[...menu.querySelectorAll('.site-menu-branch')];
    const hoverOpened=new WeakSet();
    const rootBranches=branches.filter(b=>b.parentElement===menu.firstElementChild);
    function setOpen(branch,open){
      const entry=branch.querySelector(':scope > .site-menu-entry'), button=entry?.querySelector('.site-menu-toggle'), list=branch.querySelector(':scope > ul');
      if(!button||!list)return;
      button.setAttribute('aria-expanded',String(open));list.hidden=!open;
      if(!open){hoverOpened.delete(branch);for(const child of branch.querySelectorAll('.site-menu-branch')){if(child!==branch){const cb=child.querySelector(':scope > .site-menu-entry > button'),cl=child.querySelector(':scope > ul');if(cb&&cl){cb.setAttribute('aria-expanded','false');cl.hidden=true;}}}}
    }
    function openBranch(branch){
      for(const sibling of branch.parentElement.children){if(sibling!==branch&&sibling.classList.contains('site-menu-branch'))setOpen(sibling,false);}
      setOpen(branch,true);
      if(fine.matches&&rootBranches.includes(branch)&&menu.classList.contains("site-menu-dropdown")){
        branch.classList.remove("menu-flyout-right");const flyout=branch.querySelector(":scope > ul");
        if(flyout&&flyout.getBoundingClientRect().right>document.documentElement.clientWidth-8)branch.classList.add("menu-flyout-right");
      }
    }
    for(const branch of branches){
      setOpen(branch,false);
      const entry=branch.querySelector(':scope > .site-menu-entry');
      const button=entry?.querySelector('.site-menu-toggle');if(!button)continue;
      button.addEventListener('click',()=>{if(hoverOpened.has(branch)){hoverOpened.delete(branch);return;}button.getAttribute('aria-expanded')==='true'?setOpen(branch,false):openBranch(branch);});
      const heading=entry.querySelector('.site-menu-heading');
      if(heading){if(!button.contains(heading))button.prepend(heading);button.classList.add('site-menu-group-toggle');}
      branch.addEventListener('keydown',e=>{
        if(e.key==='Escape'&&button.getAttribute('aria-expanded')==='true'){e.stopPropagation();e.preventDefault();setOpen(branch,false);button.focus();}
      });
    }
    if(menu.classList.contains('site-menu-dropdown')){
      for(const branch of rootBranches){
        branch.addEventListener('pointerenter',()=>{if(fine.matches&&branch.querySelector(':scope > .site-menu-entry > button')?.getAttribute('aria-expanded')!=='true'){openBranch(branch);hoverOpened.add(branch);}});
        branch.addEventListener('pointerleave',()=>{if(fine.matches&&!branch.contains(document.activeElement))setOpen(branch,false);});
      }
      menu.addEventListener('focusout',e=>{if(!menu.contains(e.relatedTarget)&&fine.matches)rootBranches.forEach(b=>setOpen(b,false));});
      document.addEventListener('pointerdown',e=>{if(!menu.contains(e.target))rootBranches.forEach(b=>setOpen(b,false));});
    }
  }
})();
