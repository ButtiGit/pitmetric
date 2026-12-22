import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const script = fileURLToPath(new URL('../../bootstrap/operations/php-performance.sh', import.meta.url));

test('preserves the Nix wrapper scan path and appends the PitMetric ini directory exactly once', () => {
    const result = execFileSync('sh', ['-c', `
        php() { printf '%s' "/nix/store/php/lib"; }
        . "$1" && printf '%s' "$PHP_INI_SCAN_DIR"
    `, 'sh', script], { encoding: 'utf8' });
    assert.equal(result, '/nix/store/php/lib:/app/bootstrap/operations');
});

test('preserves the compiled scan directory if PHP has no environment override', () => {
    const result = execFileSync('sh', ['-c', `
        php() { printf '%s' ""; }
        . "$1" && printf '%s' "$PHP_INI_SCAN_DIR"
    `, 'sh', script], { encoding: 'utf8' });
    assert.equal(result, ':/app/bootstrap/operations');
});

test('sourcing twice preserves an already extended scan path', () => {
    const result = execFileSync('sh', ['-c', `
        unset PHP_INI_SCAN_DIR
        php() { printf '%s' "\${PHP_INI_SCAN_DIR:-/nix/store/php/lib}"; }
        . "$1" && . "$1" && printf '%s' "$PHP_INI_SCAN_DIR"
    `, 'sh', script], { encoding: 'utf8' });
    assert.equal(result, '/nix/store/php/lib:/app/bootstrap/operations');
});
