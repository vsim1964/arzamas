'use strict';
// Exercise the actual deferred script on a small DOM/event fixture.
const assert=require('node:assert/strict'), fs=require('node:fs'), vm=require('node:vm'), path=require('node:path');
class Node {
  constructor(classes=[],attrs={}) {
    this.handlers={};this.attrs=attrs;this.children=[];this.hidden=false;this.moves=0;
    const names=new Set(classes);
    this.classList={contains:x=>names.has(x),add:x=>names.add(x),remove:x=>names.delete(x)};
  }
  add(child){child.parentElement=this;this.children.push(child);return child;}
  get firstElementChild(){return this.children[0];}
  contains(node){return !!node&&(node===this||this.children.some(child=>child.contains(node)));}
  querySelectorAll(selector){const cls=selector.slice(1);return this.children.flatMap(c=>[...(c.classList.contains(cls)?[c]:[]),...c.querySelectorAll(selector)]);}
  querySelector(selector){
    if(selector===':scope > .site-menu-entry')return this.children.find(x=>x.classList.contains('site-menu-entry'));
    if(selector===':scope > ul')return this.children.find(x=>x.classList.contains('list'));
    if(selector===':scope > .site-menu-entry > button')return this.querySelector(':scope > .site-menu-entry')?.querySelector('.site-menu-toggle');
    return this.querySelectorAll(selector)[0];
  }
  setAttribute(key,value){this.attrs[key]=value;}
  getAttribute(key){return this.attrs[key];}
  addEventListener(key,handler){(this.handlers[key]??=[]).push(handler);}
  emit(key,e={}){for(const fn of this.handlers[key]??[])fn(e);}
  prepend(node){this.moves++;this.children.unshift(node);}
  focus(){document.activeElement=this;}
  getBoundingClientRect(){return {right:300};}
}
function branch(list){
  const b=list.add(new Node(['site-menu-branch'])), entry=b.add(new Node(['site-menu-entry']));
  const button=entry.add(new Node(['site-menu-toggle','site-menu-group-toggle'],{'aria-expanded':'false'}));
  button.add(new Node(['site-menu-heading']));
  const child=b.add(new Node(['site-menu-list','list']));child.hidden=true;
  return {b,button,child};
}
const menu=new Node(['site-menu-dropdown']);const root=menu.add(new Node(['list','site-menu-list']));
const a=branch(root), deep=branch(a.child), other=branch(root);
const tree=new Node(['site-menu-tree']);
const document=new Node();document.documentElement={clientWidth:1000};
document.querySelectorAll=selector=>selector==='[data-site-menu]'?[menu,tree]:[];
const fine={matches:true};
vm.runInNewContext(fs.readFileSync(path.resolve(__dirname,'../assets/js/public-menu.js'),'utf8'),{document,matchMedia:()=>fine,WeakSet});
assert(menu.classList.contains('site-menu-enhanced'));assert(!tree.classList.contains('site-menu-enhanced'));
assert([a,deep,other].every(o=>o.child.hidden&&o.button.getAttribute('aria-expanded')==='false'&&o.button.moves===0),'initial state closed, labels unchanged');
a.button.emit('click');assert(!a.child.hidden&&deep.child.hidden);
deep.button.emit('click');assert(!deep.child.hidden);
other.button.emit('click');assert(other.child.hidden===false&&a.child.hidden&&deep.child.hidden,'switch closes descendants');
other.b.emit('keydown',{key:'Escape',stopPropagation(){},preventDefault(){}});assert(other.child.hidden&&document.activeElement===other.button);
a.b.emit('pointerenter');assert(!a.child.hidden);a.b.emit('pointerleave');assert(a.child.hidden,'hover opens and closes');
fine.matches=false;a.b.emit('pointerenter');assert(a.child.hidden);a.button.emit('click');assert(!a.child.hidden,'touch click');
document.emit('pointerdown',{target:new Node()});assert(a.child.hidden,'outside click');
console.log('PASS: closed initialization, labels, clicks, nested branches, Escape, hover and touch');
