'use strict';
document.querySelectorAll('[data-bulk-form]').forEach(form=>{
    const rows=Array.from(document.querySelectorAll('[data-bulk-row]')).filter(x=>x.dataset.bulkRow===form.id&&!x.disabled);
    const all=Array.from(document.querySelectorAll('[data-bulk-all]')).find(x=>x.dataset.bulkAll===form.id);
    const button=form.querySelector('button[type=submit]'), select=form.querySelector('select'), count=form.querySelector('[data-bulk-count]');
    function refresh(){
        const ids=rows.filter(x=>x.checked).map(x=>x.value);
        form.elements.ids.value=JSON.stringify(ids);
        count.textContent='Выбрано: '+ids.length;
        const limited=['field_edit','field_required','field_optional','field_position'].includes(select.value);
        const limit=limited?250:5000;
        button.disabled=!ids.length||ids.length>limit||!select.value;
        count.textContent='Выбрано: '+ids.length+(limited?' (до 250)':'');
        if(all){all.checked=rows.length>0&&ids.length===rows.length;all.indeterminate=ids.length>0&&ids.length<rows.length;all.disabled=!rows.length;}
    }
    rows.forEach(x=>x.addEventListener('change',refresh));
    if(all)all.addEventListener('change',()=>{rows.forEach(x=>{x.checked=all.checked;});refresh();});
    select.addEventListener('change',refresh);
    form.addEventListener('submit',refresh);
    refresh();
});
document.querySelectorAll('[data-check-table]').forEach(all=>{
    const table=all.closest('table');
    if(!table)return;
    const rows=Array.from(table.querySelectorAll('tbody input[type=checkbox]')).filter(x=>!x.disabled);
    function refresh(){const n=rows.filter(x=>x.checked).length;all.checked=rows.length>0&&n===rows.length;all.indeterminate=n>0&&n<rows.length;all.disabled=!rows.length;}
    all.addEventListener('change',()=>{rows.forEach(x=>{x.checked=all.checked;x.dispatchEvent(new Event('change',{bubbles:true}));});refresh();});
    rows.forEach(x=>x.addEventListener('change',refresh));refresh();
});
