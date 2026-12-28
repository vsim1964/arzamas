"use strict";
(() => {
  const editor=document.querySelector("[data-longread-editor]");
  if(!editor)return;
  const source=editor.querySelector("[name=longread_source]"),
        mode=editor.querySelector("[name=longread_mode]"),
        file=editor.querySelector("[data-longread-file]"),
        status=editor.querySelector("[data-longread-status]"),
        dialog=editor.querySelector("[data-longread-dialog]"),
        remove=editor.querySelector("[name=longread_remove]"),
        limit=4*1024*1024;
  const tell=(s)=>{status.textContent=s;};
  function valid(){
    if(!source.value.trim()){tell("Выберите HTML-файл или вставьте исходный код.");return false;}
    if(new Blob([source.value]).size>limit){tell("Размер HTML-кода превышает 4 МиБ.");return false;}
    if(source.value.includes("\0")){tell("HTML-код содержит недопустимый нулевой символ.");return false;}
    return true;
  }
  file.addEventListener("change",async()=>{
    const chosen=file.files?.[0];file.value="";
    if(!chosen)return;
    if(chosen.size>limit){tell("Размер HTML-файла превышает 4 МиБ.");return;}
    if(!/\.html?$/i.test(chosen.name)){tell("Выберите файл .html или .htm.");return;}
    if(source.value.trim()&&!confirm("Заменить текущий исходный код лонгрида?"))return;
    try{
      const html=new TextDecoder("utf-8",{fatal:true}).decode(await chosen.arrayBuffer());
      if(!html.trim()||html.includes("\0"))throw Error("Файл пуст или содержит недопустимый нулевой символ.");
      source.value=html;remove.checked=false;editor.open=true;
      tell("Файл загружен в редактор. Проверьте предпросмотр и сохраните материал.");
    }catch(error){tell(error instanceof TypeError?"Не удалось прочитать HTML в кодировке UTF-8.":error.message);}
  });
  source.addEventListener("input",()=>{if(source.value.trim())remove.checked=false;tell("Изменения ещё не сохранены.");});
  editor.querySelector("[data-longread-preview]").addEventListener("click",()=>{
    if(!valid())return;
    const csrf=editor.closest("form")?.querySelector("[name=csrf]")?.value;
    if(!csrf){tell("Сеанс недоступен. Обновите страницу.");return;}
    // The source is transferred as form data, never parsed in the CMS DOM.
    const preview=document.createElement("form");
    preview.method="POST";preview.enctype="multipart/form-data";
    preview.action=editor.dataset.previewUrl;preview.target="arzamas_longread_preview";preview.hidden=true;
    for(const [name,value] of Object.entries({csrf,mode:mode.value,source:source.value})){
      const field=document.createElement("textarea");field.name=name;field.value=value;preview.append(field);
    }
    document.body.append(preview);dialog.showModal();preview.submit();preview.remove();
  });
  editor.querySelector("[data-longread-close]").addEventListener("click",()=>dialog.close());
  dialog.addEventListener("close",()=>{
    // Replacing the browsing context stops animation and scripts.
    const frame=dialog.querySelector("[data-longread-preview-frame]");
    const replacement=frame.cloneNode(false);replacement.removeAttribute("src");frame.replaceWith(replacement);
  });
  editor.querySelector("[data-longread-export]").addEventListener("click",()=>{
    if(!valid())return;
    const objectUrl=URL.createObjectURL(new Blob([source.value],{type:"text/html;charset=utf-8"}));
    const link=document.createElement("a");link.href=objectUrl;link.download="longread.html";document.body.append(link);link.click();link.remove();
    setTimeout(()=>URL.revokeObjectURL(objectUrl),1000);
  });
})();
