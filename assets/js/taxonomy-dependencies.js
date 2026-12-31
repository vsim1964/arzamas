(() => {
    'use strict';
    document.querySelectorAll('[data-taxonomy-fields]').forEach(root => {
        const groups = Array.from(root.querySelectorAll('[data-taxonomy-vocab]'));
        const controls = group => Array.from(group.querySelectorAll('input[name="terms[]"]'));
        const update = () => {
            groups.forEach(group => {
                const inputs = controls(group);
                const count = group.querySelector('[data-taxonomy-count]');
                if (count) count.textContent = 'Выбрано: ' + inputs.filter(input => input.checked).length;
                if (!group.dataset.taxonomyController) return;
                const controller = groups.find(item => item.dataset.taxonomyVocab === group.dataset.taxonomyController);
                const required = new Set(group.dataset.taxonomyRequired.split(','));
                const active = !!controller && controls(controller).some(input => input.checked && required.has(input.value));
                // Never silently erase a previously selected term. Keep conflicts visible for correction.
                const conflict = !active && inputs.some(input => input.checked);
                group.hidden = !active && !conflict;
                const warning = group.querySelector('[data-taxonomy-conflict]');
                if (warning) warning.hidden = !conflict;
                inputs.forEach(input => { input.disabled = !active && !input.checked; });
            });
        };
        root.addEventListener('change', update);
        update();
    });
    document.querySelectorAll('[data-taxonomy-rule-form]').forEach(form => {
        const controller = form.querySelector('[name="controller"]');
        const groups = Array.from(form.querySelectorAll('[data-rule-controller]'));
        const update = () => groups.forEach(group => {
            group.hidden = group.dataset.ruleController !== controller.value;
            group.disabled = group.hidden;
        });
        controller.addEventListener('change', update);
        update();
    });
})();
