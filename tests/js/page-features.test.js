import test from 'node:test';
import assert from 'node:assert/strict';
import { loadPageFeatures } from '../../resources/js/page-features.js';

test('only features needed by the current page are loaded and initialized', async () => {
    const calls = [];
    const root = { querySelector: selector => selector === '#active' };
    const features = ['#active', '#inactive'].map(selector => ({
        selector,
        async load() {
            calls.push(['load', selector]);
            return { initialize() { calls.push(['initialize', selector]); } };
        },
        initialize: 'initialize',
    }));
    await loadPageFeatures(root, features);
    assert.deepEqual(calls, [['load', '#active'], ['initialize', '#active']]);
});

test('navigation while a feature loads does not initialize an absent page', async () => {
    let present = true;
    let resolve;
    const pending = new Promise(done => { resolve = done; });
    let count = 0;
    const root = { querySelector: () => present };
    const features = [{ selector: '#page', load: () => pending, initialize: 'initialize' }];
    const first = loadPageFeatures(root, features);
    present = false;
    resolve({ initialize() { count++; } });
    await first;
    assert.equal(count, 0);
    present = true;
    await loadPageFeatures(root, features);
    assert.equal(count, 1);
});

test('a failed chunk does not prevent the remaining page features from initializing', async t => {
    const error = t.mock.method(console, 'error', () => {});
    let initialized = false;
    await loadPageFeatures({ querySelector: () => true }, [
        { selector: '#one', load: async () => { throw new Error('offline'); }, initialize: 'initialize' },
        { selector: '#two', load: async () => ({ initialize() { initialized = true; } }), initialize: 'initialize' },
    ]);
    assert.equal(initialized, true);
    assert.equal(error.mock.callCount(), 1);
});
