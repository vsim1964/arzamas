'use strict';
document.querySelectorAll('[data-material-export]').forEach(form=>{
    const scope=form.elements.scope, materialRows=Array.from(form.querySelectorAll('[data-export-material]')),
        termRows=Array.from(form.querySelectorAll('[data-export-term]')),
        materialCount=form.querySelector('[data-material-count]'),termCount=form.querySelector('[data-term-count]'),
        termSearch=form.querySelector('[data-export-term-search]'),vocab=form.querySelector('[data-export-vocab]'),
        preview=form.querySelector('[data-export-preview]');
    const list=rows=>rows.filter(r=>r.checked).map(r=>r.value);
    const counts=()=>{
        materialCount.textContent='Выбрано материалов: '+list(materialRows).length;
        termCount.textContent='Выбрано терминов: '+list(termRows).length;
    };
    const filterTerms=()=>{
        const q=termSearch.value.trim().toLocaleLowerCase('ru');
        form.querySelectorAll('[data-export-term-group]').forEach(group=>{
            let visible=false;
            group.querySelectorAll('[data-export-term-row]').forEach(row=>{
                const show=row.querySelector('input').checked||((!vocab.value||vocab.value===group.dataset.exportTermGroup)&&row.textContent.toLocaleLowerCase('ru').includes(q));
                row.hidden=!show;if(show)visible=true;
            });
            group.hidden=!visible;
        });
    };
    const hidePreview=()=>{if(preview)preview.hidden=true;};
    const switchScope=()=>{
        form.querySelectorAll('[data-export-scope]').forEach(section=>section.hidden=!section.dataset.exportScope.split(' ').includes(scope.value));
        counts();
    };
    scope.addEventListener('change',()=>{switchScope();hidePreview();});
    materialRows.forEach(row=>row.addEventListener('change',()=>{
        if(scope.value==='one'&&row.checked){materialRows.forEach(other=>{if(other!==row)other.checked=false;});}
        counts();hidePreview();
    }));
    termRows.forEach(row=>row.addEventListener('change',()=>{counts();filterTerms();hidePreview();}));
    termSearch.addEventListener('input',filterTerms);vocab.addEventListener('change',filterTerms);
    form.elements.type.addEventListener('change',hidePreview);form.elements.children.addEventListener('change',hidePreview);
    // Encode selections as two compact values, bypassing PHP max_input_vars for large groups.
    // Without JS, normal checkbox arrays and the trailing integrity marker still work.
    form.addEventListener('submit',()=>{
        form.elements.ids.value=JSON.stringify(list(materialRows));
        form.elements.term_ids.value=JSON.stringify(list(termRows));
        form.elements.selection_ui.value='json';
        [...materialRows,...termRows].forEach(r=>r.removeAttribute('name'));
    });
    switchScope();filterTerms();
});
