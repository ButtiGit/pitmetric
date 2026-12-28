import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const build = new URL('../../public/build/', import.meta.url);

test('Vite keeps page-only JavaScript and CSS out of the default workspace bundle', () => {
    const manifest = JSON.parse(readFileSync(new URL('manifest.json', build), 'utf8'));
    const app = manifest['resources/js/app.js'];
    const pageModules = ['pitmetric-demo', 'championship-import', 'session-weather', 'circuit-geolocation', 'in-pista', 'telemetry-comparison', 'f1-live', 'design-system'];

    for (const name of pageModules) {
        const feature = `resources/js/${name}.js`;
        assert.ok(app.dynamicImports.includes(feature), `${name} must be a dynamic import`);
        assert.ok(!(app.imports ?? []).includes(feature), `${name} must not be a static import`);
        assert.ok(manifest[feature].isDynamicEntry);
    }

    const appCss = app.css.map(file => readFileSync(new URL(file, build), 'utf8')).join('\n');
    for (const [entry, selector] of [
        ['resources/css/in-pista.css', '.in-pista-head{'],
        ['resources/css/weekend-report.css', '.pm-weekend-report{'],
    ]) {
        assert.ok(manifest[entry].isEntry);
        assert.ok(readFileSync(new URL(manifest[entry].file, build), 'utf8').includes(selector));
        assert.ok(!appCss.includes(selector), `${selector} leaked into the default app CSS`);
    }
});
