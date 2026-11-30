import test from 'node:test';
import assert from 'node:assert/strict';
import { predictorFrames, sampleRadius, samplePixels, predictRain, forecastMinutes } from '../src/rain-arrival.mjs';

const now = 1800000000;
const past = (wet, age = 600) => ({ kind: 'past', time: now - age, wet });
const future = (minutes, wet) => ({ kind: 'nowcast', time: now + minutes * 60, wet });

test('predictor uses fresh observation and future frames up to one hour', () => {
    assert.deepEqual(predictorFrames([past(false, 1300), future(10,true)], now), []);
    const recent = past(false);
    assert.deepEqual(predictorFrames([past(true,1200), recent, future(10,false), future(60,true), future(70,true)],now),[recent,future(10,false),future(60,true)]);
});

test('first wet future frame gives an interval, not false precision', () => {
    assert.deepEqual(predictRain([past(false),future(10,false),future(20,true)],now),{state:'approaching',from:now+600,to:now+1200,observedAt:now-600});
    assert.deepEqual(forecastMinutes(now+600,now+1200,now),[10,20]);
    assert.deepEqual(predictRain([past(false),future(10,true)],now),{state:'approaching',from:now,to:now+600,observedAt:now-600});
});

test('recent wet observation and dry forecast stay distinct', () => {
    assert.deepEqual(predictRain([past(true),future(10,false)],now),{state:'detected',observedAt:now-600});
    assert.deepEqual(predictRain([past(false),future(10,false),future(20,false)],now),{state:'not_detected',until:now+1200,observedAt:now-600});
});

test('missing, stale and gapped frames cannot manufacture a forecast', () => {
    for (const samples of [[],[past(null),future(10,true)],[past(false,1300),future(10,true)],[past(false),future(10,null),future(20,true)],[past(false),future(20,true)],[past(false)]]) {
        assert.deepEqual(predictRain(samples,now),{state:'unavailable'});
    }
    assert.equal(predictRain([past(false),future(10,false),future(20,null),future(30,true)],now).until,now+600);
});

test('coverage mask distinguishes missing data from empty precipitation', () => {
    const rgba = new Uint8ClampedArray(256*256*4);
    const coverage = new Uint8ClampedArray(rgba.length);
    assert.equal(samplePixels(rgba,coverage,8),null);
    coverage.fill(255);
    assert.deepEqual(samplePixels(rgba,coverage,8),{wet:false,fraction:0});
    rgba.fill(128);
    assert.deepEqual(samplePixels(rgba,coverage,8),{wet:true,fraction:1});
    assert.equal(samplePixels(rgba,coverage,0),null);
    assert.ok(sampleRadius(44)>sampleRadius(0));
});
