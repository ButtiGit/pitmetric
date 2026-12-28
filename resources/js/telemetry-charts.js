const linePatterns = [[], [8, 4], [2, 4], [8, 3, 2, 3]];

export function finiteNumber(value) {
    if (typeof value !== 'number' && (typeof value !== 'string' || value.trim() === '')) return null;
    const number = Number(value);
    return Number.isFinite(number) ? number : null;
}

// A comparison must use the same physical quantity for every recording.
export function comparisonAxis(datasets) {
    const populated = datasets.filter(dataset => dataset.points.length);
    return populated.length && populated.every(dataset => dataset.points.some(point => finiteNumber(point.distance) !== null))
        ? { key: 'distance', unit: 'm', scale: 1 }
        : { key: 'time', unit: 's', scale: 1000 };
}

export function prepareSeries(datasets, xValue, yValue, { monotonic = false } = {}) {
    return datasets.map((dataset, index) => {
        const segments = [];
        let segment = [], count = 0, minX = Infinity, maxX = -Infinity, minY = Infinity, maxY = -Infinity;
        const finish = () => {
            if (segment.length) segments.push(segment);
            segment = [];
        };
        for (const point of dataset.points) {
            const x = finiteNumber(xValue(point)), y = finiteNumber(yValue(point));
            if (x === null || y === null) {
                finish();
                continue;
            }
            if (monotonic && segment.length && x < segment.at(-1).x) finish();
            segment.push({ x, y });
            count++;
            minX = Math.min(minX, x); maxX = Math.max(maxX, x);
            minY = Math.min(minY, y); maxY = Math.max(maxY, y);
        }
        finish();
        return {
            label: dataset.label, slot: dataset.slot ?? index, segments, count,
            minX: count ? minX : null, maxX: count ? maxX : null,
            minY: count ? minY : null, maxY: count ? maxY : null,
        };
    });
}

function bounds(series) {
    const populated = series.filter(item => item.count);
    if (!populated.length) return null;
    return {
        minX: Math.min(...populated.map(item => item.minX)), maxX: Math.max(...populated.map(item => item.maxX)),
        minY: Math.min(...populated.map(item => item.minY)), maxY: Math.max(...populated.map(item => item.maxY)),
    };
}

function expanded(min, max) {
    if (min !== max) return [min, max];
    const padding = Math.max(0.5, Math.abs(min) * 0.02);
    return [min - padding, max + padding];
}

export function chartTheme(element) {
    const styles = getComputedStyle(element);
    const color = name => styles.getPropertyValue(name).trim();
    return {
        background: color('--pm-page'),
        grid: color('--pm-border-strong'),
        text: color('--pm-text-secondary'),
        series: [1, 2, 3, 4].map(number => color(`--pm-chart-series-${number}`)),
    };
}

function canvasContext(canvas) {
    const width = canvas.clientWidth, height = canvas.clientHeight;
    if (width < 1 || height < 1) return null;
    const ratio = Math.min(window.devicePixelRatio || 1, 2);
    canvas.width = Math.max(1, Math.round(width * ratio));
    canvas.height = Math.max(1, Math.round(height * ratio));
    const ctx = canvas.getContext('2d');
    if (!ctx) return null;
    ctx.setTransform(canvas.width / width, 0, 0, canvas.height / height, 0, 0);
    const theme = chartTheme(canvas);
    ctx.fillStyle = theme.background;
    ctx.fillRect(0, 0, width, height);
    ctx.font = '12px system-ui, sans-serif';
    return { ctx, width, height, theme };
}

