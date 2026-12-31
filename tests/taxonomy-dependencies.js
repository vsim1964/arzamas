'use strict';
const assert = require('node:assert/strict');
const input = value => ({value:String(value),checked:false,disabled:false});
const group = (id, terms, controller, required) => {
    const controls=terms.map(input),warning={hidden:false},count={textContent:''};
    return {dataset:{taxonomyVocab:String(id),taxonomyController:controller&&String(controller),taxonomyRequired:required&&required.join(',')},hidden:false,controls,warning,count,
        querySelectorAll:()=>controls,querySelector:sel=>sel==='[data-taxonomy-count]'?count:warning};
};
const a=group(10,[1,2]),b=group(20,[4],10,[1]),c=group(30,[5],10,[2]),d=group(40,[6]);
let update;
const root={querySelectorAll:()=>[a,b,c,d],addEventListener:(_,fn)=>{update=fn;}};
const controller={value:'0',addEventListener:(_,fn)=>{controller.change=fn;}};
const rule1={dataset:{ruleController:'10'}},rule2={dataset:{ruleController:'20'}};
const ruleForm={querySelector:()=>controller,querySelectorAll:()=>[rule1,rule2]};
global.document={querySelectorAll:selector=>selector==='[data-taxonomy-fields]'?[root]:[ruleForm]};
require('../assets/js/taxonomy-dependencies.js');
assert(b.hidden&&c.hidden&&!a.hidden&&!d.hidden);assert.equal(a.count.textContent,'Выбрано: 0');
a.controls[0].checked=true;update();assert(!b.hidden&&c.hidden);assert.equal(a.count.textContent,'Выбрано: 1');
b.controls[0].checked=true;a.controls[1].checked=true;update();assert(!b.hidden&&!c.hidden);assert.equal(a.count.textContent,'Выбрано: 2');assert.equal(b.count.textContent,'Выбрано: 1');
c.controls[0].checked=true;a.controls[0].checked=false;update();
assert(!b.hidden&&!b.warning.hidden&&b.controls[0].checked&&!b.controls[0].disabled);
b.controls[0].checked=false;update();assert(b.hidden&&b.controls[0].disabled&&!c.hidden);
a.controls[0].checked=true;update();assert(!b.hidden&&!b.controls[0].disabled);
a.controls[1].checked=false;update();assert(!c.hidden&&c.controls[0].checked);
c.controls[0].checked=false;update();assert(c.hidden);
assert(rule1.hidden&&rule2.disabled);
controller.value='10';controller.change();assert(!rule1.hidden&&!rule1.disabled&&rule2.hidden);
controller.value='20';controller.change();assert(rule1.hidden&&rule1.disabled&&!rule2.hidden);
console.log('PASS: UI dependency state, conflict retention, rule controls');
