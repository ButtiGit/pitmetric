const formSelector = 'form[data-pm-contract-availability]';
const checks = new WeakMap();

function checkAvailability(form) {
    const status = form.querySelector('[data-pm-availability-status]');
    const vehicle = form.elements.namedItem('vehicle_id');
    const driver = form.elements.namedItem('driver_id');
    const start = form.elements.namedItem('starts_on');
    const end = form.elements.namedItem('ends_on');
    const previous = checks.get(form);
    if (previous) {
        clearTimeout(previous.timer);
        previous.controller.abort();
    }

    const setStatus = state => {
        status.dataset.state = state;
        status.textContent = form.dataset['pm' + state.charAt(0).toUpperCase() + state.slice(1)];
    };
    for (const option of vehicle.options) {
        if (!option.value) continue;
        option.dataset.pmBaseLabel ??= option.textContent;
        option.textContent = option.dataset.pmBaseLabel;
        option.disabled = false;
    }

    if (!driver.value || !start.value || !end.value || start.value > end.value) {
        setStatus('invalid');
        checks.delete(form);
        return;
    }

    setStatus('pending');
    const controller = new AbortController();
    const url = new URL(form.dataset.pmContractAvailability, location.href);
    if (url.origin !== location.origin) {
        setStatus('error');
        return;
    }
    url.search = new URLSearchParams({ driver_id: driver.value, starts_on: start.value, ends_on: end.value });
    const timer = setTimeout(async () => {
        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                signal: controller.signal,
            });
            if (!response.ok) throw new Error('Availability request failed');
            const data = await response.json();
            if (controller.signal.aborted || !form.isConnected) return;
            if (typeof data.driver_conflict !== 'boolean' || !Array.isArray(data.available_vehicle_ids)) {
                throw new Error('Invalid availability response');
            }
            const available = new Set(data.available_vehicle_ids.map(String));
            const selected = vehicle.value;
            let availableCount = 0;
            for (const option of vehicle.options) {
                if (!option.value) continue;
                option.disabled = !available.has(option.value);
                if (option.disabled) {
                    option.textContent = option.dataset.pmBaseLabel + ' · ' + form.dataset.pmUnavailable;
                } else {
                    availableCount++;
                }
            }
            const lostSelection = selected && !available.has(selected);
            if (lostSelection) vehicle.value = '';
            setStatus(data.driver_conflict ? 'conflict' : !availableCount ? 'none' : lostSelection ? 'selection' : 'ready');
        } catch {
            if (!controller.signal.aborted && form.isConnected) setStatus('error');
        }
    }, 250);
    checks.set(form, { controller, timer });
}

function updateOnInput(event) {
    if (!['starts_on', 'ends_on', 'driver_id'].includes(event.target.name)) return;
    const form = event.target.closest(formSelector);
    if (form) checkAvailability(form);
}

document.addEventListener('input', updateOnInput);
document.addEventListener('change', updateOnInput);
document.addEventListener('click', event => {
    const trigger = event.target.closest('[aria-controls][aria-haspopup="dialog"]');
    if (!trigger) return;
    const form = document.getElementById(trigger.getAttribute('aria-controls'))?.querySelector(formSelector);
    if (form) checkAvailability(form);
});
function checkRestoredDialogs() {
    for (const form of document.querySelectorAll('dialog[open] ' + formSelector)) checkAvailability(form);
}
document.addEventListener('DOMContentLoaded', checkRestoredDialogs);
document.addEventListener('livewire:navigated', checkRestoredDialogs);
