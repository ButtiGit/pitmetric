let cleanup = null;

export function initializeDesignSystem() {
    cleanup?.();
    const catalogue = document.querySelector('[data-pm-design-system]');
    if (!catalogue) return;

    const refresh = () => {
        for (const token of catalogue.querySelectorAll('[data-pm-ds-token]')) {
            const value = token.querySelector('[data-pm-ds-value]');
            if (!value) continue;
            const styles = getComputedStyle(token);
            value.textContent = styles.getPropertyValue(token.dataset.pmDsToken).trim() || '—';
        }
    };

    refresh();
    const observer = new MutationObserver(refresh);
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class', 'data-pm-sunlight'] });
    cleanup = () => {
        observer.disconnect();
        document.removeEventListener('livewire:navigating', cleanup);
        cleanup = null;
    };
    document.addEventListener('livewire:navigating', cleanup, { once: true });
}
