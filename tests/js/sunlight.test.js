import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createSunlightPreference, sunlightStorageKey } from '../../resources/js/sunlight.js';

test('sunlight preference defaults off, persists and does not change the Flux preference', () => {
    const values = new Map([['flux.appearance', 'dark']]);
    const storage = () => ({
        getItem: key => values.get(key),
        setItem: (key, value) => values.set(key, value),
    });
    const first = createSunlightPreference(storage);
    assert.equal(first.enabled, false);
    assert.equal(first.toggle(), true);
    assert.equal(values.get(sunlightStorageKey), '1');
    assert.equal(values.get('flux.appearance'), 'dark');
    const second = createSunlightPreference(storage);
    assert.equal(second.enabled, true);
    assert.equal(second.toggle(), false);
    assert.equal(first.refresh(), false);
});

test('sunlight toggle works in memory when browser storage is blocked', () => {
    const preference = createSunlightPreference(() => { throw new Error('Storage blocked'); });
    assert.equal(preference.enabled, false);
    assert.equal(preference.toggle(), true);
    assert.equal(preference.refresh(), true);
    assert.equal(preference.toggle(), false);
});
