'use strict';
(() => {
    const all = document.getElementById('binding-all');
    if (!all) return;
    const rows = [...document.querySelectorAll('[data-binding-row]')];
    const update = () => {
        const count = rows.filter(row => row.checked).length;
        all.checked = count > 0 && count === rows.length;
        all.indeterminate = count > 0 && count < rows.length;
    };
    all.addEventListener('change', () => { rows.forEach(row => {row.checked = all.checked;}); update(); });
    rows.forEach(row => row.addEventListener('change', update));
    update();
})();
