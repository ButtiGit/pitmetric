import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const css = readFileSync(new URL('../../resources/css/app.css', import.meta.url), 'utf8');
const brandCss = readFileSync(new URL('../../resources/css/brand-tokens.css', import.meta.url), 'utf8');
const tokens = source => Object.fromEntries([...source.matchAll(/(--pm-[\w-]+):\s*([^;]+);/g)].map(([, key, value]) => [key, value.trim()]));
const brand = tokens(brandCss);
const light = { ...brand, ...tokens(css.split('    .pitmetric-app {')[1].split('    .dark .pitmetric-app,')[0]) };
const dark = { ...light, ...tokens(css.split('    .pitmetric-app.dark {')[1].split('\n    }')[0]) };

function color(palette, name) {
    const value = palette[`--pm-${name}`];
    assert.ok(value, `missing token: ${name}`);
    const reference = value.match(/^var\(--pm-([\w-]+)\)$/);
    if (reference) return color(palette, reference[1]);
    assert.match(value, /^#[0-9a-f]{6}$/i);
    return value;
}

function luminance(hex) {
    const values = hex.slice(1).match(/../g).map(channel => {
        const s = parseInt(channel, 16) / 255;
        return s <= 0.04045 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
    });
    return values[0] * 0.2126 + values[1] * 0.7152 + values[2] * 0.0722;
}

function contrast(palette, foreground, background) {
    const values = [luminance(color(palette, foreground)), luminance(color(palette, background))].sort((a, b) => a - b);
    return (values[1] + 0.05) / (values[0] + 0.05);
}

const sunlightLight = { ...light, ...tokens(css.split('    :root[data-pm-sunlight] .pitmetric-app {')[1].split('\n    }')[0]) };
const sunlightDark = { ...dark, ...tokens(css.split('    :root.dark[data-pm-sunlight] .pitmetric-app {')[1].split('\n    }')[0]) };

for (const [theme, palette] of Object.entries({ light, dark, sunlightLight, sunlightDark })) {
    test(`${theme} workspace text, status and control colors meet the selected contrast thresholds`, () => {
        for (const background of ['page', 'surface', 'elevated', 'subtle']) {
            for (const foreground of ['text', 'text-secondary', 'muted', 'accent-text']) {
                assert.ok(contrast(palette, foreground, background) >= 4.5, `${foreground} on ${background}`);
            }
            assert.ok(contrast(palette, 'border-strong', background) >= 3, `control border on ${background}`);
        }
        for (const slot of [1, 2, 3, 4]) {
            assert.ok(contrast(palette, `chart-series-${slot}`, 'page') >= 3, `series ${slot} on chart canvas`);
        }
        for (const state of ['success', 'warning', 'danger', 'info']) {
            assert.ok(contrast(palette, state, `${state}-subtle`) >= 4.5, `${state} notice`);
        }
        for (const background of ['accent', 'action-hover', 'accent-pressed']) {
            assert.ok(contrast(palette, 'text-on-accent', background) >= 4.5, `action label on ${background}`);
        }
    });
}

for (const [theme, palette] of Object.entries({ sunlightLight, sunlightDark })) {
    test(`${theme} strengthens text contrast and visible component boundaries`, () => {
        for (const background of ['page', 'surface', 'elevated', 'subtle']) {
            for (const foreground of ['text', 'text-secondary', 'muted', 'accent-text']) {
                assert.ok(contrast(palette, foreground, background) >= 7, `${foreground} on ${background}`);
            }
            assert.ok(contrast(palette, 'border', background) >= 4.5, `border on ${background}`);
            assert.ok(contrast(palette, 'focus', background) >= 3, `focus on ${background}`);
        }
    });
}
