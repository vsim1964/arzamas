// Execute the actual menu script with a minimal DOM/event and timer harness.
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
class Target {
    constructor(){ this.handlers={}; }
    addEventListener(type,handler){(this.handlers[type]??=[]).push(handler);}
    emit(type,event={}){for(const fn of this.handlers[type]??[])fn(event);}
}
const document=new Target(),window=new Target(),nav=new Target();
const timers=new Map();let clock=0;
class Group extends Target {
    constructor(){
        super();this.open=false;
        const classes=new Set();
        this.classList={add:x=>classes.add(x),remove:x=>classes.delete(x),contains:x=>classes.has(x)};
        this.summary={focus:()=>{document.activeElement=this.summary;},matches:()=>true};
        this.link={matches:()=>true};
        this.menu={getBoundingClientRect:()=>({left:20})};
    }
    querySelector(name){return name==='summary'?this.summary:this.menu;}
    contains(el){return el===this.summary||el===this.link;}
}
const groups=[new Group(),new Group()];
nav.querySelectorAll=()=>groups;
nav.contains=el=>groups.some(group=>group.contains(el));
document.querySelectorAll=()=>[nav];
document.activeElement={matches:()=>false};
const flush=()=>{for(const [id,fn] of [...timers]){timers.delete(id);fn();}};
const context={document,window,setTimeout:fn=>{timers.set(++clock,fn);return clock;},clearTimeout:id=>timers.delete(id)};
vm.runInNewContext(fs.readFileSync(path.resolve(__dirname,'../assets/js/admin-navigation.js'),'utf8'),context);
const [first,second]=groups;
first.emit('pointerenter',{pointerType:'touch'});assert(!first.open,'touch hover ignored');
first.emit('pointerenter',{pointerType:'mouse'});assert(first.open,'mouse hover opens');
first.emit('pointerleave',{pointerType:'mouse'});assert(first.open,'short transit before closing');
first.emit('pointerenter',{pointerType:'mouse'});flush();assert(first.open,'entering links cancels close');
second.emit('pointerenter',{pointerType:'mouse'});assert(second.open&&!first.open,'other group closes');
second.emit('pointerleave',{pointerType:'mouse'});flush();assert(!second.open,'leaving closes after delay');
first.menu.getBoundingClientRect=()=>({left:-10});first.emit('pointerenter',{pointerType:'mouse'});
assert(first.classList.contains('nav-align-start'),'menu aligns to keep left edge visible');
document.activeElement=first.link;first.emit('pointerleave',{pointerType:'mouse'});flush();assert(first.open,'keyboard focus preserves menu');
let prevented=false;
document.emit('keydown',{key:'Escape',preventDefault(){prevented=true;}});
assert(!first.open&&prevented&&document.activeElement===first.summary,'Escape closes and restores focus');
second.open=true;second.emit('toggle');assert(second.open&&!first.open,'native click/tap toggle still supported');
document.emit('click',{target:{}});assert(!second.open,'outside click closes menu');
console.log('PASS: hover, delayed close, group switching, touch, keyboard and viewport alignment');
