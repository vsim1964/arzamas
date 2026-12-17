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
  if (kind && settings) {
    const update = () => { settings.hidden = kind.value !== "entity_reference"; };
    kind.addEventListener("change", update);
    update();
  }
})();
