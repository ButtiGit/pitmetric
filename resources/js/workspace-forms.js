import { initializeWorkspaceDrafts, prepareWorkspaceDraft, submitWorkspaceDraft, preventOfflineDraftSubmission } from './workspace-drafts';
import { initializeWorkspacePrefills } from './workspace-prefill';
import { formSignature, fieldPath, inputValue, canRestoreField, restoreField } from './workspace-form-recovery';

function setMarker(form, name, value) {
    let marker = form.querySelector(`input[type="hidden"][name="${name}"]`);
    if (!marker) {
        marker = document.createElement('input');
        marker.type = 'hidden';
        marker.name = name;
        form.append(marker);
    }
    marker.value = value;
}

function restoreValidation(form, dialog, input, errors) {
    const occurrences = new Map();
    for (const [index, field] of Array.from(form.elements).entries()) {
        if (!canRestoreField(field)) continue;
        let value = inputValue(input, field.name);
        if (field.name.endsWith('[]') && Array.isArray(value) && !['checkbox', 'radio', 'select-multiple'].includes(field.type)) {
            const occurrence = occurrences.get(field.name) || 0;
            occurrences.set(field.name, occurrence + 1);
            value = value[occurrence];
        }
        restoreField(field, value);
        const errorKey = fieldPath(field.name);
        const messages = errors[errorKey] || Object.entries(errors).find(([key]) => key.startsWith(`${errorKey}.`))?.[1];
        if (messages) {
            const error = document.createElement('p');
            error.id = `${dialog.id}-error-${index}`;
            error.className = 'text-xs text-pm-danger';
            error.textContent = messages.join(' ');
            field.setAttribute('aria-invalid', 'true');
            const descriptions = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
            field.setAttribute('aria-describedby', [...new Set([...descriptions, error.id])].join(' '));
            const label = field.closest('label');
            if (label) label.append(error);
            else field.after(error);
        }
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
    }
}

function syncVehicleOptions(form) {
    if (form.dataset.pmSyncing) return;
    form.dataset.pmSyncing = 'true';
    const vehicle = form.querySelector('select[name="vehicle_id"]');
    const version = form.querySelector('select[name="configuration_version_id"]');
    const selectedVehicle = vehicle?.value || version?.selectedOptions[0]?.dataset.vehicleId;
    for (const select of form.querySelectorAll('select[data-pm-vehicle-options]')) {
        if (select === version && !vehicle) continue;
        for (const option of select.options) {
            const unavailable = Boolean(option.dataset.vehicleId && selectedVehicle && option.dataset.vehicleId !== selectedVehicle);
            option.hidden = unavailable;
            option.disabled = unavailable;
        }
        if (select.selectedOptions[0]?.disabled) select.value = '';
        select.dispatchEvent(new Event('input', { bubbles: true }));
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }
    delete form.dataset.pmSyncing;
}

function initializeWorkspaceForms() {
    if (!document.querySelector('[data-pm-workspace]')) return;
    for (const table of document.querySelectorAll('[data-pm-responsive-table]')) {
        const headers = Array.from(table.tHead?.rows[0]?.cells || [], cell => cell.textContent.trim());
        for (const row of table.tBodies[0]?.rows || []) {
            Array.from(row.cells).forEach((cell, index) => {
                cell.dataset.label = headers[index] || '';
                cell.toggleAttribute('data-pm-empty-cell', !cell.textContent.trim() && !cell.children.length);
            });
        }
    }
    for (const field of document.querySelectorAll('[data-pm-workspace] input, [data-pm-workspace] select, [data-pm-workspace] textarea')) {
        const label = field.closest('label')?.querySelector('.pm-label')?.textContent.trim();
        if (label && !field.hasAttribute('aria-label') && !field.hasAttribute('aria-labelledby')) field.setAttribute('aria-label', label);
    }
    for (const dialog of document.querySelectorAll('dialog[data-pm-crud-dialog]')) {
        if (dialog.dataset.pmInitialized) continue;
        dialog.dataset.pmInitialized = 'true';
        const forms = Array.from(dialog.querySelectorAll('form'));
        const writeForms = new Map();
        for (const [index, form] of forms.entries()) {
            const signature = formSignature(form, index, location.href);
            if (!signature) continue;
            writeForms.set(signature, form);
            setMarker(form, '_pm_dialog', dialog.id);
            setMarker(form, '_pm_form', signature);
            syncVehicleOptions(form);
            form.addEventListener('change', event => {
                if (['vehicle_id', 'configuration_version_id'].includes(event.target.name)) syncVehicleOptions(form);
            });
            prepareWorkspaceDraft(form);
        }
        const stateElement = dialog.querySelector('[data-pm-form-state]');
        if (stateElement) {
            const { input, errors, form: signature } = JSON.parse(stateElement.textContent);
            // Old requests had no form marker. Recover their input only when the target is unambiguous.
            const target = signature ? writeForms.get(signature) : writeForms.size === 1 ? writeForms.values().next().value : null;
            if (target) {
                target.dataset.pmValidationTarget = '';
                restoreValidation(target, dialog, input, errors);
            }
            dialog.showModal();
            const pageErrors = document.querySelectorAll('[data-pm-page-errors]');
            for (const summary of pageErrors) summary.hidden = true;
            dialog.addEventListener('close', () => {
                for (const summary of pageErrors) summary.hidden = false;
            }, { once: true });
            dialog.querySelector('[data-pm-form-errors]')?.focus();
        }
    }

    initializeWorkspaceDrafts();
    initializeWorkspacePrefills();

    // Restore direct links to the next operation after a normal or Livewire navigation.
    const target = document.getElementById(location.hash.slice(1));
    if (target?.matches('dialog[data-pm-crud-dialog]') && !target.open && !document.querySelector('dialog[open]')) target.showModal();
}

document.addEventListener('submit', event => {
    const form = event.target;
    if (!form.closest('[data-pm-workspace]') || event.defaultPrevented || form.method.toLowerCase() !== 'post') return;
    if (form.dataset.pmSubmitting) {
        event.preventDefault();
        return;
    }
    if (preventOfflineDraftSubmission(form)) {
        event.preventDefault();
        return;
    }
    submitWorkspaceDraft(form);
    form.dataset.pmSubmitting = 'true';
    form.setAttribute('aria-busy', 'true');
    if (form.closest('dialog[data-pm-crud-dialog]')) {
        const submitter = event.submitter;
        if (submitter?.matches('.pm-race-button, .pm-ghost-button, .pm-danger-button, .pm-row-action')) {
            submitter.setAttribute('data-pm-submitter', '');
        }
        // Keep the live status outside the busy form, so assistive technology announces it.
        const status = document.createElement('span');
        status.dataset.pmSubmitStatus = '';
        status.setAttribute('role', 'status');
        status.textContent = document.documentElement.lang === 'it' ? 'Salvataggio in corso…' : 'Saving…';
        form.after(status);
    }
});
window.addEventListener('pageshow', () => {
    for (const form of document.querySelectorAll('[data-pm-submitting]')) {
        delete form.dataset.pmSubmitting;
        form.removeAttribute('aria-busy');
        form.querySelector('[data-pm-submitter]')?.removeAttribute('data-pm-submitter');
        if (form.nextElementSibling?.matches('[data-pm-submit-status]')) form.nextElementSibling.remove();
    }
});
document.addEventListener('DOMContentLoaded', initializeWorkspaceForms);
document.addEventListener('livewire:navigated', initializeWorkspaceForms);
window.addEventListener('hashchange', initializeWorkspaceForms);
if (document.readyState !== 'loading') initializeWorkspaceForms();
