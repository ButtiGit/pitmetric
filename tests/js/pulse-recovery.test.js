import assert from 'node:assert/strict';
import test from 'node:test';
import { installPulseRecovery } from '../../resources/js/pulse-recovery.js';

test('Pulse displays a persistent stale-data warning rather than a modal for failed refreshes', () => {
    const message = { textContent: '' };
    const notice = {
        hidden: true,
        dataset: { serverMessage: 'Refresh failed', passwordMessage: 'Password expired' },
        querySelector: () => message,
    };
    let interceptor;
    assert.equal(installPulseRecovery({ interceptRequest: callback => { interceptor = callback; } }, notice), true);
    let error;
    interceptor({ onError: callback => { error = callback; } });

    for (const status of [500, 503, 423, 403, 419, 422]) {
        let prevented = false;
        notice.hidden = true;
        error({ response: { status }, preventDefault: () => { prevented = true; } });
        const handled = status >= 500 || status === 423;
        assert.equal(prevented, handled);
        assert.equal(notice.hidden, !handled);
        if (handled) assert.equal(message.textContent, status === 423 ? 'Password expired' : 'Refresh failed');
    }

    assert.equal(installPulseRecovery({}, notice), false);
    assert.equal(installPulseRecovery({}, null), false);
});
