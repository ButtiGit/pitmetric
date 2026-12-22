import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import test from 'node:test';

const require = createRequire(import.meta.url);

// Capacitor and its iOS build tools still use CommonJS imports of plist.
test('patched plist remains compatible with Capacitor build tooling', () => {
    const plist = require('plist');
    const simplePlist = require('simple-plist');
    const { parsePlistString } = require('@trapezedev/project/dist/util/plist.js');
    const values = { CFBundleDisplayName: 'PitMetric', CFBundleVersion: '1', UIRequiresFullScreen: true };
    const xml = plist.build(values);

    assert.deepEqual(plist.parse(xml), values);
    assert.deepEqual(simplePlist.parse(xml), values);
    assert.deepEqual(parsePlistString(xml), values);
});
