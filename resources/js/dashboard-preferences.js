export function normalizeDashboardState(raw, sections, widgets = [], fallback = {}) {
    const allowed = [...new Set(sections)];
    const order = Array.isArray(raw?.order) ? raw.order : (fallback.order ?? allowed);
    const hidden = Array.isArray(raw?.hidden) ? raw.hidden : (fallback.hidden ?? []);
    const hiddenWidgets = Array.isArray(raw?.hiddenWidgets) ? raw.hiddenWidgets : [];
    return {
        order: [...new Set([...order.filter(key => allowed.includes(key)), ...allowed])],
        hidden: [...new Set(hidden.filter(key => allowed.includes(key)))],
        hiddenWidgets: [...new Set(hiddenWidgets.filter(key => widgets.includes(key)))],
    };
}

export function dashboardStorageKey(surface, user, scope) {
    if (!/^[1-9]\d*$/.test(String(user)) || !/^(?:demo|[1-9]\d*)$/.test(String(scope))) return null;
    return `pitmetric.${surface}-dashboard.${user}.${scope}`;
}

export function moveDashboardSection(order, key, direction) {
    const index = order.indexOf(key);
    if (!['up', 'down'].includes(direction) || index === -1) return order;
    const target = index + (direction === 'up' ? -1 : 1);
    if (target < 0 || target >= order.length) return order;
    const result = [...order];
    [result[index], result[target]] = [result[target], result[index]];
    return result;
}

function bindDesktopDashboard() {
    const root = document.querySelector('[data-pm-mobile-dashboard]');
    const dialog = document.querySelector('[data-pm-desktop-dashboard-settings]');
    const trigger = root?.querySelector('[data-pm-desktop-customize]');
    if (!root || !trigger || !(dialog instanceof HTMLDialogElement) || root.dataset.pmPreferencesBound === '1') return;
    root.dataset.pmPreferencesBound = '1';
    const sections = [...root.querySelectorAll('[data-pm-customizable-section]')];
    const byKey = new Map(sections.map(section => [section.dataset.pmCustomizableSection, section]));
    const sectionKeys = [...byKey.keys()];
    const widgetKeys = [...dialog.querySelectorAll('[data-pm-desktop-widget-toggle]')].map(toggle => toggle.dataset.pmDesktopWidgetToggle);
    const rows = new Map([...dialog.querySelectorAll('[data-pm-desktop-section-row]')].map(row => [row.dataset.pmDesktopSectionRow, row]));
    const list = dialog.querySelector('[data-pm-desktop-section-list]');
    const key = dashboardStorageKey('desktop', root.dataset.user, root.dataset.pmDashboardScope);
    const slots = sections.map(section => {
        const marker = document.createComment('dashboard section');
        section.before(marker);
        return marker;
    });
    let state;
    try {
        state = normalizeDashboardState(key ? JSON.parse(localStorage.getItem(key) || 'null') : null, sectionKeys, widgetKeys);
    } catch {
        state = normalizeDashboardState(null, sectionKeys, widgetKeys);
    }

    const apply = () => {
        state.order.forEach((id, index) => {
            const section = byKey.get(id);
            if (slots[index].nextSibling !== section) slots[index].after(section);
            section.hidden = state.hidden.includes(id);
            const row = rows.get(id);
            if (row && list) {
                if (list.children[index] !== row) list.insertBefore(row, list.children[index] ?? null);
                row.querySelector('[data-pm-desktop-section-toggle]').checked = !section.hidden;
                row.querySelector('[data-pm-desktop-move="up"]').disabled = index === 0;
                row.querySelector('[data-pm-desktop-move="down"]').disabled = index === state.order.length - 1;
            }
        });
        root.dataset.pmDesktopHiddenWidgets = state.hiddenWidgets.join(' ');
        dialog.querySelectorAll('[data-pm-desktop-widget-toggle]').forEach(toggle => {
            toggle.checked = !state.hiddenWidgets.includes(toggle.dataset.pmDesktopWidgetToggle);
        });
    };
    const persist = () => {
        try {
            if (key) localStorage.setItem(key, JSON.stringify(state));
        } catch {
            // The chosen layout still works on this page with storage disabled.
        }
        apply();
    };
    const updateHidden = (hidden, id, checked) => checked ? hidden.filter(item => item !== id) : [...new Set([...hidden, id])];

    dialog.addEventListener('change', event => {
        const toggle = event.target;
        if (!(toggle instanceof HTMLInputElement)) return;
        if (sectionKeys.includes(toggle.dataset.pmDesktopSectionToggle)) {
            state.hidden = updateHidden(state.hidden, toggle.dataset.pmDesktopSectionToggle, toggle.checked);
        } else if (widgetKeys.includes(toggle.dataset.pmDesktopWidgetToggle)) {
            state.hiddenWidgets = updateHidden(state.hiddenWidgets, toggle.dataset.pmDesktopWidgetToggle, toggle.checked);
        } else return;
        persist();
    });
    dialog.addEventListener('click', event => {
        if (!(event.target instanceof Element)) return;
        const move = event.target.closest('[data-pm-desktop-move]');
        if (move) {
            const id = move.closest('[data-pm-desktop-section-row]')?.dataset.pmDesktopSectionRow;
            state.order = moveDashboardSection(state.order, id, move.dataset.pmDesktopMove);
            persist();
            if (!move.disabled) move.focus();
            else rows.get(id)?.querySelector('[data-pm-desktop-section-toggle]')?.focus();
        } else if (event.target.closest('[data-pm-desktop-preferences-reset]')) {
            state = normalizeDashboardState(null, sectionKeys, widgetKeys);
            persist();
        } else if (event.target === dialog || event.target.closest('[data-pm-desktop-preferences-close]')) dialog.close();
    });
    trigger.addEventListener('click', () => {
        if (!dialog.open && !document.querySelector('dialog[open]')) dialog.showModal();
    });
    dialog.addEventListener('close', () => {
        if (trigger.isConnected && trigger.getClientRects().length) trigger.focus();
    });
    trigger.hidden = false;
    apply();
}

if (typeof document !== 'undefined') {
    document.addEventListener('livewire:navigated', bindDesktopDashboard);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bindDesktopDashboard, { once: true });
    else bindDesktopDashboard();
}
