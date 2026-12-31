import assert from 'node:assert/strict';
import test from 'node:test';
import { navigationMatches, normalizeSearch, sameOriginPath } from '../../resources/js/command-palette.js';

test('navigation search matches labels regardless of case, accents or surrounding whitespace', () => {
    const commands = [{ label: 'Attività' }, { label: 'Circuiti' }, { label: 'Garage' }];
    assert.equal(normalizeSearch('  ATTIVITÀ  '), 'attivita');
    assert.deepEqual(navigationMatches(commands, 'attivita'), [commands[0]]);
    assert.deepEqual(navigationMatches(commands, 'not found'), []);
    assert.equal(navigationMatches(Array.from({ length: 10 }, (_, i) => ({ label: `Page ${i}` })), '').length, 8);
});

test('record navigation accepts only safe same-origin URLs and preserves fragments', () => {
    const origin = 'https://pitmetric.it';
    assert.equal(sameOriginPath('/garage#vehicle-4', origin), '/garage#vehicle-4');
    assert.equal(sameOriginPath(origin + '/sessions?record=9#session-9', origin), '/sessions?record=9#session-9');
    for (const unsafe of ['', null, 'javascript:alert(1)', 'https://example.test', '//example.test', origin + '//example.test', 'https://user@pitmetric.it/garage']) {
        assert.equal(sameOriginPath(unsafe, origin), null);
    }
});
