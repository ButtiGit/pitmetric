import assert from 'node:assert/strict';
import test from 'node:test';
import { DRAFT_TTL, draftKey, eligibleField, maintainDrafts, readDraft, writeDraft } from '../../resources/js/workspace-drafts.js';

function memoryStorage() {
    const data = new Map();
    return {
        get length() { return data.size; },
        key(index) { return [...data.keys()][index] ?? null; },
        getItem(key) { return data.get(key) ?? null; },
        setItem(key, value) { data.set(key, value); },
        removeItem(key) { data.delete(key); },
    };
}

const now = 100_000_000;
const receipt = 'ab'.repeat(16);
const field = { key: 'name', name: 'name', type: 'text', original: '', value: 'Kart' };
const key = draftKey('1:7', 'create-vehicle', '/garage', 'POST');

test('draft keys isolate account, workspace, record, form and event entry', () => {
    const keys = [key, draftKey('2:7', 'create-vehicle', '/garage', 'POST'), draftKey('1:8', 'create-vehicle', '/garage', 'POST'),
        draftKey('1:7', 'edit-vehicle', '/garage/1', 'PUT'), draftKey('1:7', 'create-vehicle', '/garage', 'POST:4:2')];
    assert.equal(new Set(keys).size, keys.length);
    assert.equal(draftKey('', 'create-vehicle', '/garage'), null);
    assert.equal(draftKey('1:7', 'create-vehicle', '//external.test'), null);
});

test('metadata, secrets, contact information and uploaded files are excluded', () => {
    for (const [name, type] of [['_token', 'text'], ['_method', 'text'], ['api_key', 'text'], ['password', 'text'], ['email', 'text'], ['phone', 'text'], ['image', 'file'], ['secret', 'textarea'], ['record_id', 'hidden']]) {
        assert.equal(eligibleField(name, type), false, name);
    }
    for (const [name, type] of [['vehicle_id', 'select-one'], ['notes', 'textarea'], ['duration', 'number'], ['wet', 'checkbox']]) assert.equal(eligibleField(name, type), true);
});

test('drafts survive until acknowledgment and expire after a bounded lifetime', () => {
    const storage = memoryStorage();
    assert.equal(writeDraft(storage, key, [field], receipt, now), true);
    assert.deepEqual(readDraft(storage, key, now)?.fields, [field]);
    maintainDrafts(storage, '1', '1:8', receipt, now);
    assert.ok(readDraft(storage, key, now));
    maintainDrafts(storage, '1', '1:7', 'cd'.repeat(16), now);
    assert.ok(readDraft(storage, key, now));
    maintainDrafts(storage, '1', '1:7', receipt, now);
    assert.equal(readDraft(storage, key, now), null);
    writeDraft(storage, key, [field], null, now);
    assert.equal(readDraft(storage, key, now + DRAFT_TTL), null);
    assert.equal(storage.length, 0);
});

test('another account purges private drafts without deleting unrelated session storage', () => {
    const storage = memoryStorage();
    writeDraft(storage, key, [field], null, now);
    const foreign = draftKey('2:9', 'create-vehicle', '/garage', 'POST');
    writeDraft(storage, foreign, [field], null, now);
    storage.setItem('unrelated', 'keep');
    maintainDrafts(storage, '2', '2:9', null, now);
    assert.equal(readDraft(storage, key, now), null);
    assert.ok(readDraft(storage, foreign, now));
    assert.equal(storage.getItem('unrelated'), 'keep');
});

test('unavailable storage and oversized or malformed drafts fail safely', () => {
    const storage = memoryStorage();
    assert.equal(writeDraft(null, key, [field]), false);
    assert.equal(readDraft(null, key), null);
    assert.equal(writeDraft(storage, key, [{ ...field, value: 'x'.repeat(33_000) }], null, now), false);
    storage.setItem(key, JSON.stringify({ updatedAt: now, fields: [{ ...field, name: 'password' }], receipt: null }));
    assert.equal(readDraft(storage, key, now), null);
    assert.equal(storage.length, 0);
});
