'use strict';
document.querySelectorAll('[data-term-filter]').forEach(input=>{
    const container=input.closest('.catalog-filter-options');
    if(!container)return;
    const groups=Array.from(container.querySelectorAll('.catalog-term-group'));
    function refresh(){
        const q=input.value.trim().toLocaleLowerCase('ru');
        groups.forEach(group=>{
            let visible=false;
            group.querySelectorAll('.catalog-term-option').forEach(row=>{
                const shown=row.textContent.toLocaleLowerCase('ru').includes(q)||row.querySelector('input').checked;
                row.hidden=!shown;if(shown)visible=true;
            });
            group.hidden=!visible;
        });
    }
    input.addEventListener('input',refresh);
    container.addEventListener('change',refresh);
    refresh();
});

document.querySelectorAll('[data-selected-export]').forEach(form=>{
    const rows=Array.from(document.querySelectorAll('[data-bulk-row]')).filter(row=>row.dataset.bulkRow===form.dataset.selectedExport&&!row.disabled);
    function refresh(){
        const ids=rows.filter(row=>row.checked).map(row=>row.value);
        form.elements.ids.value=JSON.stringify(ids);
        form.querySelector('[data-export-count]').textContent='Выбрано: '+ids.length;
        form.querySelector('button[type=submit]').disabled=!ids.length||ids.length>Number(form.dataset.selectionLimit||5000);
    }
    rows.forEach(row=>row.addEventListener('change',refresh));
    document.querySelectorAll('[data-bulk-all]').forEach(row=>row.addEventListener('change',refresh));
    form.addEventListener('submit',refresh);
    refresh();
});
