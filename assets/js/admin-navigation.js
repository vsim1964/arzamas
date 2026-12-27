'use strict';
document.querySelectorAll('[data-admin-nav]').forEach(nav => {
    const groups = [...nav.querySelectorAll('details')];
    const closeTimers = new Map();
    const cancelClose = group => {
        clearTimeout(closeTimers.get(group));
        closeTimers.delete(group);
    };
    const close = group => {
        cancelClose(group);
        group.open = false;
    };
    const align = group => {
        group.classList.remove('nav-align-start');
        const menu = group.querySelector('.admin-nav-items');
        if (menu.getBoundingClientRect().left < 8) {
            group.classList.add('nav-align-start');
        }
    };
    const openOnly = group => {
        groups.forEach(other => {
            if (other !== group) close(other);
        });
        group.open = true;
        align(group);
    };
    groups.forEach(group => {
        group.addEventListener('toggle', () => {
            if (group.open) openOnly(group);
        });
        group.addEventListener('pointerenter', event => {
            if (event.pointerType !== 'mouse') return;
            cancelClose(group);
            openOnly(group);
        });
        group.addEventListener('pointerleave', event => {
            if (event.pointerType !== 'mouse') return;
            cancelClose(group);
            // Allow a short transit between the heading and its links.
            closeTimers.set(group, setTimeout(() => {
                closeTimers.delete(group);
                const focused = document.activeElement;
                if (!group.contains(focused) || !focused.matches(':focus-visible')) {
                    group.open = false;
                }
            }, 180));
        });
    });
    document.addEventListener('click', event => {
        if (!nav.contains(event.target)) groups.forEach(close);
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || event.defaultPrevented) return;
        const open = groups.find(group => group.open);
        if (open) {
            event.preventDefault();
            close(open);
            if (open.contains(document.activeElement)) open.querySelector('summary').focus();
        }
    });
    window.addEventListener('resize', () => {
        groups.filter(group => group.open).forEach(align);
    });
});
