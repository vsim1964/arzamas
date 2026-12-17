'use strict';
(() => {
    for (const map of document.querySelectorAll('[data-taxonomy-map]')) {
        const trigger = map.querySelector('[data-taxonomy-map-open]');
        const dialog = map.querySelector('dialog');
        if (!dialog || !trigger || typeof dialog.showModal !== 'function') continue;
        const close = dialog.querySelector('[data-map-close]');
        const scroll = dialog.querySelector('[data-map-scroll]');
        const buttons = Array.from(dialog.querySelectorAll('[data-map-select]'));
        const panels = Array.from(dialog.querySelectorAll('[data-map-panel]'));
        let outsideDown = false;
        trigger.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
            event.preventDefault();
            if (dialog.open) return;
            dialog.showModal();
            document.documentElement.classList.add('taxonomy-modal-open');
            if (close) close.focus();
        });
        if (close) close.addEventListener('click', () => dialog.close());
        const outside = event => {
            const rect = dialog.getBoundingClientRect();
            return event.clientX < rect.left || event.clientX > rect.right ||
                event.clientY < rect.top || event.clientY > rect.bottom;
        };
        dialog.addEventListener('pointerdown', event => { outsideDown = event.target === dialog && outside(event); });
        dialog.addEventListener('click', event => {
            if (outsideDown && event.target === dialog && outside(event)) dialog.close();
            outsideDown = false;
        });
        dialog.addEventListener('close', () => {
            outsideDown = false;
            if (!document.querySelector('[data-taxonomy-map] dialog[open]')) document.documentElement.classList.remove('taxonomy-modal-open');
            trigger.focus({preventScroll:true});
        });
        buttons.forEach(button => button.addEventListener('click', () => {
            const id = button.dataset.mapSelect;
            buttons.forEach(item => item.setAttribute('aria-pressed', String(item === button)));
            panels.forEach(panel => { panel.hidden = panel.dataset.mapPanel !== id; });
            if (scroll) scroll.scrollTop = 0;
        }));
    }
})();
