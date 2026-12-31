"use strict";
const assert=require("node:assert/strict"),fs=require("node:fs"),path=require("node:path"),vm=require("node:vm");
function element(properties={}){
 return Object.assign({value:"",checked:false,hidden:false,events:{},dataset:{},addEventListener(k,fn){this.events[k]=fn;},removeAttribute(k){delete this[k];}},properties);
}
const m1=element({value:"1",checked:true,name:"material_ids[]"}),m2=element({value:"2",name:"material_ids[]"});
const t1=element({value:"10",name:"term[]"}),t2=element({value:"20",checked:true,name:"term[]"});
const row1=element({textContent:"Alpha",querySelector:()=>t1}),row2=element({textContent:"Beta",querySelector:()=>t2});
const group1=element({dataset:{exportTermGroup:"1"},querySelectorAll:()=>[row1]});
const group2=element({dataset:{exportTermGroup:"2"},querySelectorAll:()=>[row2]});
const typeSection=element({dataset:{exportScope:"type term"}}),termSection=element({dataset:{exportScope:"term"}}),materialSection=element({dataset:{exportScope:"one selected"}});
const scope=element({value:"selected"}),materialCount=element(),termCount=element(),termSearch=element(),vocab=element(),preview=element();
const lists={"[data-export-material]":[m1,m2],"[data-export-term]":[t1,t2],"[data-export-term-group]":[group1,group2],"[data-export-scope]":[typeSection,termSection,materialSection]};
const singles={"[data-material-count]":materialCount,"[data-term-count]":termCount,"[data-export-term-search]":termSearch,"[data-export-vocab]":vocab,"[data-export-preview]":preview};
const form=element({elements:{scope,ids:element(),term_ids:element(),selection_ui:element(),type:element(),children:element()},querySelector:s=>singles[s],querySelectorAll:s=>lists[s]});
vm.runInNewContext(fs.readFileSync(path.join(__dirname,"../assets/js/material-export.js"),"utf8"),{document:{querySelectorAll:()=>[form]}});
assert.equal(materialSection.hidden,false);assert.equal(typeSection.hidden,true);assert.equal(termSection.hidden,true);
m2.checked=true;m2.events.change();assert.equal(materialCount.textContent,"Выбрано материалов: 2");assert.equal(preview.hidden,true);
scope.value="one";scope.events.change();m1.checked=true;m1.events.change();assert.equal(m2.checked,false);
scope.value="term";scope.events.change();assert.equal(termSection.hidden,false);assert.equal(typeSection.hidden,false);assert.equal(materialSection.hidden,true);
vocab.value="1";vocab.events.change();assert.equal(group1.hidden,false);assert.equal(group2.hidden,false); // selected terms from other dictionaries stay visible
termSearch.value="unknown";termSearch.events.input();assert.equal(group1.hidden,true);assert.equal(group2.hidden,false);
t1.checked=true;t1.events.change();assert.equal(termCount.textContent,"Выбрано терминов: 2");
form.events.submit();assert.equal(form.elements.ids.value,'["1"]');assert.equal(form.elements.term_ids.value,'["10","20"]');assert.equal(form.elements.selection_ui.value,"json");assert.equal(m1.name,undefined);assert.equal(t1.name,undefined);
console.log("PASS: export scope, single selection, vocabulary and term search, retained selections, preview invalidation and compact POST");
