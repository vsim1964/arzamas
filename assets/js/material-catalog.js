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
