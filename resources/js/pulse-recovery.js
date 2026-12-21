export function installPulseRecovery(livewire, notice) {
    if (!notice || typeof livewire?.interceptRequest !== 'function') return false;

    livewire.interceptRequest(({ onError }) => {
        onError(({ response, preventDefault }) => {
            const status = response.status;
            if (status < 500 && status !== 423) return;

            // Keep the dashboard visible without mistaking stale data for a successful refresh.
            // Laravel still reports the failed request normally.
            preventDefault();
            notice.querySelector('[data-pulse-error-message]').textContent = status === 423
                ? notice.dataset.passwordMessage
                : notice.dataset.serverMessage;
            notice.hidden = false;
        });
    });

    return true;
}

if (typeof document !== 'undefined') {
    const install = () => installPulseRecovery(
        window.Livewire,
        document.querySelector('[data-pulse-error]'),
    );

    if (!install()) {
        document.addEventListener('livewire:init', install, { once: true });
    }
}
