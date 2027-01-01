import { canRestoreField, restoreField } from './workspace-form-recovery.js';

export function previousSource(sources, context, contextKey = '') {
    const key = contextKey ? context.selectedOptions[0]?.dataset[contextKey] : context.value;
    return key && Object.hasOwn(sources, key) ? sources[key] : null;
}

export function applyPreviousValues(form, source, allowedFields) {
    let complete = true;
    for (const name of allowedFields) {
        if (!Object.hasOwn(source.values, name)) continue;
        const field = form.elements.namedItem(name);
        if (!field?.matches?.('select') || !canRestoreField(field) || !restoreField(field, source.values[name])) {
            complete = false;
            continue;
        }
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
    }
    return complete;
}

export function initializeWorkspacePrefills() {
    for (const panel of document.querySelectorAll('form [data-pm-prefill]:not([data-pm-prefill-ready])')) {
        const form = panel.closest('form');
        const context = form.elements.namedItem(panel.dataset.pmPrefillContext);
        const button = panel.querySelector('[data-pm-prefill-apply]');
        const status = panel.querySelector('[data-pm-prefill-status]');
        if (!context?.matches?.('select') || !button || !status) continue;
        let sources;
        try {
            sources = JSON.parse(panel.querySelector('[data-pm-prefill-sources]').textContent);
        } catch {
            continue;
        }
        const selectedSource = () => previousSource(sources, context, panel.dataset.pmPrefillContextKey);
        const refresh = () => {
            const source = selectedSource();
            button.disabled = !source;
            status.textContent = source ? `${panel.dataset.pmPrefillSourceLabel} ${source.label}` : panel.dataset.pmPrefillEmpty;
        };
        context.addEventListener('change', refresh);
        button.addEventListener('click', () => {
            const source = selectedSource();
            if (!source) return;
            const complete = applyPreviousValues(form, source, panel.dataset.pmPrefillFields.split(','));
            status.textContent = `${panel.dataset.pmPrefillSourceLabel} ${source.label}. ${complete ? panel.dataset.pmPrefillApplied : panel.dataset.pmPrefillPartial}`;
        });
        panel.dataset.pmPrefillReady = '';
        refresh();
    }
}
