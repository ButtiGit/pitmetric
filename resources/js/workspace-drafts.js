const PREFIX = 'pitmetric:workspace-draft:v1:';
export const DRAFT_TTL = 24 * 60 * 60 * 1000;
const MAX_SIZE = 32_000;
const receiptPattern = /^[a-f0-9]{32}$/;
const sensitiveName = /(?:password|passphrase|token|secret|credential|api.?key|recovery|email|phone|address|licen[cs]e|signature|authorization)/i;
const allowedTypes = new Set(['text', 'number', 'date', 'datetime-local', 'time', 'month', 'week', 'checkbox', 'radio', 'range', 'select-one', 'select-multiple', 'textarea']);

export function draftKey(scope, dialog, path, context = '') {
    if (!/^\d+:\d+$/.test(scope) || !dialog || !path.startsWith('/') || path.startsWith('//')) return null;
    return PREFIX + scope + ':' + [dialog, path, context].map(encodeURIComponent).join(':');
}

export function eligibleField(name, type) {
    return Boolean(name && !name.startsWith('_') && !sensitiveName.test(name) && allowedTypes.has(type));
}

export function readDraft(storage, key, now = Date.now()) {
    try {
        const raw = storage.getItem(key);
        if (!raw) return null;
        const entry = JSON.parse(raw);
        if (raw.length > MAX_SIZE || !Number.isFinite(entry?.updatedAt) || entry.updatedAt > now ||
            now - entry.updatedAt >= DRAFT_TTL || !Array.isArray(entry.fields) ||
            !entry.fields.every(field => field && typeof field.key === 'string' && eligibleField(field.name, field.type) &&
                validValue(field.value) && validValue(field.original)) ||
            (entry.receipt !== null && !receiptPattern.test(entry.receipt))) {
            storage.removeItem(key);
            return null;
        }
        return entry;
    } catch {
        return null;
    }
}

function validValue(value) {
    return typeof value === 'string' || typeof value === 'boolean' ||
        (Array.isArray(value) && value.every(item => typeof item === 'string'));
}

export function writeDraft(storage, key, fields, receipt = null, now = Date.now()) {
    try {
        const raw = JSON.stringify({ updatedAt: now, fields, receipt });
        if (raw.length > MAX_SIZE) return false;
        if (fields.length === 0) storage.removeItem(key);
        else storage.setItem(key, raw);
        return true;
    } catch {
        return false;
    }
}

export function maintainDrafts(storage, account, scope, receipt, now = Date.now()) {
    try {
        const keys = Array.from({ length: storage.length }, (_, index) => storage.key(index)).filter(key => key?.startsWith(PREFIX));
        for (const key of keys) {
            if (!key.startsWith(PREFIX + account + ':')) {
                storage.removeItem(key);
                continue;
            }
            const entry = readDraft(storage, key, now);
            if (entry && scope && receiptPattern.test(receipt || '') &&
                key.startsWith(PREFIX + scope + ':') && entry.receipt === receipt) storage.removeItem(key);
        }
    } catch {
        // Browsers may disable storage. Drafts remain available in memory until leaving.
    }
}

const states = new Map();
const initialFields = new WeakMap();
let guardAttached = false;
let copy = {};

function storageForTab() {
    try { return window.sessionStorage; } catch { return null; }
}

function controls(form) {
    const counts = new Map();
    const result = [];
    for (const field of form.elements) {
        if (!eligibleField(field.name, field.type) || field.matches('[data-pm-no-draft], [autocomplete="off"]') || field.readOnly) continue;
        const identity = JSON.stringify([field.name, field.type, ['radio', 'checkbox'].includes(field.type) ? field.value : '']);
        const index = counts.get(identity) || 0;
        counts.set(identity, index + 1);
        result.push({ field, key: JSON.stringify([identity, index]), name: field.name, type: field.type });
    }
    return result;
}

function readValue(field) {
    if (['checkbox', 'radio'].includes(field.type)) return field.checked;
    if (field.type === 'select-multiple') return Array.from(field.selectedOptions, option => option.value);
    return field.value;
}

function snapshot(form) {
    return new Map(controls(form).map(({ field, key }) => [key, readValue(field)]));
}

const equal = (first, second) => JSON.stringify(first) === JSON.stringify(second);

function changedFields(state) {
    return controls(state.form).filter(({ field }) => !field.disabled).flatMap(({ field, key, name, type }) => {
        const original = state.baseline.get(key);
        const value = readValue(field);
        return original !== undefined && !equal(original, value) ? [{ key, name, type, original, value }] : [];
    });
}

