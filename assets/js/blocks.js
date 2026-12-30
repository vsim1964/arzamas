(() => {
 "use strict";
 const form = document.getElementById("block-editor");
 const placement = document.querySelector("[data-library-placement]");
 if (placement && !placement.disabled) {
   const title = document.getElementById("placement-show-title");
   placement.addEventListener("change", () => {
     if (title && placement.value) title.checked = placement.selectedOptions[0]?.dataset.showTitle === "1";
   });
 }
 if (!form) return;
 const kind = form.querySelector("#kind");
 function update() {
   for (const group of form.querySelectorAll("[data-block-kind]")) {
     group.hidden = !group.dataset.blockKind.split(" ").includes(kind.value);
   }
 }
 kind.addEventListener("change", update);
 update();
})();
