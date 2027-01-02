import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import test from 'node:test';

const cwd = new URL('../../', import.meta.url);

test('tracked files never contain environment credentials and environment variants are ignored', () => {
    const tracked = execFileSync('git', ['ls-files', '-z'], { cwd, encoding: 'utf8' }).split('\0');
    const prohibited = tracked.filter(path => /(?:^|\/)\.env(?:$|\.)/.test(path) && !path.endsWith('.env.example'));
    assert.deepEqual(prohibited, [], 'Only documented environment templates may be committed');
    for (const path of ['.env', '.env.local', '.env.production', 'mobile/.env.staging', 'public/.env']) {
        assert.doesNotThrow(() => execFileSync('git', ['check-ignore', '--no-index', '-q', path], { cwd }));
    }
});