function updateValue(field, value) {
    if (field.disabled) return false;
    if (['checkbox', 'radio'].includes(field.type)) {
        if (typeof value !== 'boolean') return false;
        field.checked = value;
    } else if (field.type === 'select-multiple') {
        if (!Array.isArray(value) || !value.every(item => Array.from(field.options).some(option => option.value === item && !option.disabled))) return false;
        for (const option of field.options) option.selected = value.includes(option.value);
    } else {
        if (typeof value !== 'string') return false;
        if (field.type === 'select-one' && !Array.from(field.options).some(option => option.value === value && !option.disabled)) return false;
        const previous = field.value;
        field.value = value;
        if (field.value !== value) { field.value = previous; return false; }
    }
    field.dispatchEvent(new Event('input', { bubbles: true }));
    field.dispatchEvent(new Event('change', { bubbles: true }));
    return true;
}

function setStatus(state, status) {
    state.status.hidden = status === null;
    state.status.dataset.pmDraftState = status || '';
    state.message.textContent = status ? copy[status] || '' : '';
    state.discard.hidden = status === 'submitted';
}

function activeDirty() {
    return Array.from(states.values()).some(state => state.form.isConnected && state.dialog.open && !state.submitted && state.dirty);
}

function beforeUnload(event) {
    if (!activeDirty()) return;
    event.preventDefault();
    event.returnValue = '';
}

function updateGuard() {
    const needed = activeDirty();
    if (needed && !guardAttached) window.addEventListener('beforeunload', beforeUnload);
    if (!needed && guardAttached) window.removeEventListener('beforeunload', beforeUnload);
    guardAttached = needed;
}

function persist(state, status = 'saved', receipt = state.receipt, now = Date.now()) {
    state.receipt = receipt;
    const fields = changedFields(state);
    state.dirty = fields.length > 0;
    state.saved = writeDraft(state.storage, state.key, fields, receipt, now);
    setStatus(state, state.dirty ? (state.saved ? (receipt && status !== 'offline' ? 'unconfirmed' : status) : (receipt ? 'unconfirmed_unavailable' : 'unavailable')) : null);
    updateGuard();
}

function reset(state) {
    state.restoring = true;
    for (const { field, key } of controls(state.form)) {
        const value = state.baseline.get(key);
        if (value !== undefined) updateValue(field, value);
    }
    state.restoring = false;
    state.submitted = false;
    state.partial = false;
    persist(state, 'saved', null);
}

// Capture server defaults before workspace-forms restores validation errors.
export function prepareWorkspaceDraft(form) {
    if (form.matches('[data-pm-draft]') && !initialFields.has(form)) initialFields.set(form, snapshot(form));
}

function bindDraft(form, scope, storage) {
    const dialog = form.closest('dialog[data-pm-crud-dialog]');
    if (!dialog || form.method.toLowerCase() !== 'post') return;
    const url = new URL(form.action, location.href);
    if (url.origin !== location.origin) return;
    // Event entry session forms share an action, but their hidden context differs.
    const method = form.elements.namedItem('_method')?.value?.toUpperCase() || 'POST';
    const context = [method, ...['event_id', 'event_entry_id'].map(name => {
        const field = form.elements.namedItem(name);
        return field?.type === 'hidden' ? field.value : '';
    })].join(':');
    const key = draftKey(scope, dialog.id, url.pathname, context);
    if (!key) return;
    const status = document.createElement('div');
    status.className = 'mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-pm-border bg-pm-subtle p-3 text-sm text-pm-text-secondary';
    const message = document.createElement('p');
    message.className = 'min-w-0 flex-1 break-words';
    message.setAttribute('role', 'status');
    const discard = document.createElement('button');
    discard.type = 'button';
    discard.className = 'pm-ghost-button shrink-0';
    discard.dataset.pmDraftDiscard = '';
    discard.textContent = copy.discard;
    status.append(message, discard);
    form.before(status);
    const validation = form.hasAttribute('data-pm-validation-target');
    const state = { form, dialog, key, storage, status, message, discard, baseline: validation ? (initialFields.get(form) || snapshot(form)) : snapshot(form), restoring: true, dirty: false, saved: false, submitted: false, partial: false, receipt: null };
    states.set(form, state);
    const entry = readDraft(storage, key);
    if (entry) {
        const stored = new Map(entry.fields.map(item => [item.key, item]));
        for (const { field, key: fieldKey, name, type } of controls(form)) {
            const item = stored.get(fieldKey);
            if (!item || item.name !== name || item.type !== type) continue;
            stored.delete(fieldKey);
            if (validation) {
                // Laravel's old input wins over browser storage after a failed POST.
                state.baseline.set(fieldKey, item.original);
            } else if ((method !== 'POST' && !equal(state.baseline.get(fieldKey), item.original)) || !updateValue(field, item.value)) {
                state.partial = true;
            }
        }
        state.partial ||= stored.size > 0;
    }
    state.restoring = false;
    const onChange = () => {
        if (!state.restoring && !state.submitted) {
            state.partial = false;
            persist(state);
        }
    };
    form.addEventListener('input', onChange);
    form.addEventListener('change', onChange);
    discard.addEventListener('click', () => {
        if (window.confirm(copy.discard_confirm)) reset(state);
    });
    const onToggle = () => updateGuard();
    dialog.addEventListener('toggle', onToggle);
    dialog.addEventListener('close', onToggle);
    state.observer = new MutationObserver(onToggle);
    state.observer.observe(dialog, { attributes: true, attributeFilter: ['open'] });
    if (state.partial && entry && !validation) {
        // Keep the original entry if some values cannot safely be recovered yet.
        state.receipt = entry.receipt;
        state.saved = true;
    } else {
        persist(state, entry && !validation ? 'restored' : 'saved', validation ? null : entry?.receipt ?? null, entry?.updatedAt ?? Date.now());
    }
    if (state.partial) {
        state.dirty = true;
        setStatus(state, state.receipt ? 'unconfirmed_partial' : 'partial');
        updateGuard();
    }
}

