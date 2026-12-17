(() => {
  "use strict";
  const form = document.getElementById("view-builder");
  if (!form) return;
  const catalog = JSON.parse(form.dataset.catalog);
  for (const row of form.querySelectorAll("[data-condition]")) {
    const field = row.querySelector("[data-field]");
    const operator = row.querySelector("[data-operator]");
    const holder = row.querySelector("[data-value-holder]");
    const name = holder.querySelector("[data-value]").name;
    function update(reset) {
      const meta = catalog[field.value];
      const priorOp = reset ? "" : operator.value;
      const priorValue = reset ? "" : holder.firstElementChild.value;
      if (!meta) {
        // Preserve stale selections so server validation can explain them.
        operator.disabled = !field.value;
        holder.firstElementChild.disabled = !field.value;
        return;
      }
      operator.disabled = false;
      operator.replaceChildren();
      for (const [value,label] of Object.entries(meta.operators)) {
        operator.add(new Option(label,value,false,value===priorOp));
      }
      let input;
      if (["select","term","boolean","entity_reference"].includes(meta.kind)) {
        input = document.createElement("select");
        input.add(new Option("— Выберите —",""));
        for (const option of meta.options) input.add(new Option(option.label,option.value));
        if (priorValue && !meta.options.some(o => o.value===priorValue)) input.add(new Option("Недоступное значение",priorValue));
      } else {
        input = document.createElement("input");
        input.type = meta.kind==="date"?"date":["integer","decimal"].includes(meta.kind)?"number":"text";
        if(meta.kind==="integer") input.step="1";
        if(meta.kind==="decimal") input.step="any";
      }
      input.name = name;
      input.value = priorValue;
      holder.replaceChildren(input);
    }
    field.addEventListener("change",() => update(true));
    update(false);
  }
})();
