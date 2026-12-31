"use strict";
const assert=require("node:assert/strict");
const {readFileSync}=require("node:fs");
const {join}=require("node:path");
const {runInThisContext}=require("node:vm");
const png="data:image/png;base64,YQ==",webp="data:image/webp;base64,Yg==";
const elements={};
function el(){return {value:"",checked:false,hidden:false,events:{},addEventListener(k,f){this.events[k]=f;},removeAttribute(){},checkValidity(){return true;}};}
const form=el();form.querySelector=()=>({value:"csrf-test"});
const editor={dataset:{upload:"/upload"},closest:()=>form,querySelector:s=>elements[s]??=el()};
global.document={querySelectorAll:()=>[editor]};
const requests=[];
global.fetch=async(_,p)=>{requests.push(p.body);return {ok:true,json:async()=>({src:p.body.get("original")==="1"?png:webp,bytes:55,originalBytes:1200,notice:"OK"})};};
runInThisContext(readFileSync(join(__dirname,"../assets/js/field-image.js"),"utf8"));
const get=x=>editor.querySelector("[data-image-"+x+"]"), wait=()=>new Promise(resolve=>setImmediate(resolve));
(async()=>{
    const file=get("file"),orig=get("original"),alt=get("alt");alt.value="Alt";
    file.files=[new Blob(["a"],{type:"image/png"})];file.events.change();await wait();
    assert.equal(requests[0].get("original"),"0");assert.equal(JSON.parse(get("value").value).src,webp);
    orig.checked=true;file.events.change();await wait();
    assert.equal(requests[1].get("original"),"1");assert.equal(JSON.parse(get("value").value).src,png);
    await get("optimize").events.click();
    assert.equal(requests[2].get("original"),"0");assert.equal(requests[2].get("optimize"),"1");assert.equal(requests[2].get("image").type,"image/png");
    assert.equal(JSON.parse(get("value").value).alt,"Alt");assert.match(get("message").textContent,/WEBP/);
    get("url").value="https://example.org/a.png";get("download").events.click();await wait();
    assert.equal(requests[3].get("original"),"1");assert.equal(requests[3].get("url"),"https://example.org/a.png");
    console.log("PASS: field image upload, original, explicit optimization, URL, alt and format status");
})().catch(e=>{console.error(e);process.exitCode=1;});
