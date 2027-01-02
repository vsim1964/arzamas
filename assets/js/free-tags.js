(() => {
    'use strict';
    document.querySelectorAll('[data-free-tags]').forEach(root => {
        const group = root.closest('[data-taxonomy-vocab]');
        const original = root.querySelector('[data-free-input]');
        const enhanced = root.querySelector('[data-free-enhanced]');
        const entry = root.querySelector('[data-free-entry]');
        const chips = root.querySelector('[data-free-chips]');
        const existing = group.querySelector('[data-free-existing]');
        const controls = Array.from(existing.querySelectorAll('input[name="terms[]"]'));
        const multiple = root.dataset.freeMultiple === '1';
        const norm = label => label.trim().replace(/\s+/gu, ' ');
        const key = label => norm(label).toLowerCase();
        const labelFor = input => input.closest('label').querySelector('span').textContent;
        let names = original.value.split(multiple ? /[,\r\n]+/u : /[\r\n]+/u).map(norm).filter(Boolean);
        function render() {
            original.value = names.join('\n');
            chips.replaceChildren();
            const chip = (label, remove, pending) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'free-tag-chip' + (pending ? ' free-tag-new' : '');
                button.textContent = label + (pending ? ' (новый/заявка)' : '') + ' ×';
                button.setAttribute('aria-label', 'Убрать тег «' + label + '»');
                button.addEventListener('click', () => { remove(); render(); });
                chips.append(button);
            };
            controls.filter(input => input.checked).forEach(input => {
                chip(labelFor(input), () => {
                    input.checked = false;
                    input.dispatchEvent(new Event('change', {bubbles:true}));
                }, false);
            });
            names.forEach((name, i) => chip(name, () => names.splice(i, 1), true));
        }
        function add() {
            const parts = entry.value.split(multiple ? /[,\r\n]+/u : /[\r\n]+/u).map(norm).filter(Boolean);
            if (parts.some(part => Array.from(part).length > 160 || /[,\p{C}]/u.test(part))) {
                entry.setCustomValidity('Проверьте название тега (до 160 символов, без запятых внутри).');
                entry.reportValidity();
                return false;
            }
            entry.setCustomValidity('');
            parts.forEach(part => {
                const match = controls.find(input => key(labelFor(input)) === key(part));
                if (match) {
                    match.checked = true;
                    match.dispatchEvent(new Event('change', {bubbles:true}));
                } else if (!names.some(name => key(name) === key(part))) {
                    names.push(part);
                }
            });
            entry.value = '';
            render();
            return true;
        }
        entry.addEventListener('input', () => entry.setCustomValidity(''));
        entry.addEventListener('keydown', event => {
            if (event.isComposing) return;
            if (event.key === 'Enter' || (event.key === ',' && multiple)) {
                event.preventDefault();
                add();
            }
        });
        root.querySelector('[data-free-add]').addEventListener('click', () => { add(); entry.focus(); });
        entry.form.addEventListener('submit', event => {
            if (!add()) event.preventDefault();
        });
        existing.addEventListener('change', render);
        original.hidden = true;
        original.previousElementSibling.hidden = true;
        enhanced.hidden = false;
        // Keep the traditional checklist accessible, including when autocomplete is off.
        const details = document.createElement('details');
        const summary = document.createElement('summary');
        summary.textContent = 'Выбрать из словаря';
        existing.before(details);
        details.append(summary, existing);
        render();
    });
})();
