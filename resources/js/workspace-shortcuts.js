import { sameOriginPath } from './command-palette.js';

export const shortcutRoutes = {
    KeyD: 'dashboard',
    KeyG: 'garage.index',
    KeyE: 'events.index',
    KeyS: 'sessions.index',
    KeyM: 'maintenance.index',
};

export function shortcutRoute(event, blocked = false) {
    if (blocked || event.defaultPrevented || event.repeat || event.isComposing
        || !event.altKey || !event.shiftKey || event.ctrlKey || event.metaKey) return null;
    return Object.hasOwn(shortcutRoutes, event.code) ? shortcutRoutes[event.code] : null;
}

function handleShortcut(event) {
    const target = event.target;
    const editing = target instanceof Element && (target.closest('input, textarea, select, [role="textbox"], [contenteditable]:not([contenteditable="false"])') !== null);
    const modal = document.querySelector('dialog[open], [role="dialog"][aria-modal="true"], .pm-tour-card');
    const route = shortcutRoute(event, editing || Boolean(modal?.getClientRects().length));
    if (!route) return;
    const link = [...document.querySelectorAll('.pm-mobile-sidebar [data-pm-nav-route]')].find(item => item.dataset.pmNavRoute === route);
    if (!link || !sameOriginPath(link.getAttribute('href'), window.location.origin)) return;
    event.preventDefault();
    // Use the ordinary authorized navigation link, including unsaved-draft guards.
    link.click();
}

if (typeof document !== 'undefined') document.addEventListener('keydown', handleShortcut);
