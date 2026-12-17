(() => {
 "use strict";
 for (const form of document.querySelectorAll("[data-target-form]")) {
   const kind = form.querySelector("[data-target-kind]");
   const target = form.querySelector("[data-target-select]");
   const options = JSON.parse(target.dataset.options);
   function update(initial) {
     const previous = initial ? target.value : "";
     target.replaceChildren(new Option("— Выберите —","0"));
     for (const item of options[kind.value] || []) target.add(new Option(item.label + " (№" + item.id + ")",item.id));
     target.value = previous;
     if (!target.value) target.value="0";
     target.closest("label").hidden = !Object.hasOwn(options,kind.value);
     const ext=form.querySelector("[data-external]");
     if(ext) ext.hidden=kind.value!=="external";
   }
   kind.addEventListener("change",()=>update(false));
   update(true);
 }
})();