export function initializeWorkspaceDrafts() {
    for (const [form, state] of states) {
        if (form.isConnected) continue;
        state.observer.disconnect();
        states.delete(form);
    }
    const root = document.querySelector('[data-pm-draft-account]');
    const storage = storageForTab();
    if (root?.dataset.pmDraftAccount) maintainDrafts(storage, root.dataset.pmDraftAccount, root.dataset.pmDraftScope, root.dataset.pmDraftReceipt);
    if (!root?.dataset.pmDraftScope) { updateGuard(); return; }
    try { copy = JSON.parse(root.querySelector('[data-pm-draft-copy]').textContent); } catch { return; }
    for (const form of root.querySelectorAll('form[data-pm-draft]')) {
        if (!states.has(form)) bindDraft(form, root.dataset.pmDraftScope, storage);
    }
    updateGuard();
}

if (typeof document !== 'undefined') {
    document.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        if (event.target.matches?.('form[data-pm-clear-drafts]')) maintainDrafts(storageForTab(), '', null, null);
    });
    document.addEventListener('livewire:navigate', event => {
        if (activeDirty() && !window.confirm(copy.leave)) event.preventDefault();
    });
    // Closing a locally saved draft is safe; if saving failed, ask before hiding it.
    function canClose(dialog) {
        const unsaved = Array.from(states.values()).some(state => state.dialog === dialog && state.dirty && !state.saved && !state.submitted);
        return !unsaved || window.confirm(copy.close_unavailable);
    }
    document.addEventListener('click', event => {
        const button = event.target.closest?.('[data-pm-dialog-close], [data-pm-dialog-cancel]');
        if (button && !canClose(button.closest('dialog'))) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);
    document.addEventListener('cancel', event => {
        if (!canClose(event.target)) event.preventDefault();
    }, true);
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        for (const state of states.values()) {
            if (!state.submitted) continue;
            if (state.saved && !readDraft(state.storage, state.key)) reset(state);
            else {
                state.submitted = false;
                persist(state);
                if (state.dirty && !state.receipt) setStatus(state, 'unconfirmed_unavailable');
            }
        }
        updateGuard();
    });
}

// Never navigate away on a known offline connection. The operator decides when to retry.
export function preventOfflineDraftSubmission(form) {
    const state = states.get(form);
    if (!state || navigator.onLine !== false) return false;
    persist(state, 'offline');
    setStatus(state, state.receipt ? 'offline_unconfirmed' : state.saved ? 'offline' : 'offline_unavailable');
    return true;
}

// Called by the existing form runtime only after it accepts the submission.
export function submitWorkspaceDraft(form) {
    const state = states.get(form);
    if (!state) return;
    const oldMarker = state.form.querySelector('input[name="_pm_draft_receipt"]');
    oldMarker?.remove();
    persist(state);
    if (state.dirty) {
        try {
            const receipt = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
            persist(state, 'saved', receipt);
            if (state.saved) {
                const marker = document.createElement('input');
                marker.type = 'hidden';
                marker.name = '_pm_draft_receipt';
                marker.value = receipt;
                state.form.append(marker);
            }
        } catch {
            // Submission must still work when storage or Web Crypto is unavailable.
        }
    }
    state.submitted = true;
    if (state.dirty) setStatus(state, 'submitted');
    updateGuard();
}
