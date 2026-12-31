"use strict";
document.querySelectorAll("[data-field-image]").forEach(editor => {
    const form = editor.closest("form"), value = editor.querySelector("[data-image-value]"),
        preview = editor.querySelector("[data-image-preview]"), alt = editor.querySelector("[data-image-alt]"),
        file = editor.querySelector("[data-image-file]"), address = editor.querySelector("[data-image-url]"),
        message = editor.querySelector("[data-image-message]");
    let pending = false;
    function current() { try { return JSON.parse(value.value); } catch (_) { return null; } }
    function set(src) {
        if (!/^data:image\/(jpeg|png|webp|gif);base64,/.test(src) || src.length > 1500000) throw new Error("Допустимы только растровые изображения до 1 МБ.");
        value.value = JSON.stringify({src,alt:alt.value});
        preview.src = src; preview.alt = alt.value; preview.hidden = false;
    }
    async function upload(payload, forceOptimize = false) {
        if (pending) return;
        pending = true;
        message.textContent = "Обработка изображения…";
        payload.append("original", !forceOptimize && editor.querySelector("[data-image-original]").checked ? "1" : "0");
        if (forceOptimize) payload.append("optimize", "1");
        payload.append("csrf", form.querySelector('input[name="csrf"]').value);
        try {
            const response = await fetch(editor.dataset.upload,{method:"POST",body:payload,credentials:"same-origin"});
            const data = await response.json();
            if (!response.ok || !data.src) throw new Error(data.error || "Не удалось загрузить изображение.");
            set(data.src); address.value = ""; message.textContent = data.src.split(";")[0].split("/")[1].toUpperCase() + ": " + Math.ceil(data.originalBytes/1024) + " КБ → " + Math.ceil(data.bytes/1024) + " КБ. " + (data.notice || "Изображение готово.") + " Сохраните материал.";
        } catch (err) { message.textContent = err.message || "Ошибка загрузки."; }
        finally { pending = false; file.value = ""; }
    }
    file.addEventListener("change", () => { if(file.files.length) {const p = new FormData(); p.append("image",file.files[0]); void upload(p);} });
    editor.querySelector("[data-image-download]").addEventListener("click", () => {
        if (!address.value || !address.checkValidity()) { message.textContent = "Укажите корректный адрес изображения."; return; }
        const p = new FormData(); p.append("url",address.value); void upload(p);
    });
    editor.querySelector("[data-image-optimize]").addEventListener("click", async () => {
        if (pending) return;
        const v = current();
        if (!v) { message.textContent = "Сначала загрузите изображение."; return; }
        // Convert the validated, local data URI to an upload without network access.
        const [header, encoded] = v.src.split(",", 2);
        try {
            const blob = new Blob([Uint8Array.from(atob(encoded), c => c.charCodeAt(0))], {type: header.slice(5, -7)});
            const p = new FormData(); p.append("image", blob, "image"); await upload(p, true);
        } catch (err) { message.textContent = err.message || "Ошибка обработки изображения."; }
    });
    editor.querySelector("[data-image-copy]").addEventListener("click", () => {
        if(pending)return;
        const others = [...form.querySelectorAll("[data-field-image]")].filter(x=>x!==editor).map(x=>{
            try { const v = JSON.parse(x.querySelector("[data-image-value]").value); return {src:v.src,alt:v.alt,label:form.querySelector('label[for="'+x.querySelector("[data-image-file]").id+'"]')?.textContent || "Изображение"}; } catch (_) { return null; }
        }).filter(Boolean);
        // Also offer saved main/sidebar images already displayed in this authorized editor.
        const saved = [...form.querySelectorAll("img.image-preview")].filter(x=>!x.closest("[data-field-image]")&&x.src&&new URL(x.src).origin===location.origin);
        const dialog = document.createElement("dialog"), heading = document.createElement("h3");
        heading.textContent = "Выберите сохранённое изображение"; dialog.append(heading);
        const choose = (label,src,fn) => {
            const b = document.createElement("button");b.type="button";b.className="secondary";
            const img = document.createElement("img");img.src=src;img.alt=label;img.className="image-preview";
            b.append(img,document.createTextNode(label));b.addEventListener("click",()=>{dialog.close();fn();});dialog.append(b);
        };
        others.forEach(v=>choose(v.label,v.src,()=>{alt.value=v.alt||"";set(v.src);message.textContent="Изображение скопировано. Сохраните материал.";}));
        saved.forEach((img,i)=>choose(i===0?"Основное или дополнительное изображение":"Дополнительное изображение",img.src,async()=>{
            if(pending)return;pending=true;
            try{const res=await fetch(img.src,{credentials:"same-origin"});if(!res.ok)throw new Error("Изображение недоступно.");const blob=await res.blob();pending=false;const p=new FormData();p.append("image",blob,"image");await upload(p);}
            catch(err){message.textContent=err.message;pending=false;}
        }));
        if(!others.length&&!saved.length){message.textContent="В этом материале нет других сохранённых изображений.";return;}
        const close=document.createElement("button");close.type="button";close.textContent="Отмена";close.addEventListener("click",()=>dialog.close());dialog.append(close);
        dialog.addEventListener("close",()=>dialog.remove());document.body.append(dialog);dialog.showModal();
    });
    editor.querySelector("[data-image-remove]").addEventListener("click", ()=>{if(pending)return;value.value="";preview.removeAttribute("src");preview.hidden=true;alt.value="";message.textContent="Поле очищено. Сохраните материал.";});
    alt.addEventListener("input",()=>{const v=current();if(v)set(v.src);});
    form.addEventListener("submit",e=>{
        if(pending){e.preventDefault();message.textContent="Дождитесь окончания загрузки.";return;}
        if(address.value && !value.value){e.preventDefault();message.textContent="Сначала загрузите изображение по ссылке или очистите адрес.";}
    });
});
