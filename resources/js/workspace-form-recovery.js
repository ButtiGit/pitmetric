const excludedTypes = new Set(['hidden', 'password', 'file', 'submit', 'button', 'reset', 'image']);
const privateName = /(?:password|passphrase|token|secret|credential|api.?key|recovery|authorization)/i;

export function formSignature(form, index, baseUrl) {
    const url = new URL(form.action, baseUrl);
    const method = form.method.toUpperCase();
    if (method !== 'POST' || url.origin !== new URL(baseUrl).origin) return null;
    const verb = form.elements.namedItem('_method')?.value?.toUpperCase() || method;
    return `${verb}:${url.pathname}:${index}`;
}

export function fieldPath(name) {
    return name.replace(/\[([^\]]*)\]/g, '.$1').replace(/\.$/, '');
}

export function inputValue(input, name) {
    return fieldPath(name).split('.').reduce((value, key) =>
        value != null && Object.hasOwn(value, key) ? value[key] : undefined, input);
}

export function canRestoreField(field) {
    return Boolean(field.matches('input, select, textarea') && field.name && !field.name.startsWith('_') && !privateName.test(field.name) &&
        !excludedTypes.has(field.type) && !field.readOnly && !field.matches(':disabled, [data-pm-no-restore]'));
}

export function restoreField(field, value) {
    if (['checkbox', 'radio'].includes(field.type)) {
        field.checked = Array.isArray(value) ? value.map(String).includes(field.value) : String(value ?? '') === field.value;
    } else if (field.type === 'select-multiple') {
        if (value !== undefined && !Array.isArray(value)) return false;
        const values = (value || []).map(String);
        for (const option of field.options) option.selected = !option.disabled && values.includes(option.value);
        if (!values.every(item => Array.from(field.selectedOptions).some(option => option.value === item))) return false;
    } else {
        if (value === undefined) return true;
        if (typeof value === 'object' && value !== null) return false;
        const desired = String(value ?? '');
        if (field.type === 'select-one' && !Array.from(field.options).some(option => option.value === desired && !option.disabled)) return false;
        const previous = field.value;
        field.value = desired;
        if (field.value !== desired) { field.value = previous; return false; }
    }
    return true;
}
