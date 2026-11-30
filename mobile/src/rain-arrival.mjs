// The radar's raw palette is grayscale; transparent pixels are below the
// provider's noise floor or missing. A separate coverage tile is mandatory.
export const PREDICTOR_ZOOM = 9;
export const PREDICTOR_RADIUS_KM = 3;
export const MAX_HORIZON_SECONDS = 3600;
const MAX_GAP = 15 * 60;
const MAX_AGE = 20 * 60;

export function predictorFrames(frames, now) {
    const latest = frames.filter(f => f.kind === 'past' && f.time <= now).at(-1);
    if (!latest || now - latest.time > MAX_AGE) return [];
    return [latest, ...frames.filter(f => f.kind === 'nowcast' && f.time > now && f.time <= now + MAX_HORIZON_SECONDS)];
}

export function sampleRadius(latitude) {
    const widthKm = 40075.016686 * Math.cos(latitude * Math.PI / 180) / 2 ** PREDICTOR_ZOOM;
    return Math.max(4, Math.min(120, Math.ceil(PREDICTOR_RADIUS_KM / widthKm * 256)));
}

export function samplePixels(rgba, coverage, radius) {
    if (rgba?.length !== 256 * 256 * 4 || coverage?.length !== rgba.length) return null;
    if (!Number.isInteger(radius) || radius < 1 || radius > 120) return null;
    let total = 0, covered = 0, wet = 0;
    for (let dy = -radius; dy <= radius; dy++) {
        for (let dx = -radius; dx <= radius; dx++) {
            if (dx * dx + dy * dy > radius * radius) continue;
            total++;
            const i = ((128 + dy) * 256 + 128 + dx) * 4;
            if (coverage[i + 3] < 32 || coverage[i] < 100) continue;
            covered++;
            // Ignore nearly transparent/noise pixels, not a calibrated dBZ threshold.
            if (rgba[i + 3] >= 96 && rgba[i] >= 24) wet++;
        }
    }
    if (!total || covered / total < 0.8) return null;
    return { wet: wet / covered >= 0.10, fraction: wet / covered };
}

// Estimate the first wet forecast interval, not an exact time or probability.
// A broken sequence cannot support a negative forecast or a narrow ETA.
export function predictRain(samples, now) {
    const unavailable = { state: 'unavailable' };
    const recent = samples[0];
    if (!recent || recent.kind !== 'past' || recent.time > now || now - recent.time > MAX_AGE || typeof recent.wet !== 'boolean') return unavailable;
    if (recent.wet) return { state: 'detected', observedAt: recent.time };
    let previous = recent;
    let lastDry = null;
    for (const sample of samples.slice(1)) {
        if (sample.kind !== 'nowcast' || sample.time <= now || sample.time > now + MAX_HORIZON_SECONDS) continue;
        if (sample.time - Math.max(now, previous.time) > MAX_GAP || typeof sample.wet !== 'boolean') break;
        if (sample.wet) {
            return { state: 'approaching', from: Math.max(now, previous.time), to: sample.time, observedAt: recent.time };
        }
        lastDry = sample;
        previous = sample;
    }
    if (lastDry && lastDry.time - now >= 10 * 60) {
        return { state: 'not_detected', until: lastDry.time, observedAt: recent.time };
    }
    return unavailable;
}

export function forecastMinutes(from, to, now) {
    return [Math.max(0, Math.floor((from - now) / 60)), Math.max(1, Math.ceil((to - now) / 60))];
}

async function tilePixels(url, signal) {
    // Use image CORS rather than Capacitor's native fetch patch so canvas stays readable.
    const image = new Image();
    image.crossOrigin = 'anonymous';
    image.referrerPolicy = 'no-referrer';
    await new Promise((resolve, reject) => {
        if (signal.aborted) { reject(new Error('aborted')); return; }
        const finish = (error) => {
            signal.removeEventListener('abort', abort);
            image.onload = null;
            image.onerror = null;
            if (error) { image.removeAttribute('src'); reject(error); }
            else resolve();
        };
        const abort = () => finish(new Error('aborted'));
        signal.addEventListener('abort', abort, { once: true });
        image.onload = () => finish();
        image.onerror = () => finish(new Error('tile unavailable'));
        image.src = url;
    });
    if (image.naturalWidth !== 256 || image.naturalHeight !== 256) throw new Error('unexpected tile size');
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 256;
    const context = canvas.getContext('2d', { willReadFrequently: true });
    if (!context) throw new Error('canvas unavailable');
    context.drawImage(image, 0, 0);
    return context.getImageData(0, 0, 256, 256).data;
}

export async function estimateArrival(frames, coordinates, signal, now = Math.floor(Date.now() / 1000)) {
    const selected = predictorFrames(frames, now);
    if (!selected.length) return { state: 'unavailable' };
    const suffix = '/256/' + PREDICTOR_ZOOM + '/' + coordinates.lat.toFixed(2) + '/' + coordinates.lon.toFixed(2);
    const base = 'https://api.librewxr.net/v2/';
    const coverage = await tilePixels(base + 'coverage/0' + suffix + '/0/0_0.png', signal);
    const radius = sampleRadius(coordinates.lat);
    const samples = [];
    // Stop at the first positive or missing frame; don't download an entire
    // animation just to estimate the arrival. No account data is transmitted.
    for (const frame of selected) {
        if (signal.aborted) throw new Error('aborted');
        try {
            const rgba = await tilePixels(base + 'radar/' + frame.time + suffix + '/255/0_0.png', signal);
            const sample = samplePixels(rgba, coverage, radius);
            samples.push({ ...frame, wet: sample?.wet ?? null });
            if (!sample || sample.wet) break;
        } catch (error) {
            if (signal.aborted) throw error;
            samples.push({ ...frame, wet: null });
            break;
        }
    }
    return predictRain(samples, now);
}
