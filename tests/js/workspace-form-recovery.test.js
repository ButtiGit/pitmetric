import assert from 'node:assert/strict';
import test from 'node:test';
import { canRestoreField, fieldPath, formSignature, inputValue, restoreField } from '../../resources/js/workspace-form-recovery.js';

test('validation only targets the same-origin operation, including method and form index', () => {
    const form = (action, method, override) => ({ action, method, elements: { namedItem: () => override ? { value: override } : null } });
    const base = 'https://pitmetric.test/garage';
    assert.equal(formSignature(form(base, 'post'), 0, base), 'POST:/garage:0');
    assert.equal(formSignature(form(base, 'post', 'PUT'), 0, base), 'PUT:/garage:0');
    assert.equal(formSignature(form(base, 'post', 'DELETE'), 1, base), 'DELETE:/garage:1');
    assert.equal(formSignature(form(base, 'get'), 0, base), null);
    assert.equal(formSignature(form('https://elsewhere.test/garage', 'post'), 0, base), null);
});

test('old input resolves nested and array values without inherited properties', () => {
    const input = { tyres: { front: ['1.2', '1.3'] }, checked: ['A', 'B'], empty: null };
    assert.deepEqual(inputValue(input, 'tyres[front][]'), ['1.2', '1.3']);
    assert.equal(inputValue(input, 'tyres[front][1]'), '1.3');
    assert.equal(fieldPath('tyres[front][]'), 'tyres.front');
    assert.equal(inputValue(input, 'empty'), null);
    assert.equal(inputValue(input, 'missing[front]'), undefined);
    assert.equal(inputValue(input, 'constructor'), undefined);
});

test('hidden context, secrets, disabled and readonly fields are never recovered', () => {
    const field = (name, type, readOnly = false, disabled = false) => ({
        name, type, readOnly, matches: selector => selector === 'input, select, textarea' || disabled,
    });
    for (const candidate of [
        field('event_id', 'hidden'), field('_method', 'text'), field('password', 'text'),
        field('notes', 'file'), field('notes', 'text', true), field('notes', 'text', false, true),
    ]) assert.equal(canRestoreField(candidate), false);
    assert.equal(canRestoreField(field('notes', 'textarea')), true);
});

test('only available options are recovered and checkbox values retain array semantics', () => {
    const options = ['A', 'B', 'C'].map(value => ({ value, disabled: value === 'C', selected: false }));
    const multi = { type: 'select-multiple', options, get selectedOptions() { return options.filter(option => option.selected); } };
    assert.equal(restoreField(multi, ['A', 'B']), true);
    assert.deepEqual(multi.selectedOptions.map(option => option.value), ['A', 'B']);
    assert.equal(restoreField(multi, ['A', 'C']), false);
    assert.deepEqual(multi.selectedOptions.map(option => option.value), ['A']);
    const single = { type: 'select-one', value: 'A', options };
    assert.equal(restoreField(single, 'C'), false);
    assert.equal(single.value, 'A');
    const checkbox = { type: 'checkbox', value: 'B', checked: false };
    assert.equal(restoreField(checkbox, ['A', 'B']), true);
    assert.equal(checkbox.checked, true);
    restoreField(checkbox, undefined);
    assert.equal(checkbox.checked, false);
});
