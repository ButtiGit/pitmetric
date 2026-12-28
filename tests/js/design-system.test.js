import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const read = path => readFileSync(new URL(path, import.meta.url), 'utf8');

test('Studio catalogue covers every shared brand and workspace design token', () => {
    const css = read('../../resources/css/app.css');
    const base = css.split('    .pitmetric-app {')[1].split('    .dark .pitmetric-app,')[0];
    const brand = read('../../resources/css/brand-tokens.css');
    const catalogue = read('../../resources/views/studio/design-system.blade.php').split('@endphp')[0];
    const tokens = [...(base + brand).matchAll(/--pm-([\w-]+):\s*[^;]+;/g)].map(([, token]) => token);
    assert.ok(tokens.length > 40);
    for (const token of tokens) assert.ok(catalogue.includes(`'${token}'`), `Missing --pm-${token} in the catalogue`);
});
