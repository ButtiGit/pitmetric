export function normalizeSearch(value) {
    return value.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase().trim();
}

export function sameOriginPath(value, origin) {
    if (typeof value !== 'string' || value.trim() === '') return null;
    try {
        const url = new URL(value, origin);
        return url.origin === origin && ['http:', 'https:'].includes(url.protocol)
            && !url.username && !url.password && !url.pathname.startsWith('//')
            ? url.pathname + url.search + url.hash
            : null;
    } catch {
        return null;
    }
}

export function navigationMatches(commands, term) {
    const normalized = normalizeSearch(term);
    return commands.filter(command => normalizeSearch(command.label).includes(normalized)).slice(0, 8);
}

function collectNavigation(group) {
    const commands = [];
    const seen = new Set();
    for (const link of document.querySelectorAll('.pm-mobile-sidebar [data-pm-nav-route], .pm-mobile-sidebar [data-pm-command-nav]')) {
        const url = sameOriginPath(link.getAttribute('href'), window.location.origin);
        const label = link.textContent.trim();
        if (!url || !label || seen.has(url)) continue;
        seen.add(url);
        commands.push({ group, label, detail: '', url });
    }
    return commands;
}

function bindPalette(dialog) {
    const input = dialog.querySelector('[data-pm-command-input]');
    const results = dialog.querySelector('[data-pm-command-results]');
    const status = dialog.querySelector('[data-pm-command-status]');
    const commands = collectNavigation(dialog.dataset.navigation);
    let options = [], selected = -1, timer, controller, revision = 0, returnFocus = null;

    const cancelSearch = () => {
        revision++;
        clearTimeout(timer);
        controller?.abort();
        controller = null;
    };

    const select = (index, scroll = false) => {
        selected = options.length ? (index + options.length) % options.length : -1;
        options.forEach((option, i) => option.setAttribute('aria-selected', String(i === selected)));
        if (selected === -1) input.removeAttribute('aria-activedescendant');
        else {
            input.setAttribute('aria-activedescendant', options[selected].id);
            if (scroll) options[selected].scrollIntoView({ block: 'nearest' });
        }
    };

    const render = items => {
        results.replaceChildren();
        options = [];
        const groups = new Map();
        for (const item of items) {
            if (typeof item?.label !== 'string' || typeof item.group !== 'string') continue;
            const url = sameOriginPath(item.url, window.location.origin);
            if (!url) continue;
            if (!groups.has(item.group)) {
                const group = document.createElement('div');
                group.className = 'pm-command-group';
                group.setAttribute('role', 'group');
                group.setAttribute('aria-label', item.group);
                const heading = document.createElement('div');
                heading.className = 'pm-command-group-heading';
                heading.setAttribute('aria-hidden', 'true');
                heading.textContent = item.group;
                group.append(heading);
                groups.set(item.group, group);
                results.append(group);
            }
            const option = document.createElement('a');
            option.id = `pm-command-option-${options.length}`;
            option.className = 'pm-command-option';
            option.href = url;
            option.tabIndex = -1;
            option.setAttribute('role', 'option');
            const title = document.createElement('span');
            title.textContent = item.label;
            option.append(title);
            if (typeof item.detail === 'string' && item.detail) {
                const detail = document.createElement('span');
                detail.className = 'pm-command-option-detail';
                detail.textContent = item.detail;
                option.append(detail);
            }
            groups.get(item.group).append(option);
            options.push(option);
        }
        input.setAttribute('aria-expanded', String(options.length > 0));
        select(0);
    };

    const update = () => {
        cancelSearch();
        const term = input.value.trim();
        const navigation = navigationMatches(commands, term);
        render(navigation);
        if (!dialog.dataset.searchUrl) {
            status.textContent = navigation.length ? dialog.dataset.pagesOnly : dialog.dataset.empty;
            return;
        }
        if (term.length < 2) {
            status.textContent = dialog.dataset.hint;
            return;
        }
        status.textContent = dialog.dataset.searching;
        const requestRevision = revision;
        timer = setTimeout(async () => {
            controller = new AbortController();
            try {
                const url = new URL(dialog.dataset.searchUrl, window.location.origin);
                url.searchParams.set('q', term);
                const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' }, signal: controller.signal });
                if (!response.ok) throw new Error('Search failed');
                const payload = await response.json();
                if (revision !== requestRevision || !dialog.open) return;
                if (!Array.isArray(payload.results)) throw new Error('Invalid search response');
                render([...navigation, ...payload.results]);
                status.textContent = options.length ? '' : dialog.dataset.empty;
            } catch (error) {
                if (revision === requestRevision && dialog.open && error.name !== 'AbortError') status.textContent = dialog.dataset.unavailable;
            }
        }, 300);
    };

    const close = () => { if (dialog.open) dialog.close(); };
    const open = trigger => {
        if (dialog.open) { input.focus(); return; }
        const other = document.querySelector('dialog[open]');
        if (other && !other.matches('[data-pm-mobile-more]')) return;
        returnFocus = other ? document.querySelector('[data-pm-mobile-more-trigger]') : trigger || document.activeElement;
        other?.close();
        input.value = '';
        dialog.showModal();
        update();
        input.focus();
    };
    const onClose = () => {
        cancelSearch();
        input.value = '';
        render([]);
        status.textContent = '';
        const target = returnFocus;
        returnFocus = null;
        if (target?.isConnected && target.getClientRects().length) target.focus();
    };
    const onClick = event => {
        if (!(event.target instanceof Element)) return;
        const trigger = event.target.closest('[data-pm-command-open]');
        if (trigger) open(trigger);
        else if (event.target.closest('[data-pm-command-close]') || event.target === dialog) close();
        else if (event.target.closest('.pm-command-option') && dialog.open) {
            // Fragment links to this same page must also dismiss the palette.
            close();
        }
    };
    const onKey = event => {
        if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            open(null);
            return;
        }
        if (!dialog.open || event.target !== input) return;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            select(selected + (event.key === 'ArrowDown' ? 1 : -1), true);
        } else if (event.key === 'Enter' && selected >= 0) {
            event.preventDefault();
            options[selected].click();
        }
    };
    input.addEventListener('input', update);
    dialog.addEventListener('close', onClose);
    document.addEventListener('click', onClick);
    document.addEventListener('keydown', onKey);
    return () => {
        cancelSearch();
        dialog.removeEventListener('close', onClose);
        input.removeEventListener('input', update);
        document.removeEventListener('click', onClick);
        document.removeEventListener('keydown', onKey);
        close();
    };
}

if (typeof document !== 'undefined') {
    let dispose;
    const init = () => {
        dispose?.();
        const dialog = document.querySelector('[data-pm-command-palette]');
        dispose = dialog ? bindPalette(dialog) : null;
    };
    document.addEventListener('livewire:navigating', () => { dispose?.(); dispose = null; });
    document.addEventListener('livewire:navigated', init);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
    else init();
}
