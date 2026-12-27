(() => {
  "use strict";
  for (const picker of document.querySelectorAll("[data-reference-picker]")) {
    const search = picker.querySelector("[data-reference-search]");
    const options = [...picker.querySelectorAll("[data-reference-option]")];
    const count = picker.querySelector("[data-reference-count]");
    function update() {
      const query = search.value.trim().toLocaleLowerCase();
      let selected = 0;
      for (const option of options) {
        const checked = option.querySelector("input").checked;
        if (checked) selected++;
        option.hidden = !checked && !option.textContent.toLocaleLowerCase().includes(query);
      }
      count.textContent = "Выбрано: " + selected;
    }
    search.addEventListener("input", update);
    picker.addEventListener("change", update);
    update();
  }
  const kind = document.querySelector("#field_type");
  const settings = document.querySelector("[data-reference-settings]");
  const terms = document.querySelector("[data-term-reference-settings]");
  const options = document.querySelector("#options");
  if (kind && terms) { const update = () => { terms.hidden = kind.value !== "term_reference"; }; kind.addEventListener("change", update); update(); }
  if (kind && options) { const update = () => { const hide = kind.value !== "select"; options.hidden = hide; if(options.previousElementSibling) options.previousElementSibling.hidden = hide; if(options.nextElementSibling) options.nextElementSibling.hidden = hide; }; kind.addEventListener("change", update); update(); }
  if (kind && settings) {
    const update = () => { settings.hidden = kind.value !== "entity_reference"; };
    kind.addEventListener("change", update);
    update();
  }
})();
