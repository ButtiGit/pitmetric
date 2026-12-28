export const sunlightStorageKey = 'pitmetric.sunlight-contrast';

export function createSunlightPreference(getStorage) {
    let enabled = false;

    const refresh = () => {
        try {
            enabled = getStorage().getItem(sunlightStorageKey) === '1';
        } catch {
            // Keep the current preference when storage is unavailable.
        }
        return enabled;
    };

    refresh();

    return {
        get enabled() { return enabled; },
        refresh,
        toggle() {
            enabled = !enabled;
            try {
                getStorage().setItem(sunlightStorageKey, enabled ? '1' : '0');
            } catch {
                // The toggle still works for the duration of this page.
            }
            return enabled;
        },
    };
}

if (typeof document !== 'undefined') {
    const preference = createSunlightPreference(() => window.localStorage);
    const selector = '[data-pm-sunlight-toggle]';

    const render = () => {
        document.documentElement.toggleAttribute('data-pm-sunlight', preference.enabled);
        document.querySelectorAll(selector).forEach(button => {
            button.setAttribute('aria-pressed', String(preference.enabled));
        });
    };

    document.addEventListener('click', event => {
        const button = event.target instanceof Element && event.target.closest(selector);
        if (!button || button.disabled) return;
        preference.toggle();
        render();
    });

    document.addEventListener('livewire:navigated', render);
    window.addEventListener('storage', event => {
        if (event.key === sunlightStorageKey || event.key === null) {
            preference.refresh();
            render();
        }
    });
    render();
}
