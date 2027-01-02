import assert from 'node:assert/strict';
import test from 'node:test';
import { dashboardStorageKey, moveDashboardSection, normalizeDashboardState } from '../../resources/js/dashboard-preferences.js';
import { shortcutRoute } from '../../resources/js/workspace-shortcuts.js';

test('dashboard preferences admit only known sections and widgets, remove duplicates and add new sections', () => {
    assert.deepEqual(normalizeDashboardState({
        order: ['areas', 'areas', 'untrusted', 'stats'],
        hidden: ['stats', 'stats', 'mandatory', '__proto__'],
        hiddenWidgets: ['recent-session', 'recent-session', 'warning'],
    }, ['stats', 'event', 'areas'], ['recent-session', 'recent-activity']), {
        order: ['areas', 'stats', 'event'],
        hidden: ['stats'],
        hiddenWidgets: ['recent-session'],
    });
    assert.deepEqual(normalizeDashboardState(null, ['stats', 'areas']), {
        order: ['stats', 'areas'], hidden: [], hiddenWidgets: [],
    });
});

test('dashboard storage is separated by account and workspace and rejects invalid identifiers', () => {
    assert.equal(dashboardStorageKey('desktop', '8', '9'), 'pitmetric.desktop-dashboard.8.9');
    assert.notEqual(dashboardStorageKey('desktop', '8', '9'), dashboardStorageKey('desktop', '8', '10'));
    assert.notEqual(dashboardStorageKey('desktop', '8', '9'), dashboardStorageKey('mobile', '8', '9'));
    assert.equal(dashboardStorageKey('desktop', '8', 'demo'), 'pitmetric.desktop-dashboard.8.demo');
    assert.equal(dashboardStorageKey('desktop', 'guest', '9'), null);
    assert.equal(dashboardStorageKey('desktop', '8', '9.other'), null);
});

test('section movement stays inside known boundaries without mutating the old order', () => {
    const start = ['stats', 'event', 'areas'];
    assert.deepEqual(moveDashboardSection(start, 'areas', 'up'), ['stats', 'areas', 'event']);
    assert.deepEqual(moveDashboardSection(start, 'stats', 'up'), start);
    assert.deepEqual(moveDashboardSection(start, 'event', '__proto__'), start);
    assert.deepEqual(start, ['stats', 'event', 'areas']);
});

test('workspace shortcuts require exact modifiers and do not interrupt editing or open dialogs', () => {
    const valid = { code: 'KeyG', altKey: true, shiftKey: true };
    assert.equal(shortcutRoute(valid), 'garage.index');
    for (const extra of [{ altKey: false }, { shiftKey: false }, { ctrlKey: true }, { metaKey: true }, { repeat: true }, { isComposing: true }, { defaultPrevented: true }, { code: 'KeyK' }, { code: '__proto__' }]) {
        assert.equal(shortcutRoute({ ...valid, ...extra }), null);
    }
    assert.equal(shortcutRoute(valid, true), null);
});
