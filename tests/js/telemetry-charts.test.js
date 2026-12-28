import test from 'node:test';
import assert from 'node:assert/strict';
import { finiteNumber, comparisonAxis, prepareSeries, drawLineChart, drawTrace } from '../../resources/js/telemetry-charts.js';

test('normalizes numeric samples without inventing zero readings', () => {
    for (const value of [null, undefined, '', '  ', false, true, {}, [], Infinity, NaN, 'N/A']) {
        assert.equal(finiteNumber(value), null);
    }
    for (const value of [0, '0', '-0.25', 12.5]) assert.equal(finiteNumber(value), Number(value));
});

test('the comparison has exactly one physical axis even with mixed acquisitions', () => {
    const dataset = points => ({ points });
    assert.deepEqual(comparisonAxis([dataset([{ distance: 0 }, { distance: 10 }]), dataset([{ distance: 5 }])]), { key: 'distance', unit: 'm', scale: 1 });
    assert.deepEqual(comparisonAxis([dataset([{ distance: 0, time: 1000 }]), dataset([{ distance: null, time: 2000 }])]), { key: 'time', unit: 's', scale: 1000 });
    assert.equal(comparisonAxis([]).key, 'time');
});

test('invalid samples and backward axes break segments and preserve genuine zeros', () => {
    const [item] = prepareSeries([{ label: 'Kart A', slot: 2, points: [
        { x: 0, y: 0 }, { x: 1, y: null }, { x: 2, y: 30 }, { x: 3, y: undefined },
        { x: 4, y: 20 }, { x: 5, y: 25 }, { x: 0, y: 10 }, { x: null, y: 100 }, { x: 1, y: '' },
    ] }], point => point.x, point => point.y, { monotonic: true });
    assert.equal(item.count, 5);
    assert.deepEqual(item.segments.map(segment => segment.map(point => point.x)), [[0], [2], [4, 5], [0]]);
    assert.equal(item.minY, 0);
    assert.equal(item.maxY, 30);
    assert.equal(item.slot, 2);
});

test('GPS preserves the path through a decreasing coordinate while splitting missing pairs', () => {
    const [item] = prepareSeries([{ label: 'Trace', points: [
        { x: 2, y: 1 }, { x: 1, y: 0 }, { x: null, y: 4 }, { x: 3, y: 1 },
    ] }], point => point.x, point => point.y);
    assert.deepEqual(item.segments.map(segment => segment.map(point => point.x)), [[2, 1], [3]]);
});

test('canvas rendering stays finite and retains single-sample markers at narrow widths', () => {
    const calls = [];
    globalThis.window = { devicePixelRatio: 3 };
    globalThis.getComputedStyle = () => ({ getPropertyValue: () => '#111111' });
    try {
        const ctx = new Proxy({}, {
            get(target, key) {
                if (key === 'measureText') return value => ({ width: String(value).length * 7 });
                if (key in target) return target[key];
                return (...args) => {
                    for (const arg of args) if (typeof arg === 'number') assert.ok(Number.isFinite(arg), key);
                    calls.push([key, ...args]);
                };
            },
        });
        const canvas = { clientWidth: 180, clientHeight: 230, getContext: () => ctx };
        const series = prepareSeries([
            { label: 'A', slot: 1, points: [{ x: 0, y: 0 }, { x: 1, y: null }, { x: 2, y: 0 }] },
            { label: 'B', slot: 3, points: [{ x: 4, y: 0 }] },
        ], point => point.x, point => point.y, { monotonic: true });
        drawLineChart(canvas, series, 'it');
        assert.equal(canvas.width, 360);
        assert.equal(calls.filter(([method]) => method === 'arc').length, 3);
        assert.equal(calls.filter(([method]) => method === 'lineTo').length, 5, 'grid only, no bridge across missing data');
        assert.ok(calls.some(([method, pattern]) => method === 'setLineDash' && pattern.length === 4));
        calls.length = 0;
        drawTrace(canvas, series, { markLast: true });
        assert.ok(calls.some(([method, label]) => method === 'fillText' && label === '4'));
        drawLineChart(canvas, [], 'en');
        drawTrace(canvas, [], { geographic: true });
    } finally {
        delete globalThis.window;
        delete globalThis.getComputedStyle;
    }
});
