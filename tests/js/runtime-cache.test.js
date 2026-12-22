import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import { chmodSync, copyFileSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const script = new URL('../../bootstrap/operations/refresh-runtime-cache.sh', import.meta.url);

function fixture(t) {
    const directory = mkdtempSync(join(tmpdir(), 'pitmetric-runtime-cache-'));
    t.after(() => rmSync(directory, { recursive: true, force: true }));
    mkdirSync(join(directory, 'bootstrap', 'operations'), { recursive: true });
    mkdirSync(join(directory, 'storage', 'app', 'private'), { recursive: true });
    mkdirSync(join(directory, 'bin'));
    writeFileSync(join(directory, 'storage', 'app', 'private', 'backup.txt'), 'untouched');
    copyFileSync(script, join(directory, 'bootstrap', 'operations', 'refresh-runtime-cache.sh'));
    const php = join(directory, 'bin', 'php');
    writeFileSync(php, '#!/bin/sh\nprintf "%s\\n" "$*" >> calls.log\nif [ "$2" = "${FAIL_COMMAND:-}" ]; then exit 7; fi\n');
    chmodSync(php, 0o755);
    // Exercise the non-root (local/CI) branch even if tests run in a root container.
    const id = join(directory, 'bin', 'id');
    writeFileSync(id, '#!/bin/sh\nprintf "1000\\n"\n');
    chmodSync(id, 0o755);
    return {
        directory,
        env: { ...process.env, PATH: join(directory, 'bin') + ':' + process.env.PATH },
        script: join(directory, 'bootstrap', 'operations', 'refresh-runtime-cache.sh'),
    };
}

test('runtime cache refresh skips Blade precompilation and preserves the application cache', t => {
    const { directory, env, script } = fixture(t);
    execFileSync('sh', [script], { env });
    assert.deepEqual(readFileSync(join(directory, 'calls.log'), 'utf8').trim().split('\n'), [
        'artisan optimize:clear --except=cache --no-interaction',
        'artisan config:cache --no-interaction',
        'artisan event:cache --no-interaction',
        'artisan route:cache --no-interaction',
    ]);
    assert.equal(readFileSync(join(directory, 'storage/app/private/backup.txt'), 'utf8'), 'untouched');
});

test('runtime cache refresh stops and returns failure if a cache command fails', t => {
    const { directory, env, script } = fixture(t);
    const result = spawnSync('sh', [script], { env: { ...env, FAIL_COMMAND: 'config:cache' } });
    assert.equal(result.status, 7);
    assert.deepEqual(readFileSync(join(directory, 'calls.log'), 'utf8').trim().split('\n'), [
        'artisan optimize:clear --except=cache --no-interaction',
        'artisan config:cache --no-interaction',
    ]);
});
