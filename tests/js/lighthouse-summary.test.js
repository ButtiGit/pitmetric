import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import { mkdtempSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const script = fileURLToPath(new URL('../performance/lighthouse-summary.mjs', import.meta.url));

test('summarizes completed lab profiles and rejects a redirected or incomplete report', t => {
    const directory = mkdtempSync(join(tmpdir(), 'pm-lighthouse-'));
    t.after(() => rmSync(directory, { recursive: true, force: true }));
    const report = {
        finalDisplayedUrl: 'http://127.0.0.1:8000/it',
        categories: { performance: { score: 0.9 }, accessibility: { score: 0.95 } },
        audits: {
            'largest-contentful-paint': { numericValue: 1234 },
            'total-blocking-time': { numericValue: 50 },
            'cumulative-layout-shift': { numericValue: 0.023 },
        },
    };
    for (const profile of ['desktop', 'mobile']) {
        writeFileSync(join(directory, `lighthouse-${profile}.report.json`), JSON.stringify(report));
    }
    const result = execFileSync(process.execPath, [script, directory], { encoding: 'utf8' });
    assert.match(result, /desktop \| 90 \| 95 \| 1234 \| 50 \| 0\.023/);
    assert.match(result, /mobile \| 90 \| 95/);
    writeFileSync(join(directory, 'lighthouse-mobile.report.json'), JSON.stringify({ ...report, finalDisplayedUrl: 'http://127.0.0.1:8000/login' }));
    assert.notEqual(spawnSync(process.execPath, [script, directory]).status, 0);
});
