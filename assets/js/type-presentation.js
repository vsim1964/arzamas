'use strict';
document.querySelectorAll('[data-field-group]').forEach(section=>{
    section.querySelectorAll('[data-group-choice]').forEach(button=>{
        button.addEventListener('click',()=>{
            section.querySelectorAll('input[form="type-group-form"][type="checkbox"]:not(:disabled)').forEach(input=>{
                input.checked=button.dataset.groupChoice==='all';
            });
        });
    });
});
