import assert from 'node:assert/strict';
import test from 'node:test';
import { applyPreviousValues, previousSource } from '../../resources/js/workspace-prefill.js';

function select(name, value, options = ['A', 'B', '']) {
    return {
        name, type: 'select-one', value,
        matches: selector => ['select', 'input, select, textarea'].includes(selector),
        options: options.map(value => ({ value, disabled: value === 'B' })),
        events: [],
        dispatchEvent(event) { this.events.push(event.type); },
    };
}

test('previous values use only the selected vehicle or exact selected session', () => {
    const sources = { 7: { label: 'Kart' }, 8: { label: 'Formula' } };
    assert.deepEqual(previousSource(sources, { value: '7' }), sources[7]);
    assert.deepEqual(previousSource(sources, { value: '17', selectedOptions: [{ dataset: { vehicleId: '8' } }] }, 'vehicleId'), sources[8]);
    assert.equal(previousSource(sources, { value: '9' }), null);
    assert.equal(previousSource(sources, { value: 'constructor' }), null);
});

test('applying previous values never copies measurements or hidden context and skips unavailable options', () => {
    const setup = select('technical_setup_id', '');
    const layout = select('circuit_layout_id', 'A');
    const notes = { name: 'notes', value: 'My new notes' };
    const fields = { technical_setup_id: setup, circuit_layout_id: layout, notes };
    const form = { elements: { namedItem: name => fields[name] } };
    const source = { values: { technical_setup_id: 'A', circuit_layout_id: 'B', notes: 'old notes', completed_laps: 20 } };
    assert.equal(applyPreviousValues(form, source, ['technical_setup_id', 'circuit_layout_id']), false);
    assert.equal(setup.value, 'A');
    assert.equal(layout.value, 'A');
    assert.equal(notes.value, 'My new notes');
    assert.deepEqual(setup.events, ['input', 'change']);
    assert.deepEqual(layout.events, []);
    assert.equal(applyPreviousValues(form, { values: { technical_setup_id: null } }, ['technical_setup_id']), true);
    assert.equal(setup.value, '');
});
