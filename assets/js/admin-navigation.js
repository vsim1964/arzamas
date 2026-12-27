'use strict';
document.querySelectorAll('[data-admin-nav]').forEach(nav => {
    const groups = [...nav.querySelectorAll('details')];
    groups.forEach(group => {
        group.addEventListener('toggle', () => {
            if (group.open) groups.forEach(other => {
                if (other !== group) other.open = false;
            });
        });
    });
    document.addEventListener('click', event => {
        if (!nav.contains(event.target)) groups.forEach(group => { group.open = false; });
    });
    nav.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        const open = groups.find(group => group.open);
        if (open) {
            event.preventDefault();
            open.open = false;
            open.querySelector('summary').focus();
        }
    });
});
