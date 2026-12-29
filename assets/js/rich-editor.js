(() => {
"use strict";
const box=document.querySelector("[data-rich-editor]");
if(!box)return;
const surface=box.querySelector("[data-rich-surface]"),status=box.querySelector("[data-rich-status]"),file=box.querySelector("[data-rich-file]"),html=box.querySelector("[data-rich-html]"),mode=box.querySelector("[data-rich-mode]"),plain=document.getElementById("body"),form=box.closest("form");
let range=null,selected=null,busy=false,imagePosition=null,importPosition=null,plainPaste=false,applyingImport=false;
const formatUndo=[],formatRedo=[];
const tell=s=>{status.textContent=s;};
const escape=s=>String(s).replace(/[&<>"']/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
const inside=node=>node&&surface.contains(node.nodeType===1?node:node.parentNode);
function validRange(r){return !!r&&inside(r.startContainer)&&inside(r.endContainer);}
function remember(){
  // Focus changes in the file picker or a modal must not overwrite the editor selection.
  if(busy||imagePosition||importPosition||!inside(document.activeElement))return;
  const s=getSelection();if(s&&s.rangeCount&&inside(s.anchorNode)&&inside(s.focusNode))range=s.getRangeAt(0).cloneRange();
}
function restore(){
  // Snapshot before focusing: browsers may reset their native selection on focus.
  const saved=validRange(range)?range.cloneRange():null;
  surface.focus({preventScroll:true});
  const s=getSelection(),r=saved||document.createRange();
  if(!saved){r.selectNodeContents(surface);r.collapse(false);}
  s.removeAllRanges();s.addRange(r);range=r.cloneRange();
}
function markImagePosition(){
  imagePosition=null;remember();
  const saved=validRange(range)?range.cloneRange():document.createRange();
  if(!validRange(range)){saved.selectNodeContents(surface);saved.collapse(false);}
  // Images are inserted at the start of a selection without deleting its text.
  saved.collapse(true);
  imagePosition=saved;
}
function releaseImagePosition(){
  if(validRange(imagePosition)){range=imagePosition.cloneRange();}
  imagePosition=null;
}
function insertBlockAtPosition(block){
  if(!validRange(imagePosition)){throw Error("Место вставки утрачено. Поставьте курсор в текст и повторите вставку.");}
  const target=imagePosition.cloneRange();
  const node=target.startContainer;
  const element=node.nodeType===1?node:node.parentElement;
  // Do not nest a new figure inside an existing figure or split a table row.
  const currentFigure=element.closest(".rich-gallery")||element.closest("figure");
  if(currentFigure&&inside(currentFigure))target.setStartAfter(currentFigure);
  else if(element.matches("table,thead,tbody,tfoot,tr,ul,ol")){
    const structural=element.closest("table,ul,ol");
    if(structural&&inside(structural))target.setStartAfter(structural);
  }
  target.collapse(true);
  const start=target.startContainer;
  const at=start.nodeType===1?start:start.parentElement;
  const container=at.closest("td,th,li,blockquote")||surface;
  if(!inside(container)||!container.contains(start))throw Error("Поставьте курсор в обычный текст.");
  // Split only the containing editable region at the bookmarked caret.
  // Range extraction retains formatting and all text after the caret.
  const tailRange=target.cloneRange();tailRange.setEnd(container,container.childNodes.length);
  const tail=tailRange.extractContents();
  const next=document.createElement("p");next.append(document.createElement("br"));
  container.append(block,next,tail);
  imagePosition=null;
  const caret=document.createRange();caret.setStart(next,0);caret.collapse(true);
  range=caret.cloneRange();surface.focus({preventScroll:true});
  const sel=getSelection();sel.removeAllRanges();sel.addRange(caret);
  block.scrollIntoView({block:"nearest",inline:"nearest"});
}
function insertImageAtPosition(src,opts){
  const figure=document.createElement("figure");figure.className=opts.cls;
  const img=document.createElement("img");img.src=src;img.alt=opts.alt;if(opts.source)img.setAttribute("data-source-url",opts.source);figure.append(img);
  if(opts.caption){const caption=document.createElement("figcaption");caption.textContent=opts.caption;figure.append(caption);}
  insertBlockAtPosition(figure);
}
function command(cmd,value=null){
  restore();
  if(cmd==="removeFormat"){clearFormatting();return;}
  if((cmd==="undo"||cmd==="redo")&&formatHistory(cmd))return;
  const alignment={justifyLeft:"left",justifyCenter:"center",justifyRight:"right",justifyFull:"justify"}[cmd];
  if(alignment){
    let r=getSelection().getRangeAt(0);
    const selector="p,div,h1,h2,h3,h4,h5,h6,li,td,th,blockquote,pre,figcaption";
    let blocks=Array.from(surface.querySelectorAll(selector)).filter(b=>r.intersectsNode(b));
    if(!blocks.length){document.execCommand("formatBlock",false,"p");r=getSelection().getRangeAt(0);blocks=Array.from(surface.querySelectorAll(selector)).filter(b=>r.intersectsNode(b));}
    for(const b of blocks){if(blocks.some(c=>c!==b&&b.contains(c)))continue;b.classList.remove("rich-left","rich-center","rich-right","rich-justify");b.removeAttribute("align");b.style.removeProperty("text-align");b.classList.add("rich-"+alignment);}
  }else{
    document.execCommand("styleWithCSS",false,false);document.execCommand(cmd,false,value);
  }
  remember();
}
function insert(markup){command("insertHTML",markup);}
function selectionElement(){const n=getSelection()?.anchorNode;return n?.nodeType===1?n:n?.parentElement;}
function pickFigure(fig){if(selected)selected.classList.remove("rich-selected");selected=fig&&inside(fig)?fig:null;if(selected)selected.classList.add("rich-selected");}
surface.addEventListener("click",e=>pickFigure(e.target.closest("figure")));
document.addEventListener("selectionchange",remember);
surface.addEventListener("keyup",e=>{remember();if(e.key.toLowerCase()==="v")plainPaste=false;});
surface.addEventListener("mouseup",remember);
// The browser's clipboard HTML is untrusted. Submit it to the authenticated server
// before inserting it into the live contenteditable DOM.
surface.addEventListener("keydown",e=>{
  if(!(e.ctrlKey||e.metaKey))return;
  const key=e.key.toLowerCase();
  if(key==="v"){plainPaste=e.shiftKey;}
  else if(!busy&&!importPosition&&(key==="z"||key==="y")&&formatHistory(key==="y"||e.shiftKey?"redo":"undo")){e.preventDefault();}
});
surface.addEventListener("paste",e=>{
  e.preventDefault();if(busy||importPosition)return;
  const data=e.clipboardData, text=data?.getData("text/plain")||"", markup=data?.getData("text/html")||"";
  const plainOnly=plainPaste;plainPaste=false;
  if(plainOnly||!markup){remember();if(text)command("insertText",text);else if(!text)tell("В буфере нет текста. Изображения вставляйте через меню «Изображения».");return;}
  markImportPosition();void runImport("html",markup);
});
surface.addEventListener("drop",e=>e.preventDefault());
surface.addEventListener("beforeinput",e=>{if((busy||importPosition)&&!applyingImport)e.preventDefault();});
// Split the inline formatting at selection boundaries on a detached copy. Clear
// just the selected spans; the containing paragraph's alignment is a block property.
function clearFormatting(){
  const original=getSelection().getRangeAt(0);
  if(original.collapsed){tell("Выделите текст, форматирование которого нужно снять.");return;}
  const copy=surface.cloneNode(true);
  for(const fig of copy.querySelectorAll(".rich-selected"))fig.classList.remove("rich-selected");
  const map=node=>{const path=[];while(node!==surface){path.unshift(Array.prototype.indexOf.call(node.parentNode.childNodes,node));node=node.parentNode;}return path.reduce((n,i)=>n.childNodes[i],copy);};
  const r=document.createRange();r.setStart(map(original.startContainer),original.startOffset);r.setEnd(map(original.endContainer),original.endOffset);
  const start=document.createComment("start"),end=document.createComment("end");
  const a=r.cloneRange(),b=r.cloneRange();b.collapse(false);b.insertNode(end);a.collapse(true);a.insertNode(start);
  const inline="b,strong,i,em,u,s,strike,sub,sup:not(.rich-footnote),font,span,mark,a,code";
  function split(marker){
    while(marker.parentElement!==copy&&marker.parentElement.matches(inline)){
      const left=marker.parentElement,right=left.cloneNode(false);
      while(marker.nextSibling)right.append(marker.nextSibling);
      left.after(marker,right);
      if(!left.textContent&&!left.querySelector("img,br"))left.remove();if(!right.textContent&&!right.querySelector("img,br"))right.remove();
    }
  }
  split(start);split(end);r.setStartAfter(start);r.setEndBefore(end);
  const blocks="p,div,h1,h2,h3,h4,h5,h6,li,td,th,blockquote,pre,figcaption";
  const nodes=Array.from(copy.querySelectorAll(inline+","+blocks)).filter(n=>r.intersectsNode(n));
  // Traverse children first so replacing a heading or a wrapper cannot detach pending children.
  for(const n of nodes.reverse()){
    if(n.matches("div.rich-gallery,sup.rich-footnote[data-note]"))continue;
    if(n.matches(inline)){
      if(n.matches("a,code")){n.removeAttribute("class");n.removeAttribute("style");n.removeAttribute("color");}
      else n.replaceWith(...Array.from(n.childNodes));
      continue;
    }
    for(const c of Array.from(n.classList)){if(/^rich-(?:left$|center$|right$|justify$|font-|size-|highlight-|rule-after$|epigraph$)/.test(c))n.classList.remove(c);}
    if(!n.classList.length)n.removeAttribute("class");
    n.removeAttribute("align");n.removeAttribute("style");
    if(/^H[1-6]$/.test(n.tagName)){const p=document.createElement("p");p.append(...n.childNodes);n.replaceWith(p);}
  }
  // Chromium's insertHTML can keep the initial heading as a wrapper around
  // the whole replacement. Apply the exact detached DOM instead, and provide
  // a reversible snapshot for this structural editing operation.
  const before=surface.innerHTML;
  pickFigure(null);surface.replaceChildren(...copy.childNodes);
  const cleanedRange=document.createRange();cleanedRange.setStartAfter(start);cleanedRange.setEndBefore(end);
  start.remove();end.remove();
  const sel=getSelection();sel.removeAllRanges();sel.addRange(cleanedRange);range=cleanedRange.cloneRange();
  const after=surface.innerHTML;
  if(before!==after){
    formatUndo.push({before,after});formatRedo.length=0;
    while(formatUndo.length>4||formatUndo.reduce((n,item)=>n+item.before.length+item.after.length,0)>12*1024*1024&&formatUndo.length>1)formatUndo.shift();
  }
  tell("Форматирование выделения снято. Ссылки, списки, таблицы и изображения сохранены.");

}
function formatHistory(command){
  const undo=command==="undo",from=undo?formatUndo:formatRedo,to=undo?formatRedo:formatUndo;
  const entry=from[from.length-1];if(!entry||surface.innerHTML!==(undo?entry.after:entry.before))return false;
  // The snapshot is exclusively from this editor, not from an external document.
  pickFigure(null);surface.innerHTML=undo?entry.before:entry.after;from.pop();to.push(entry);
  range=null;restore();remember();tell(undo?"Очистка форматирования отменена.":"Очистка форматирования повторена.");return true;
}
// Notes live with their references, so deleting/moving a reference cannot leave
// an orphan endnote. The server independently renumbers and escapes all notes.
const noteDialog=box.querySelector("[data-note-dialog]"),noteText=noteDialog.querySelector("[data-note-text]"),
  noteError=noteDialog.querySelector("[data-note-error]"),noteDelete=noteDialog.querySelector("[data-note-delete]"),
  notePreview=box.querySelector("[data-note-preview]"),noteSelector="sup.rich-footnote[data-note]";
let noteTarget=null,notePosition=null;
function refreshNotes(){
  const refs=Array.from(surface.querySelectorAll(noteSelector));
  refs.forEach((ref,i)=>{
    const label="["+(i+1)+"]";
    if(ref.textContent!==label||ref.childElementCount)ref.textContent=label;
    if(ref.getAttribute("contenteditable")!=="false")ref.setAttribute("contenteditable","false");
  });
  notePreview.hidden=!refs.length||surface.hidden;
  const title=document.createElement("strong");title.textContent="Примечания";
  const list=document.createElement("ol");
  refs.forEach(ref=>{
    const li=document.createElement("li"),edit=document.createElement("button");
    edit.type="button";edit.className="secondary rich-note-edit";edit.textContent="Изменить";
    edit.addEventListener("click",()=>openNote(ref));
    li.append(document.createTextNode(ref.dataset.note+" "),edit);list.append(li);
  });
  notePreview.replaceChildren(title,list);
}
function openNote(target=null){
  if(busy||sourceActive()||noteDialog.open)return;
  remember();
  noteTarget=target&&inside(target)?target:null;
  if(!noteTarget){
    const node=validRange(range)?range.endContainer:null;
    const el=node?.nodeType===1?node:node?.parentElement;
    noteTarget=el?.closest(noteSelector)||null;
  }
  notePosition=validRange(range)?range.cloneRange():null;
  if(!notePosition){notePosition=document.createRange();notePosition.selectNodeContents(surface);}
  notePosition.collapse(false); // Keep selected text and insert after it.
  const end=notePosition.endContainer,el=end.nodeType===1?end:end.parentElement;
  const link=el.closest("a");
  if(link&&inside(link))notePosition.setStartAfter(link);
  notePosition.collapse(true);
  noteText.value=noteTarget?.dataset.note||"";
  noteError.hidden=true;noteDelete.hidden=!noteTarget;noteDialog.showModal();noteText.focus();
}
function noteHistory(before){
  refreshNotes();
  const after=surface.innerHTML;
  if(before!==after){
    formatUndo.push({before,after});formatRedo.length=0;
    while(formatUndo.length>4||formatUndo.reduce((n,item)=>n+item.before.length+item.after.length,0)>12*1024*1024&&formatUndo.length>1)formatUndo.shift();
  }
}
noteDialog.querySelector("[data-note-save]").addEventListener("click",()=>{
  const note=noteText.value.trim();
  if(!note||note.length>8000||new Blob([note]).size>16000){
    noteError.textContent="Введите примечание (до 8 000 знаков и 16 КБ).";noteError.hidden=false;return;
  }
  if(!noteTarget&&surface.querySelectorAll(noteSelector).length>=500){
    noteError.textContent="В материале допускается до 500 сносок.";noteError.hidden=false;return;
  }
  if(!noteTarget&&!validRange(notePosition)){
    noteError.textContent="Место вставки утрачено. Закройте окно и поставьте курсор заново.";noteError.hidden=false;return;
  }
  const before=surface.innerHTML,ref=noteTarget||document.createElement("sup");
  if(noteTarget&&!inside(noteTarget))return;
  ref.className="rich-footnote";ref.dataset.note=note;ref.setAttribute("contenteditable","false");
  if(!noteTarget){ref.textContent="[1]";notePosition.insertNode(ref);}
  noteHistory(before);
  const caret=document.createRange();caret.setStartAfter(ref);caret.collapse(true);range=caret;
  noteDialog.close();restore();tell("Сноска сохранена в тексте. Сохраните материал.");
});
noteDelete.addEventListener("click",()=>{
  if(!noteTarget||!inside(noteTarget))return;
  const before=surface.innerHTML;const caret=document.createRange();caret.setStartBefore(noteTarget);caret.collapse(true);
  noteTarget.remove();noteHistory(before);range=caret;noteDialog.close();restore();tell("Сноска удалена.");
});
noteDialog.querySelector("[data-note-cancel]").addEventListener("click",()=>noteDialog.close());
noteDialog.addEventListener("close",()=>{noteTarget=null;notePosition=null;});
surface.addEventListener("click",e=>{const ref=e.target.closest(noteSelector);if(ref){e.preventDefault();openNote(ref);}});
new MutationObserver(refreshNotes).observe(surface,{childList:true,subtree:true,characterData:true,attributes:true,attributeFilter:["data-note","class","contenteditable","hidden"]});
const toolbar=box.querySelector(".rich-toolbar");
const sourcePanel=box.querySelector("[data-rich-source-panel]"),sourceText=box.querySelector("[data-rich-source]"),sourceButton=toolbar.querySelector('[data-action="source"]');
let pendingImportFile=null;
const importDialog=box.querySelector("[data-rich-import-dialog]"),markdownText=importDialog.querySelector("[data-rich-markdown]"),
  docxFile=box.querySelector("[data-rich-docx-file]"),mdFile=box.querySelector("[data-rich-md-file]");
function markImportPosition(){
  remember();importPosition=validRange(range)?range.cloneRange():document.createRange();
  if(!validRange(range)){importPosition.selectNodeContents(surface);importPosition.collapse(false);}
}
function cancelImport(){
  if(validRange(importPosition)){range=importPosition.cloneRange();}
  importPosition=null;restore();remember();
}
function markdownHTML(source){
  if(typeof window.marked?.parse!=="function")throw Error("Не удалось загрузить преобразователь Markdown.");
  if(new Blob([source]).size>4*1024*1024)throw Error("Markdown превышает 4 МБ.");
  return window.marked.parse(source,{gfm:true,async:false});
}
async function runImport(format,source){
  if(busy)return;
  busy=true;surface.setAttribute("aria-busy","true");tell("Преобразование и проверка текста…");
  let inserted=false;
  try{
    if(!validRange(importPosition))throw Error("Место вставки утрачено. Повторите команду.");
    const payload=new FormData();
    payload.append("csrf",form.querySelector('input[name="csrf"]').value);
    if(format==="docx"){
      if(source.size>8*1024*1024)throw Error("Документ Word превышает 8 МБ.");
      payload.append("format","docx");payload.append("document",source);
    }else{
      const markup=format==="markdown"?markdownHTML(source):source;
      if(new Blob([markup]).size>4*1024*1024)throw Error("Импортируемый HTML превышает 4 МБ. Разделите текст на части.");
      payload.append("format","html");payload.append("source",markup);
    }
    const response=await fetch(box.dataset.importUrl,{method:"POST",credentials:"same-origin",cache:"no-store",body:payload});
    let data;try{data=await response.json();}catch{throw Error("Сервер не принял документ. Проверьте размер запроса и сеанс входа.");}
    if(!response.ok||typeof data.html!=="string")throw Error(data.error||"Не удалось импортировать документ.");
    if(!validRange(importPosition))throw Error("Место вставки утрачено. Повторите команду.");
    if(!data.html.trim())throw Error("В документе не найдено содержимое.");
    // Only approved HTML is parsed on the client. Check total size/image limits
    // including the existing article before changing it.
    const removed=document.createElement("div");removed.append(importPosition.cloneContents());
    const approved=document.createElement("template");approved.innerHTML=data.html;
    if(surface.querySelectorAll("img").length-removed.querySelectorAll("img").length+approved.content.querySelectorAll("img").length>12)throw Error("В сумме получилось больше 12 изображений. Импорт отменён.");
    if(new Blob([surface.innerHTML,data.html]).size-new Blob([removed.innerHTML]).size>4*1024*1024)throw Error("Материал превысит 4 МБ. Импорт отменён.");
    range=importPosition.cloneRange();importPosition=null;
    restore();applyingImport=true;try{if(!document.execCommand("insertHTML",false,data.html))throw Error("Браузер не смог вставить преобразованный текст.");}finally{applyingImport=false;}
    inserted=true;
    const warnings=Array.isArray(data.warnings)?data.warnings.filter(w=>typeof w==="string"):[];
    tell("Текст вставлен. Сохраните материал."+(warnings.length?" "+warnings.join(" "):""));
  }catch(e){tell(e.message||"Не удалось импортировать текст. Существующий текст не изменён.");}
  finally{
    busy=false;surface.removeAttribute("aria-busy");
    if(!inserted&&importPosition)cancelImport();else remember();
  }
  return inserted;
}
function selectImportFile(control){markImportPosition();pendingImportFile=control;control.value="";control.click();}
window.addEventListener("focus",()=>{const control=pendingImportFile;if(!control)return;setTimeout(()=>{if(pendingImportFile===control&&!control.files.length){pendingImportFile=null;if(importPosition&&!busy)cancelImport();}},400);});
for(const control of [docxFile,mdFile]){
  control.addEventListener("cancel",()=>{pendingImportFile=null;if(importPosition&&!busy)cancelImport();});
  control.addEventListener("change",async()=>{
    pendingImportFile=null;const f=control.files[0];control.value="";
    if(!f){if(importPosition)cancelImport();return;}
    if(control===docxFile){await runImport("docx",f);return;}
    try{
      if(f.size>4*1024*1024)throw Error("Markdown превышает 4 МБ.");
      const source=new TextDecoder("utf-8",{fatal:true}).decode(await f.arrayBuffer());
      await runImport("markdown",source);
    }catch(e){tell(e.message||"Файл Markdown должен быть в UTF-8.");cancelImport();}
  });
}
function pasteMarkdown(){
  markImportPosition();importDialog.showModal();markdownText.focus();
}
importDialog.querySelector("[data-rich-import-ok]").addEventListener("click",()=>{
  const text=markdownText.value;if(!text.trim()){tell("Вставьте исходный Markdown.");return;}
  importDialog.close("ok");void runImport("markdown",text).then(ok=>{if(ok)markdownText.value="";});
});
importDialog.querySelector("[data-rich-import-cancel]").addEventListener("click",()=>importDialog.close("cancel"));
importDialog.addEventListener("close",()=>{if(importDialog.returnValue!=="ok"&&importPosition)cancelImport();importDialog.returnValue="";});
async function clipboardImport(plainOnly){
  // Clipboard read permission is optional. Keyboard shortcuts remain usable.
  markImportPosition();
  try{
    if(plainOnly){
      const value=await navigator.clipboard.readText();if(!value)throw Error("Пустой буфер.");
      cancelImport();command("insertText",value);tell("Вставлен обычный текст.");return;
    }
    if(typeof navigator.clipboard?.read!=="function")throw Error("Нет доступа.");
    const items=await navigator.clipboard.read();
    for(const item of items){if(item.types.includes("text/html")){await runImport("html",await (await item.getType("text/html")).text());return;}}
    for(const item of items){if(item.types.includes("text/plain")){const value=await (await item.getType("text/plain")).text();cancelImport();command("insertText",value);return;}}
    throw Error("В буфере нет текста.");
  }catch{cancelImport();tell(plainOnly?"Нажмите Ctrl+Shift+V, чтобы вставить обычный текст.":"Нажмите Ctrl+V, чтобы вставить текст с форматированием.");}
}
let sourceOriginal="",sourceApproved=null,sourceImages={};
// Short image references exist only in this HTML editing session.
function compactSource(){
  const copy=surface.cloneNode(true);
  sourceImages={};
  const seen=new Map();
  for(const image of copy.querySelectorAll("img[src]")){
    const src=image.getAttribute("src");
    if(!src.startsWith("data:image/"))continue;
    let key=seen.get(src);
    if(!key){key="cms-image:"+(seen.size+1);seen.set(src,key);sourceImages[key]=src;}
    image.setAttribute("src",key);
  }
  return copy.innerHTML;
}
const sourceActive=()=>!sourcePanel.hidden;
const visualHint=status.textContent;
function showSourceMode(active){
  sourcePanel.hidden=!active;surface.hidden=active;refreshNotes();
  sourceButton.setAttribute("aria-pressed",String(active));
  sourceButton.title=active?"Вернуться к визуальному редактору":"Показать HTML-код";
  sourceButton.setAttribute("aria-label",sourceButton.title);
  for(const control of toolbar.querySelectorAll("button,input,select")){
    if(control!==sourceButton&&control.dataset.action!=="expand")control.disabled=active;
  }
}
async function checkSource(code){
  if(new Blob([code]).size>4*1024*1024)throw Error("HTML с изображениями превышает 4 МБ.");
  const payload=new FormData();
  payload.append("csrf",form.querySelector('input[name="csrf"]').value);
  payload.append("source",code);
  payload.append("source_images",JSON.stringify(sourceImages));
  const response=await fetch(box.dataset.sourceUrl,{method:"POST",credentials:"same-origin",cache:"no-store",body:payload});
  let data;try{data=await response.json();}catch{throw Error("Сервер не принял HTML. Проверьте размер запроса и сеанс входа.");}
  if(!response.ok||typeof data.html!=="string"||typeof data.text!=="string")throw Error(data.error||"Не удалось проверить HTML.");
  return data;
}
function sourceChecking(active){
  busy=active;sourceText.readOnly=active;sourceButton.disabled=active;
  sourcePanel.setAttribute("aria-busy",String(active));
}
async function toggleSource(){
  closeMenu();
  if(!sourceActive()){
    pickFigure(null);imagePosition=null;
    sourceText.value=compactSource();sourceOriginal=sourceText.value;sourceApproved=null;
    showSourceMode(true);sourceText.focus();sourceText.setSelectionRange(0,0);
    tell("Режим HTML. Повторное нажатие на кнопку возвращает к визуальному редактору.");
    return;
  }
  if(sourceText.value===sourceOriginal){
    showSourceMode(false);sourceApproved=null;sourceImages={};restore();tell(visualHint);return;
  }
  const raw=sourceText.value;sourceChecking(true);
  tell("Проверка HTML на сервере…");
  try{
    const checked=await checkSource(raw);
    // Never place unsanitized user source in the live editor DOM.
    surface.innerHTML=checked.html;
    sourceApproved=null;sourceImages={};range=null;imagePosition=null;
    showSourceMode(false);restore();
    tell("HTML проверен и применён. Сохраните материал.");
  }catch(e){
    tell(e.message||"Ошибка проверки HTML. Код сохранён в поле редактора.");
  }finally{
    sourceChecking(false);
    if(sourceActive())sourceText.focus();
  }
}
sourceText.addEventListener("input",()=>{sourceApproved=null;});
sourceText.addEventListener("keydown",e=>{
  if(e.key==="Escape"&&!busy&&box.classList.contains("rich-expanded"))toolbar.querySelector('[data-action="expand"]').click();
});
async function prepareSourceSubmit(submitter){
  const raw=sourceText.value;sourceChecking(true);tell("Проверка HTML перед сохранением…");
  try{
    const checked=await checkSource(raw);
    sourceApproved={source:raw,html:checked.html,text:checked.text};
  }catch(e){tell(e.message||"Не удалось проверить HTML. Код сохранён в поле редактора.");return;}
  finally{sourceChecking(false);}
  if(submitter)form.requestSubmit(submitter);else form.requestSubmit();
}
let openMenu=null;
function closeMenu(focus=false){
  if(!openMenu)return;
  const {toggle,menu}=openMenu;menu.hidden=true;toggle.setAttribute("aria-expanded","false");openMenu=null;
  if(focus)toggle.focus();
}
function toggleMenu(toggle){
  const wasOpen=openMenu?.toggle===toggle;
  closeMenu();if(wasOpen)return;
  const menu=box.querySelector('[data-rich-menu="'+toggle.dataset.menuToggle+'"]');
  if(!menu)return;
  menu.hidden=false;toggle.setAttribute("aria-expanded","true");openMenu={toggle,menu};
  menu.classList.remove("rich-menu-end");
  if(menu.getBoundingClientRect().right>window.innerWidth-8)menu.classList.add("rich-menu-end");
}
toolbar.addEventListener("mousedown",e=>{if(e.target.closest("button"))e.preventDefault();});
document.addEventListener("pointerdown",e=>{if(openMenu&&!openMenu.menu.contains(e.target)&&!openMenu.toggle.contains(e.target))closeMenu();});
document.addEventListener("focusin",e=>{if(openMenu&&!toolbar.contains(e.target))closeMenu();});
toolbar.addEventListener("keydown",e=>{
  if(e.key==="Escape"&&openMenu){e.preventDefault();closeMenu(true);return;}
  const toggle=e.target.closest("[data-menu-toggle]");
  if(toggle&&e.key==="ArrowDown"){e.preventDefault();if(openMenu?.toggle!==toggle)toggleMenu(toggle);openMenu?.menu.querySelector("button,input")?.focus();return;}
  if(!openMenu||!openMenu.menu.contains(e.target)||!["ArrowDown","ArrowUp"].includes(e.key)||e.target.matches("input"))return;
  const choices=Array.from(openMenu.menu.querySelectorAll("button,input"));
  const i=choices.indexOf(document.activeElement);e.preventDefault();choices[(i+(e.key==="ArrowDown"?1:-1)+choices.length)%choices.length]?.focus();
});
window.addEventListener("resize",()=>closeMenu());
for(const control of box.querySelectorAll("select[data-command]")){
  control.addEventListener("change",()=>{if(control.value)command(control.dataset.command,control.value);control.selectedIndex=0;});
}
function quote(epigraph){
  restore();const sel=getSelection(),r=sel.getRangeAt(0);
  const current=selectionElement()?.closest("blockquote");
  if(current&&inside(current)){current.classList.toggle("rich-epigraph",epigraph);return;}
  const content=document.createElement("div");content.append(r.cloneContents());
  insert("<blockquote"+(epigraph?' class="rich-epigraph"':"")+">"+(content.innerHTML||"<br>")+"</blockquote><p><br></p>");
}
function dimensions(){const rows=prompt("Число строк (1–30, включая заголовок)","3");if(rows===null)return;const cols=prompt("Число столбцов (1–12)","3");if(cols===null)return;const r=Number(rows),c=Number(cols);if(!Number.isInteger(r)||!Number.isInteger(c)||r<1||r>30||c<1||c>12){tell("Допустимо 1–30 строк и 1–12 столбцов.");return;}let out="<table><tbody>";for(let i=0;i<r;i++){out+="<tr>";for(let j=0;j<c;j++){const t=i===0?"th":"td";out+="<"+t+"><br></"+t+">";}out+="</tr>";}insert(out+"</tbody></table><p><br></p>");}
function tableAction(action){
  restore();const cell=selectionElement()?.closest("td,th"),table=cell?.closest("table");
  if(!cell||!table||!inside(table)){tell("Поставьте курсор в ячейку таблицы.");return;}
  const row=cell.parentElement,index=cell.cellIndex;
  const rows=Array.from(table.rows);
  if(rows.some(r=>Array.from(r.cells).some(c=>c.colSpan!==1||c.rowSpan!==1))){tell("Изменение структуры объединённых ячеек пока не поддерживается.");return;}
  const empty=(r,idx)=>{const c=document.createElement(r.cells[0]?.tagName||"TD");c.append(document.createElement("br"));r.insertBefore(c,r.cells[idx]||null);};
  if(action==="row-add"&&rows.length<30){const n=document.createElement("tr");for(let i=0;i<row.cells.length;i++){const td=document.createElement("td");td.append(document.createElement("br"));n.append(td);}row.after(n);}
  else if(action==="col-add"&&row.cells.length<12){for(const r of rows)empty(r,index+1);}
  else if(action==="row-del"){if(rows.length===1)table.remove();else row.remove();}
  else if(action==="col-del"){if(row.cells.length===1)table.remove();else for(const r of rows){if(r.cells[index])r.deleteCell(index);}}
  else if(action==="table-del"){table.remove();}
  else tell("Достигнут предел размера таблицы.");
  range=null;restore();remember();
}
function photoOptions(fig=null,source=""){
  const dialog=box.querySelector("[data-rich-photo-dialog]");
  const alt=dialog.querySelector("[data-photo-alt]"),caption=dialog.querySelector("[data-photo-caption]"),pos=dialog.querySelector("[data-photo-position]"),width=dialog.querySelector("[data-photo-width]");
  alt.value=fig?.querySelector("img")?.alt||"";caption.value=fig?.querySelector("figcaption")?.textContent||"";
  const sourceInput=dialog.querySelector("[data-photo-source]");sourceInput.value=source||fig?.querySelector("img")?.getAttribute("data-source-url")||"";dialog.querySelector("[data-photo-source-label]").hidden=!sourceInput.value;
  pos.value=["left","center","right"].find(v=>fig?.classList.contains("rich-img-"+v))||"center";
  width.value=["25","50","75","100"].find(v=>fig?.classList.contains("rich-w"+v))||(pos.value==="center"?"75":"50");
  return new Promise(resolve=>{
    dialog.returnValue="";
    const ok=dialog.querySelector("[data-photo-ok]"),cancel=dialog.querySelector("[data-photo-cancel]");
    ok.onclick=()=>dialog.close("ok");cancel.onclick=()=>dialog.close("cancel");
    dialog.addEventListener("close",()=>resolve(dialog.returnValue==="ok"?{alt:alt.value,caption:caption.value,cls:"rich-img-"+pos.value+" rich-w"+width.value}:null),{once:true});
    dialog.showModal();
  });
}
let imageOriginal=false;
async function imageData(f,original=false){
  if(f.size<1||f.size>5*1024*1024)throw Error("Выберите JPEG, PNG, WebP или GIF до 5 МБ.");
  const payload=new FormData();
  payload.append("csrf",form.querySelector('input[name="csrf"]').value);
  payload.append("image",f);
  payload.append("original",original?"1":"0");
  const response=await fetch(box.dataset.imageUrl,{method:"POST",credentials:"same-origin",cache:"no-store",body:payload});
  let data;try{data=await response.json();}catch{throw Error("Сервер не принял изображение. Проверьте PHP upload_max_filesize и post_max_size.");}
  if(!response.ok||typeof data.src!=="string"||!/^data:image\/(?:jpeg|png|webp|gif);base64,[A-Za-z0-9+/]+={0,2}$/.test(data.src))throw Error(data.error||"Не удалось обработать изображение.");
  return data;
}

async function remoteImageData(url,original=false){
  const payload=new FormData();
  payload.append("csrf",form.querySelector('input[name="csrf"]').value);
  payload.append("url",url);payload.append("original",original?"1":"0");
  const response=await fetch(box.dataset.imageUrl,{method:"POST",credentials:"same-origin",cache:"no-store",body:payload});
  let data;try{data=await response.json();}catch{throw Error("Сервер не смог скачать изображение. Проверьте PHP cURL и соединение.");}
  if(!response.ok||typeof data.src!=="string"||typeof data.source!=="string"||!/^data:image\/(?:jpeg|png|webp|gif|svg\+xml);base64,[A-Za-z0-9+/]+={0,2}$/.test(data.src))throw Error(data.error||"Не удалось скачать изображение.");
  return data;
}
const remoteDialog=box.querySelector("[data-image-url-dialog]"),remoteURL=remoteDialog.querySelector("[data-image-remote-url]"),remoteOriginal=remoteDialog.querySelector("[data-image-remote-original]"),remoteError=remoteDialog.querySelector("[data-image-remote-error]"),remoteOK=remoteDialog.querySelector("[data-image-remote-ok]"),remoteCancel=remoteDialog.querySelector("[data-image-remote-cancel]");
function remoteMessage(s=""){remoteError.textContent=s;remoteError.hidden=!s;}
function remoteOpen(){
  if(surface.querySelectorAll("img").length>=12){tell("Не более 12 изображений в материале.");return;}
  markImagePosition();remoteURL.value="";remoteOriginal.checked=false;remoteMessage();remoteDialog.showModal();remoteURL.focus();
}
remoteCancel.addEventListener("click",()=>{if(!busy)remoteDialog.close();});
remoteDialog.addEventListener("cancel",e=>{if(busy)e.preventDefault();});
remoteDialog.addEventListener("close",()=>{if(!busy)releaseImagePosition();});
remoteOK.addEventListener("click",async()=>{
  if(busy)return;
  if(!remoteURL.value.trim()||!remoteURL.checkValidity()){remoteMessage("Введите прямой HTTP(S)-адрес изображения.");return;}
  busy=true;remoteURL.disabled=remoteOriginal.disabled=remoteOK.disabled=remoteCancel.disabled=true;remoteMessage();remoteOK.textContent="Скачивание…";
  try{
    const data=await remoteImageData(remoteURL.value.trim(),remoteOriginal.checked);
    if(new Blob([surface.innerHTML,data.src,data.source]).size>4*1024*1024-2048)throw Error("Текст вместе с изображениями превышает 4 МБ.");
    remoteDialog.close();
    const opts=await photoOptions(null,data.source);if(!opts)return;
    insertImageAtPosition(data.src,{...opts,source:data.source});
    tell("Изображение скачано и вставлено: "+Math.ceil(data.originalBytes/1024)+" → "+Math.ceil(data.bytes/1024)+" КБ. Сохраните материал. "+(data.notice||""));
  }catch(e){if(remoteDialog.open)remoteMessage(e.message||"Ошибка загрузки.");else tell(e.message||"Ошибка вставки.");}
  finally{
    if(!remoteDialog.open)releaseImagePosition();
    busy=false;remoteURL.disabled=remoteOriginal.disabled=remoteOK.disabled=remoteCancel.disabled=false;remoteOK.textContent="Скачать и вставить";
  }
});

const svgFile=box.querySelector("[data-rich-svg-file]"),svgDialog=box.querySelector("[data-rich-svg-dialog]"),svgSource=svgDialog.querySelector("[data-svg-source]"),svgError=svgDialog.querySelector("[data-svg-error]"),svgOK=svgDialog.querySelector("[data-svg-ok]"),svgCancel=svgDialog.querySelector("[data-svg-cancel]");
for(const chooser of [file,svgFile])chooser.addEventListener("cancel",releaseImagePosition);
// If the picker was cancelled on an older browser, the next deliberate editor interaction resets the bookmark.
surface.addEventListener("pointerdown",()=>{if(!busy&&!svgDialog.open)releaseImagePosition();});
surface.addEventListener("keydown",()=>{if(!busy&&!svgDialog.open)releaseImagePosition();});
function svgMessage(s=""){svgError.textContent=s;svgError.hidden=!s;}
async function checkedSVG(source,checkCount=true){
  if(!source.trim()||new Blob([source]).size>512*1024)throw Error("SVG должен содержать код UTF-8 объёмом до 512 КБ.");
  if(checkCount&&surface.querySelectorAll("img").length>=12)throw Error("Не более 12 изображений в материале.");
  const request=new URLSearchParams({csrf:form.querySelector('input[name="csrf"]').value,svg:source});
  const response=await fetch(svgDialog.dataset.svgUrl,{method:"POST",credentials:"same-origin",cache:"no-store",body:request});
  let data;try{data=await response.json();}catch{throw Error("Сервер не принял SVG. Обновите страницу и повторите.");}
  if(!response.ok||typeof data.src!=="string")throw Error(data.error||"SVG отклонён сервером.");
  if(!/^data:image\/svg\+xml;base64,[A-Za-z0-9+/]+={0,2}$/.test(data.src))throw Error("Некорректный ответ сервера.");
  return data.src;
}
async function insertCheckedSVG(src){
  const opts=await photoOptions();if(!opts)return;
  if(new Blob([surface.innerHTML,src]).size>4*1024*1024-2048)throw Error("Текст вместе с изображениями должен занимать не более 4 МБ.");
  insertImageAtPosition(src,opts);
  tell("Проверенное векторное изображение вставлено.");
}
svgFile.addEventListener("change",async()=>{
  const f=svgFile.files[0];svgFile.value="";if(!f||busy){releaseImagePosition();return;}
  busy=true;
  try{
    if(!/\.svg$/i.test(f.name)||f.size>512*1024)throw Error("Выберите файл .svg до 512 КБ.");
    const source=new TextDecoder("utf-8",{fatal:true}).decode(await f.arrayBuffer());
    const src=await checkedSVG(source);await insertCheckedSVG(src);
  }catch(e){tell(e.message||"Не удалось вставить SVG.");}finally{releaseImagePosition();busy=false;}
});
svgCancel.addEventListener("click",()=>{if(!busy)svgDialog.close();});
svgDialog.addEventListener("close",()=>{if(!busy)releaseImagePosition();});
svgDialog.addEventListener("cancel",e=>{if(busy)e.preventDefault();});
svgOK.addEventListener("click",async()=>{
  if(busy)return;
  busy=true;svgOK.disabled=true;svgCancel.disabled=true;svgMessage();
  try{
    const src=await checkedSVG(svgSource.value);
    svgDialog.close();
    await insertCheckedSVG(src);
  }catch(e){if(svgDialog.open)svgMessage(e.message||"SVG отклонён.");else tell(e.message||"Не удалось вставить SVG.");}
  finally{if(!svgDialog.open)releaseImagePosition();busy=false;svgOK.disabled=false;svgCancel.disabled=false;}
});
file.addEventListener("change",async()=>{
  const f=file.files[0];file.value="";if(!f||busy){releaseImagePosition();return;}
  busy=true;try{
    if(surface.querySelectorAll("img").length>=12)throw Error("Не более 12 фото в одном материале.");
    const result=await imageData(f,imageOriginal),src=result.src,opts=await photoOptions();if(!opts)return;
    if(new Blob([surface.innerHTML,src]).size>4*1024*1024-2048)throw Error("Текст вместе с изображениями должен занимать не более 4 МБ.");
    insertImageAtPosition(src,opts);
    tell("Изображение вставлено: "+result.width+" × "+result.height+" px, "+Math.ceil(result.bytes/1024)+" КБ (исходный файл "+Math.ceil(result.originalBytes/1024)+" КБ). "+(result.notice||""));
  }catch(e){tell(e.message||"Ошибка загрузки изображения.");}finally{releaseImagePosition();busy=false;}
});

const linkDialog=box.querySelector("[data-rich-link-dialog]");
const linkKind=linkDialog.querySelector("[data-link-kind]"),linkLabel=linkDialog.querySelector("[data-link-label]"),linkQuery=linkDialog.querySelector("[data-link-query]"),linkURL=linkDialog.querySelector("[data-link-url]"),linkResults=linkDialog.querySelector("[data-link-results]"),linkChosen=linkDialog.querySelector("[data-link-chosen]"),linkError=linkDialog.querySelector("[data-link-error]");
let linkTarget=null,linkOriginal=null,linkRange=null,linkInitialLabel="",linkTimer=null,linkAbort=null,linkEpoch=0;
function internalID(href){return /^material\.php\?id=([1-9]\d*)$/.exec(href||"")?.[1]||null;}
function linkMessage(message=""){linkError.textContent=message;linkError.hidden=!message;}
function anchorAt(node){const element=node?.nodeType===1?node:node?.parentElement;const a=element?.closest("a");return a&&inside(a)?a:null;}
function currentAnchor(r){const a=anchorAt(r.startContainer);return a&&a===anchorAt(r.endContainer)?a:null;}
function setTarget(item){
  linkTarget=item;
  linkChosen.textContent=item?"Выбрано: "+item.title+" (№"+item.id+")":"Материал не выбран.";
}
function stopLinkSearch(){clearTimeout(linkTimer);linkAbort?.abort();linkAbort=null;linkEpoch++;}
async function findLinkTargets(id=null){
  stopLinkSearch();const epoch=linkEpoch,controller=new AbortController();linkAbort=controller;
  const address=new URL(linkDialog.dataset.searchUrl,location.origin);
  if(id)address.searchParams.set("id",id);else address.searchParams.set("q",linkQuery.value.trim());
  linkResults.textContent="Поиск…";
  try{
    const response=await fetch(address,{signal:controller.signal,credentials:"same-origin",cache:"no-store"});
    const data=await response.json();
    if(epoch!==linkEpoch||!linkDialog.open)return;
    if(!response.ok||!Array.isArray(data.items))throw Error(data.error||"Не удалось выполнить поиск.");
    if(id){
      if(data.items.length){setTarget(data.items[0]);linkResults.textContent="";}
      else{linkResults.textContent="Материал не опубликован или удалён. Можно выбрать другой.";}
      return;
    }
    linkResults.replaceChildren();
    for(const item of data.items){
      const b=document.createElement("button");b.type="button";b.className="rich-link-result";
      const title=document.createElement("strong");title.textContent=item.title;
      const details=document.createElement("small");details.textContent=item.type+" · №"+item.id;
      b.append(title,details);b.setAttribute("aria-pressed",String(linkTarget?.id===item.id));
      b.addEventListener("click",()=>{setTarget(item);for(const other of linkResults.querySelectorAll("button"))other.setAttribute("aria-pressed",String(other===b));linkMessage();});
      linkResults.append(b);
    }
    if(!data.items.length)linkResults.textContent="Материалы не найдены.";
    else if(data.more){const p=document.createElement("small");p.textContent="Показаны первые 30 результатов. Уточните название.";linkResults.append(p);}
  }catch(e){if(e.name!=="AbortError"&&epoch===linkEpoch)linkResults.textContent=e.message||"Ошибка поиска.";}
}
function showLinkKind(){
  const internal=linkKind.value==="internal";
  linkDialog.querySelector("[data-link-internal]").hidden=!internal;
  linkDialog.querySelector("[data-link-external]").hidden=internal;
  linkMessage();
  if(internal)findLinkTargets();else stopLinkSearch();
}
linkKind.addEventListener("change",showLinkKind);
linkQuery.addEventListener("input",()=>{stopLinkSearch();linkTimer=setTimeout(()=>findLinkTargets(),200);});
function openLink(kind){
  restore();
  const r=getSelection().getRangeAt(0);
  const anchor=currentAnchor(r);
  if(kind==="edit"&&!anchor){tell("Поставьте курсор внутрь ссылки, которую хотите изменить.");return;}
  linkOriginal=anchor;linkRange=r.cloneRange();
  const href=anchor?.getAttribute("href")||"",id=internalID(href);
  linkInitialLabel=anchor?.textContent??r.toString();
  linkLabel.value=linkInitialLabel;
  linkKind.value=kind==="edit"?(id?"internal":"external"):kind;
  linkURL.value=id?"":href;
  linkQuery.value="";setTarget(null);linkMessage();
  // Existing targets remain identifiable even when the linked article is no longer published.
  if(id)setTarget({id,title:"Материал №"+id});
  linkDialog.showModal();showLinkKind();
  if(id&&linkKind.value==="internal")findLinkTargets(id);
  if(linkKind.value==="internal")linkQuery.focus();else linkURL.focus();
}
function removeLink(){
  restore();const r=getSelection().getRangeAt(0),a=currentAnchor(r);
  if(a){
    const parent=a.parentNode,children=Array.from(a.childNodes);
    a.replaceWith(...children);
    const next=document.createRange();next.selectNodeContents(parent);next.collapse(false);range=next;restore();remember();
  }else if(!r.collapsed){command("unlink");}
  else tell("Поставьте курсор внутрь ссылки.");
}
function applyLink(){
  linkMessage();
  let href;
  if(linkKind.value==="internal"){
    if(!linkTarget||!/^[1-9]\d*$/.test(linkTarget.id)){linkMessage("Выберите материал из результатов поиска.");return;}
    href="material.php?id="+linkTarget.id;
  }else{
    const raw=linkURL.value.trim();
    try{const u=new URL(raw);if(!["http:","https:"].includes(u.protocol)||u.href.length>2048)throw Error();href=u.href;}catch{linkMessage("Введите корректный адрес HTTP или HTTPS.");return;}
  }
  const label=linkLabel.value.trim()||(linkKind.value==="internal"?linkTarget.title:href);
  if(!label){linkMessage("Введите текст ссылки.");return;}
  if(linkOriginal&&inside(linkOriginal)){
    linkOriginal.setAttribute("href",href);
    if(label!==linkInitialLabel)linkOriginal.textContent=label;
    const r=document.createRange();r.setStartAfter(linkOriginal);r.collapse(true);range=r;
  }else{
    if(!linkRange||!inside(linkRange.commonAncestorContainer)){linkMessage("Выделение утрачено. Закройте окно и выделите текст снова.");return;}
    const r=linkRange;
    const block=n=>{const el=n.nodeType===1?n:n.parentElement;return el.closest("p,div,h1,h2,h3,h4,h5,h6,li,td,th,blockquote,pre,figcaption")||surface;};
    if(!r.collapsed&&(block(r.startContainer)!==block(r.endContainer)||Array.from(surface.querySelectorAll("a,figure,table")).some(n=>r.intersectsNode(n)&&!(n.matches("table,figure")&&n.contains(r.startContainer)&&n.contains(r.endContainer))))){
      linkMessage("Выделите текст одного абзаца, не захватывая другие ссылки, изображения или таблицы.");return;
    }
    const a=document.createElement("a");a.setAttribute("href",href);
    if(!r.collapsed&&label===linkInitialLabel){a.append(r.extractContents());}else{r.deleteContents();a.textContent=label;}
    r.insertNode(a);r.setStartAfter(a);r.collapse(true);range=r.cloneRange();
  }
  linkDialog.close("ok");restore();remember();tell("Ссылка сохранена в тексте. Сохраните материал.");
}
linkDialog.querySelector("[data-link-ok]").addEventListener("click",applyLink);
linkDialog.querySelector("[data-link-cancel]").addEventListener("click",()=>linkDialog.close("cancel"));
linkDialog.addEventListener("keydown",e=>{if(e.key==="Enter"&&e.target.tagName==="INPUT"){e.preventDefault();if(e.target===linkQuery)findLinkTargets();else applyLink();}});
linkDialog.addEventListener("close",()=>{stopLinkSearch();if(linkDialog.returnValue!=="ok"&&linkRange&&inside(linkRange.commonAncestorContainer)){range=linkRange;restore();}linkOriginal=null;linkRange=null;linkDialog.returnValue="";});
surface.addEventListener("click",e=>{if(e.target.closest("a"))e.preventDefault();});

const galleryDialog=box.querySelector("[data-gallery-dialog]"),galleryLayout=galleryDialog.querySelector("[data-gallery-layout]"),galleryFiles=galleryDialog.querySelector("[data-gallery-files]"),galleryOriginal=galleryDialog.querySelector("[data-gallery-original]"),galleryItems=galleryDialog.querySelector("[data-gallery-items]"),galleryProgress=galleryDialog.querySelector("[data-gallery-progress]"),galleryError=galleryDialog.querySelector("[data-gallery-error]"),galleryOK=galleryDialog.querySelector("[data-gallery-ok]"),galleryCancel=galleryDialog.querySelector("[data-gallery-cancel]");
const galleryURLs=galleryDialog.querySelector("[data-gallery-urls]"),galleryURLAdd=galleryDialog.querySelector("[data-gallery-url-add]");
let galleryTarget=null,galleryEntries=[],galleryLoading=false;
function galleryMessage(message=""){galleryError.textContent=message;galleryError.hidden=!message;}
function currentGallery(){
  const found=selected?.closest(".rich-gallery")||selectionElement()?.closest(".rich-gallery");
  return found&&inside(found)?found:null;
}
function galleryButton(label,handler,disabled=false){
  const b=document.createElement("button");b.type="button";b.className="secondary";b.textContent=label;b.disabled=disabled;b.addEventListener("click",handler);return b;
}
function galleryBaseCount(){return surface.querySelectorAll("img").length-(galleryTarget?.querySelectorAll("img").length||0);}
function galleryRender(){
  galleryItems.replaceChildren();
  galleryEntries.forEach((entry,i)=>{
    const row=document.createElement("div");row.className="rich-gallery-entry";
    const preview=document.createElement("img");preview.src=entry.figure.querySelector("img").getAttribute("src");preview.alt="";
    const fields=document.createElement("div");
    const makeField=(label,value,max,change)=>{
      const l=document.createElement("label");l.textContent=label;
      const input=document.createElement("input");input.type="text";input.maxLength=max;input.value=value;input.disabled=galleryLoading;
      input.addEventListener("input",()=>change(input.value));l.append(input);fields.append(l);
    };
    makeField("Подпись "+(i+1),entry.caption,1000,v=>{entry.caption=v;});
    makeField("Описание изображения",entry.alt,500,v=>{entry.alt=v;});
    const origin=entry.figure.querySelector("img").getAttribute("data-source-url");
    if(origin){const info=document.createElement("p");info.className="muted";info.textContent="Источник: "+origin;fields.append(info);}
    const controls=document.createElement("div");controls.className="rich-gallery-entry-controls";
    const move=delta=>{const j=i+delta;if(j<0||j>=galleryEntries.length)return;[galleryEntries[i],galleryEntries[j]]=[galleryEntries[j],galleryEntries[i]];galleryRender();};
    controls.append(galleryButton("↑",()=>move(-1),galleryLoading||i===0),galleryButton("↓",()=>move(1),galleryLoading||i===galleryEntries.length-1),galleryButton("Удалить",()=>{galleryEntries.splice(i,1);galleryRender();},galleryLoading));
    controls.children[0].setAttribute("aria-label","Переместить изображение "+(i+1)+" раньше");
    controls.children[1].setAttribute("aria-label","Переместить изображение "+(i+1)+" позже");
    fields.append(controls);row.append(preview,fields);galleryItems.append(row);
  });
  galleryProgress.textContent="В галерее: "+galleryEntries.length+". В материале: "+(galleryBaseCount()+galleryEntries.length)+" из 12.";
  galleryOK.disabled=galleryLoading||galleryEntries.length<(galleryTarget?1:2);
}
function gallerySetLoading(on){
  galleryLoading=on;busy=on;galleryFiles.disabled=on;galleryURLs.disabled=on;galleryURLAdd.disabled=on;galleryLayout.disabled=on;galleryOriginal.disabled=on;galleryCancel.disabled=on;galleryRender();
}
function galleryOpen(layout,target=null){
  if(target&&!inside(target))return;
  galleryTarget=target;galleryEntries=[];
  if(target){
    // Preserve existing figures, including explicitly assigned hyperlinks and formatting.
    const children=Array.from(target.children);
    if(children.some(child=>child.tagName!=="FIGURE"||child.querySelectorAll("img").length!==1)||Array.from(target.childNodes).some(n=>n.nodeType===3&&n.textContent.trim())){
      galleryTarget=null;tell("Сложную разметку галереи измените в HTML-режиме.");return;
    }
    for(const child of children){
      const figure=child.cloneNode(true);figure.classList.remove("rich-selected");
      const alt=figure.querySelector("img").alt,caption=figure.querySelector("figcaption")?.textContent||"";
      galleryEntries.push({figure,alt,caption});
    }
    galleryLayout.value=target.classList.contains("rich-gallery-vertical")?"vertical":"horizontal";
  }else{
    if(surface.querySelectorAll("img").length>10){tell("Для новой галереи нужно место минимум для двух изображений (до 12 в материале).");return;}
    markImagePosition();galleryLayout.value=layout;
  }
  galleryOriginal.checked=false;galleryFiles.value="";galleryURLs.value="";galleryMessage();
  galleryOK.textContent=target?"Применить":"Вставить галерею";
  galleryRender();galleryDialog.showModal();
}
galleryFiles.addEventListener("change",async()=>{
  const chosen=Array.from(galleryFiles.files);galleryFiles.value="";
  if(!chosen.length||galleryLoading)return;
  if(galleryBaseCount()+galleryEntries.length+chosen.length>12){galleryMessage("Превышен общий лимит 12 изображений. Выберите меньше файлов.");return;}
  const original=galleryOriginal.checked;galleryMessage();gallerySetLoading(true);
  const errors=[],reports=[];
  try{
    for(let i=0;i<chosen.length;i++){
      const f=chosen[i];galleryProgress.textContent="Обработка "+(i+1)+" из "+chosen.length+"…";
      try{
        let src;
        if(/\.svg$/i.test(f.name)||f.type==="image/svg+xml"){
          if(f.size>512*1024)throw Error("SVG должен быть до 512 КБ.");
          src=await checkedSVG(new TextDecoder("utf-8",{fatal:true}).decode(await f.arrayBuffer()),false);
        }else{const result=await imageData(f,original);src=result.src;reports.push(f.name+": "+Math.ceil(result.originalBytes/1024)+" → "+Math.ceil(result.bytes/1024)+" КБ");}
        const figure=document.createElement("figure"),img=document.createElement("img");img.src=src;img.alt="";figure.append(img);
        galleryEntries.push({figure,alt:"",caption:""});
      }catch(e){errors.push(f.name+": "+(e.message||"Ошибка загрузки"));}
    }
  }finally{gallerySetLoading(false);galleryMessage(errors.join(" • "));galleryProgress.textContent+=(reports.length?" • "+reports.join(" • "):"");}
});
galleryURLAdd.addEventListener("click",async()=>{
  if(galleryLoading)return;
  const urls=galleryURLs.value.split(/\r?\n/).map(s=>s.trim()).filter(Boolean);
  if(!urls.length){galleryMessage("Введите хотя бы одну прямую ссылку.");return;}
  if(galleryBaseCount()+galleryEntries.length+urls.length>12){galleryMessage("Превышен общий лимит 12 изображений.");return;}
  const original=galleryOriginal.checked;galleryMessage();gallerySetLoading(true);
  const errors=[],failed=[],reports=[];
  try{
    for(let i=0;i<urls.length;i++){
      galleryProgress.textContent="Скачивание "+(i+1)+" из "+urls.length+"…";
      try{
        const data=await remoteImageData(urls[i],original);reports.push("Фото "+(i+1)+": "+Math.ceil(data.originalBytes/1024)+" → "+Math.ceil(data.bytes/1024)+" КБ");
        const figure=document.createElement("figure"),img=document.createElement("img");
        img.src=data.src;img.alt="";img.setAttribute("data-source-url",data.source);figure.append(img);
        galleryEntries.push({figure,alt:"",caption:""});
      }catch(e){failed.push(urls[i]);errors.push("Ссылка "+(i+1)+": "+(e.message||"Ошибка загрузки"));}
    }
    galleryURLs.value=failed.join("\n");
  }finally{gallerySetLoading(false);galleryMessage(errors.join(" • "));galleryProgress.textContent+=(reports.length?" • "+reports.join(" • "):"");}
});
galleryCancel.addEventListener("click",()=>{if(!galleryLoading)galleryDialog.close();});
galleryDialog.addEventListener("cancel",e=>{if(galleryLoading)e.preventDefault();});
galleryDialog.addEventListener("close",()=>{galleryTarget=null;galleryEntries=[];galleryItems.replaceChildren();releaseImagePosition();});
galleryOK.addEventListener("click",()=>{
  if(galleryLoading||galleryEntries.length<(galleryTarget?1:2))return;
  try{
    if(galleryTarget&&!inside(galleryTarget))throw Error("Галерея больше не находится в тексте.");
    if(galleryBaseCount()+galleryEntries.length>12)throw Error("Не более 12 изображений в материале.");
    const group=document.createElement("div");group.className="rich-gallery rich-gallery-"+galleryLayout.value;
    for(const entry of galleryEntries){
      const figure=entry.figure.cloneNode(true),img=figure.querySelector("img");img.alt=entry.alt;
      figure.classList.remove("rich-selected");
      let cap=figure.querySelector("figcaption");
      if(entry.caption){
        if(!cap){cap=document.createElement("figcaption");figure.append(cap);}
        if(cap.textContent!==entry.caption)cap.textContent=entry.caption;
      }else cap?.remove();
      group.append(figure);
    }
    const bytes=new Blob([surface.innerHTML]).size-(galleryTarget?new Blob([galleryTarget.outerHTML]).size:0)+new Blob([group.outerHTML]).size;
    if(bytes>4*1024*1024-2048)throw Error("Текст с галереей превышает 4 МБ. Удалите часть изображений или уменьшите их.");
    pickFigure(null);
    if(galleryTarget){galleryTarget.replaceWith(group);range=null;}
    else insertBlockAtPosition(group);
    galleryDialog.close();tell("Галерея сохранена в тексте. Сохраните материал.");
  }catch(e){galleryMessage(e.message||"Не удалось вставить галерею.");}
});

box.querySelector(".rich-toolbar").addEventListener("click",async e=>{
  const b=e.target.closest("button");if(!b)return;
  if(busy||importPosition){tell("Дождитесь завершения текущей операции.");return;}
  if(b.dataset.action==="source"){await toggleSource();return;}
  if(sourceActive()&&b.dataset.action!=="expand")return;
  if(b.dataset.menuToggle){remember();toggleMenu(b);return;}
  const chosenColor=b.dataset.color||(b.dataset.action==="custom-color"?toolbar.querySelector("[data-custom-color]").value:null);
  closeMenu();
  if(chosenColor&&/^#[0-9a-f]{6}$/i.test(chosenColor)){command("foreColor",chosenColor);return;}
  if(b.dataset.command){command(b.dataset.command,b.dataset.value||null);return;}
  const a=b.dataset.action;
  if(a==="footnote"){openNote();}
  else if(a==="import-docx"){selectImportFile(docxFile);}
  else if(a==="import-md"){selectImportFile(mdFile);}
  else if(a==="paste-md"){pasteMarkdown();}
  else if(a==="import-longread"){
    const editor=document.querySelector("[data-longread-editor]");
    if(editor){editor.open=true;editor.scrollIntoView({block:"start"});editor.querySelector("[data-longread-file]")?.focus();}
  }
  else if(a==="paste-formatted"||a==="paste-plain"){await clipboardImport(a==="paste-plain");}
  else if(a==="quote"||a==="epigraph"){quote(a==="epigraph");}
  else if(a==="link-internal"||a==="link-external"||a==="link-edit"){openLink(a.slice(5));}
  else if(a==="link-remove"){removeLink();}
  else if(a==="table")dimensions();
  else if(["row-add","col-add","row-del","col-del","table-del"].includes(a))tableAction(a);
  else if(a==="gallery-horizontal"||a==="gallery-vertical"){galleryOpen(a.slice(8));}
  else if(a==="gallery-edit"||a==="gallery-delete"){
    const target=currentGallery();
    if(!target){tell("Сначала щёлкните по изображению внутри галереи.");return;}
    if(a==="gallery-delete"){
      if(!confirm("Удалить всю галерею из материала?"))return;
      pickFigure(null);target.remove();range=null;return;
    }
    galleryOpen("",target);
  }
  else if(a==="image-url"){remoteOpen();}
  else if(a==="image"||a==="image-original"){imageOriginal=a==="image-original";markImagePosition();file.click();}
  else if(a==="svg-file"){markImagePosition();svgFile.click();}
  else if(a==="svg-code"){markImagePosition();svgSource.value="";svgMessage();svgDialog.showModal();svgSource.focus();}
  else if(a==="image-edit"||a==="image-del"){
    if(!selected||!inside(selected)){tell("Сначала щёлкните по фотографии.");return;}
    if(a==="image-del"){const g=selected.closest(".rich-gallery");selected.remove();pickFigure(null);if(g&&!g.querySelector("img"))g.remove();range=null;return;}
    if(selected.closest(".rich-gallery")){galleryOpen("",selected.closest(".rich-gallery"));return;}
    const opts=await photoOptions(selected);if(!opts)return;selected.className=opts.cls+" rich-selected";selected.querySelector("img").alt=opts.alt;let cap=selected.querySelector("figcaption");if(opts.caption){if(!cap){cap=document.createElement("figcaption");selected.append(cap);}cap.textContent=opts.caption;}else cap?.remove();
  }else if(a==="expand"){const on=box.classList.toggle("rich-expanded");b.setAttribute("aria-pressed",String(on));b.title=on?"Свернуть редактор":"Развернуть редактор";b.setAttribute("aria-label",b.title);b.querySelector("svg").innerHTML=on?'<path d="M3 9h6V3m6 0v6h6M9 21v-6H3m18 0h-6v6"/>':'<path d="M9 3H3v6m12-6h6v6M3 15v6h6m12-6v6h-6"/>';}
});
surface.addEventListener("keydown",e=>{if(e.key==="Escape"&&box.classList.contains("rich-expanded"))box.querySelector('[data-action="expand"]').click();});
form.addEventListener("submit",e=>{
  if(busy||importPosition||importDialog.open||box.querySelector("[data-rich-photo-dialog]").open||linkDialog.open||svgDialog.open||galleryDialog.open||remoteDialog.open||noteDialog.open){e.preventDefault();tell("Сначала завершите текущую операцию редактора.");return;}
  if(sourceActive()){
    if(sourceApproved===null||sourceApproved.source!==sourceText.value){
      e.preventDefault();void prepareSourceSubmit(e.submitter);return;
    }
    html.value=sourceApproved.html;plain.value=sourceApproved.text;mode.value="1";return;
  }
  pickFigure(null);refreshNotes();const content=surface.innerHTML;
  if(new Blob([content]).size>4*1024*1024){e.preventDefault();tell("Текст с изображениями превышает 4 МБ.");return;}
  html.value=content;plain.value=surface.innerText;mode.value="1";
});
plain.hidden=true;box.hidden=false;mode.value="1";refreshNotes();
})();