function drawSegments(ctx, item, theme, xPos, yPos, { markLast = false } = {}) {
    const slot = item.slot % linePatterns.length;
    ctx.strokeStyle = ctx.fillStyle = theme.series[slot];
    ctx.lineWidth = 2;
    ctx.setLineDash(linePatterns[slot]);
    for (const segment of item.segments) {
        ctx.beginPath();
        segment.forEach((point, index) => {
            const x = xPos(point.x), y = yPos(point.y);
            if (index) ctx.lineTo(x, y); else ctx.moveTo(x, y);
        });
        if (segment.length > 1) ctx.stroke();
        else {
            const point = segment[0];
            ctx.beginPath();
            ctx.arc(xPos(point.x), yPos(point.y), 3, 0, Math.PI * 2);
            ctx.fill();
        }
    }
    ctx.setLineDash([]);
    if (markLast && item.count) {
        const last = item.segments.at(-1).at(-1);
        ctx.beginPath();
        const x = xPos(last.x), y = yPos(last.y);
        ctx.arc(x, y, 9, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = theme.background;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.font = 'bold 12px system-ui, sans-serif';
        ctx.fillText(String(slot + 1), x, y);
    }
}

function tickFormatter(locale, span, intervals) {
    const step = span / intervals;
    const decimals = Math.min(6, Math.max(0, Math.ceil(-Math.log10(step)) + 1));
    return new Intl.NumberFormat(locale, { maximumFractionDigits: decimals, notation: 'standard' });
}

export function drawLineChart(canvas, series, locale) {
    const surface = canvasContext(canvas), domain = bounds(series);
    if (!surface || !domain) return;
    const { ctx, width, height, theme } = surface;
    const [minX, maxX] = expanded(domain.minX, domain.maxX);
    const [minY, maxY] = expanded(domain.minY, domain.maxY);
    const intervals = width < 360 ? 2 : 4;
    const xFormat = tickFormatter(locale, maxX - minX, intervals);
    const yFormat = tickFormatter(locale, maxY - minY, 4);
    const ticksY = Array.from({ length: 5 }, (_, i) => minY + (maxY - minY) * i / 4);
    const left = Math.min(width * 0.4, Math.max(38, ...ticksY.map(value => ctx.measureText(yFormat.format(value)).width + 14)));
    const right = 10, top = 14, bottom = 32;
    const usableW = Math.max(1, width - left - right), usableH = Math.max(1, height - top - bottom);
    const xPos = x => left + (x - minX) / (maxX - minX) * usableW;
    const yPos = y => top + (maxY - y) / (maxY - minY) * usableH;

    ctx.strokeStyle = theme.grid;
    ctx.fillStyle = theme.text;
    ctx.lineWidth = 1;
    ctx.textAlign = 'right';
    ctx.textBaseline = 'middle';
    for (const value of ticksY) {
        const y = yPos(value);
        ctx.beginPath(); ctx.moveTo(left, y); ctx.lineTo(width - right, y); ctx.stroke();
        ctx.fillText(yFormat.format(value), left - 6, y, left - 8);
    }

    ctx.textBaseline = 'top';
    for (let i = 0; i <= intervals; i++) {
        const value = minX + (maxX - minX) * i / intervals;
        ctx.textAlign = i === 0 ? 'left' : i === intervals ? 'right' : 'center';
        ctx.fillText(xFormat.format(value), xPos(value), height - bottom + 8, usableW / intervals / 1.5);
    }
    for (const item of series) drawSegments(ctx, item, theme, xPos, yPos);
}

export function drawTrace(canvas, series, { geographic = false, markLast = false } = {}) {
    const surface = canvasContext(canvas), domain = bounds(series);
    if (!surface || !domain) return;
    const { ctx, width, height, theme } = surface;
    // Local GPS traces use the same scale on both axes, correcting longitude for latitude.
    const longitudeScale = geographic ? Math.max(0.001, Math.cos((domain.minY + domain.maxY) / 2 * Math.PI / 180)) : 1;
    const spanX = (domain.maxX - domain.minX) * longitudeScale;
    const spanY = domain.maxY - domain.minY;
    const pad = 14;
    const scale = Math.min(
        spanX > 0 ? Math.max(1, width - pad * 2) / spanX : Infinity,
        spanY > 0 ? Math.max(1, height - pad * 2) / spanY : Infinity,
    );
    const factor = Number.isFinite(scale) ? scale : 1;
    const xPos = x => width / 2 + (x - (domain.minX + domain.maxX) / 2) * longitudeScale * factor;
    const yPos = y => height / 2 - (y - (domain.minY + domain.maxY) / 2) * factor;
    for (const item of series) drawSegments(ctx, item, theme, xPos, yPos, { markLast });
}

export function seriesKey() {
    const key = document.createElement('span');
    key.className = 'pm-telemetry-series-key';
    key.setAttribute('aria-hidden', 'true');
    return key;
}

export function renderSeriesSummary(root, series, { locale, noData, unit = '', showRange = true, countLabel, numbered = false }) {
    const format = new Intl.NumberFormat(locale, { maximumFractionDigits: 3 });
    const suffix = unit ? ' ' + unit : '';
    root.replaceChildren(...series.map(item => {
        const row = document.createElement('li');
        row.dataset.pmTelemetrySeries = String(item.slot % linePatterns.length + 1);
        row.className = 'flex min-w-0 flex-wrap items-baseline gap-x-2 gap-y-1';
        const label = document.createElement('span');
        label.className = 'min-w-0 break-all font-semibold text-pm-text';
        label.textContent = (numbered ? (item.slot + 1) + ' · ' : '') + item.label;
        const summary = document.createElement('span');
        summary.className = 'text-pm-text-secondary';
        summary.textContent = item.count
            ? (showRange ? format.format(item.minY) + ' – ' + format.format(item.maxY) + suffix + ' · ' : '') + countLabel(item.count)
            : noData;
        row.append(seriesKey(), label, summary);
        return row;
    }));
}

export function observeChartLayout(root, redraw) {
    let frame = null;
    let width = root.clientWidth;
    const schedule = () => {
        if (frame !== null) cancelAnimationFrame(frame);
        frame = requestAnimationFrame(() => { frame = null; if (root.isConnected) redraw(); });
    };
    const resize = new ResizeObserver(() => {
        // Only width changes matter; updating legends can itself change the height.
        if (root.clientWidth === width) return;
        width = root.clientWidth;
        schedule();
    });
    resize.observe(root);
    const theme = new MutationObserver(schedule);
    theme.observe(document.documentElement, { attributes: true, attributeFilter: ['class', 'data-pm-sunlight'] });
    return () => {
        resize.disconnect();
        theme.disconnect();
        if (frame !== null) cancelAnimationFrame(frame);
    };
}
