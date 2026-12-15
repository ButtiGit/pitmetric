import type { MobileWeatherSnapshot } from './mobile-weather.ts';

type Condition = 'dry' | 'wet';
export type RainSample = { condition: Condition; latitude: number; longitude: number; capturedAt: number };

const MAX_AGE = 30 * 60 * 1000;
const MAX_GAP = 45 * 60 * 1000;

export function rainSample(snapshot: MobileWeatherSnapshot, now: number): RainSample | null {
  const capturedAt = Date.parse(snapshot.captured_at);
  const forecastAt = Date.parse(snapshot.forecast_at);
  if (!Number.isFinite(capturedAt) || !Number.isFinite(forecastAt) ||
      capturedAt > now + 60_000 || now - capturedAt > MAX_AGE ||
      Math.abs(forecastAt - now) > 90 * 60 * 1000 ||
      !Number.isFinite(snapshot.latitude) || !Number.isFinite(snapshot.longitude)) return null;
  const symbol = snapshot.symbol_code.toLowerCase();
  // Snow, sleet and unknown symbols cannot establish a dry-to-rain transition.
  if (/snow|sleet/.test(symbol)) return null;
  const precipitation = snapshot.precipitation_next_hour_mm;
  const condition = /rain/.test(symbol) || (typeof precipitation === 'number' && precipitation >= 0.2)
    ? 'wet'
    : /^(clearsky|fair|partlycloudy|cloudy|fog)(_|$)/.test(symbol) && typeof precipitation === 'number' && precipitation >= 0 && precipitation < 0.2
      ? 'dry' : null;
  return condition ? { condition, latitude: snapshot.latitude, longitude: snapshot.longitude, capturedAt } : null;
}

function sameLocation(a: RainSample, b: RainSample): boolean {
  const radians = Math.PI / 180;
  const dLat = (b.latitude - a.latitude) * radians;
  const dLon = (b.longitude - a.longitude) * radians;
  const h = Math.sin(dLat / 2) ** 2 + Math.cos(a.latitude * radians) * Math.cos(b.latitude * radians) * Math.sin(dLon / 2) ** 2;
  return 6371 * 2 * Math.asin(Math.sqrt(Math.min(1, h))) <= 1;
}

export function advanceRainMonitor(previous: RainSample | null, snapshot: MobileWeatherSnapshot, now = Date.now()): { sample: RainSample | null; alert: boolean } {
  const next = rainSample(snapshot, now);
  if (!next) return { sample: null, alert: false };
  if (!previous || !sameLocation(previous, next) || next.capturedAt - previous.capturedAt > MAX_GAP) {
    return { sample: next, alert: false };
  }
  if (next.capturedAt <= previous.capturedAt) return { sample: previous, alert: false };
  return { sample: next, alert: previous.condition === 'dry' && next.condition === 'wet' };
}
