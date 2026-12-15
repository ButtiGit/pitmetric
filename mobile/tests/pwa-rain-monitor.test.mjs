import assert from 'node:assert/strict';
import test from 'node:test';
import { advanceRainMonitor } from '../src/rain-monitor.ts';

const now = Date.parse('2026-12-15T10:00:00Z');
const forecast = (minutes, symbol = 'fair_day', mm = 0, lat = 44.1) => ({
  provider: 'met_norway', latitude: lat, longitude: 7.5,
  captured_at: new Date(now + minutes * 60_000).toISOString(),
  forecast_at: new Date(now + minutes * 60_000).toISOString(),
  symbol_code: symbol, precipitation_next_hour_mm: mm,
});
const tick = (previous, minutes, symbol, mm, lat) => advanceRainMonitor(previous, forecast(minutes, symbol, mm, lat), now + minutes * 60_000);

test('one alert on dry to rain, no repeat for continued rain, rearmed by dry', () => {
  const dry = tick(null, 0);
  assert.equal(dry.alert, false);
  const wet = tick(dry.sample, 5, 'rain', 0.5);
  assert.equal(wet.alert, true);
  const stillWet = tick(wet.sample, 10, 'rain', 1);
  assert.equal(stillWet.alert, false);
  const dryAgain = tick(stillWet.sample, 15);
  assert.equal(dryAgain.alert, false);
  assert.equal(tick(dryAgain.sample, 20, 'cloudy', 0.3).alert, true);
});

test('first wet reading, changed location and long observation gap never trigger an alert', () => {
  const dry = tick(null, 0);
  assert.equal(tick(null, 5, 'rain', 1).alert, false);
  assert.equal(tick(dry.sample, 5, 'rain', 1, 45).alert, false);
  assert.equal(tick(dry.sample, 60, 'rain', 1).alert, false);
});

test('stale, duplicate, unknown and frozen forecasts do not produce alerts', () => {
  const dry = tick(null, 0);
  assert.equal(advanceRainMonitor(dry.sample, forecast(5, 'rain', 1), now + 60 * 60_000).alert, false);
  assert.equal(tick(dry.sample, 0, 'rain', 1).alert, false);
  assert.equal(tick(dry.sample, 5, 'sleet', 1).sample, null);
  const unknown = tick(dry.sample, 5, 'unknown', null);
  assert.equal(unknown.sample, null);
  assert.equal(tick(unknown.sample, 10, 'rain', 1).alert, false);
});
