import { comparisonAxis, finiteNumber, prepareSeries, drawLineChart, drawTrace, renderSeriesSummary, observeChartLayout } from './telemetry-charts.js';

const channelLabels = {
    speed_kmh: ['Velocità', 'Speed', 'km/h'],
    rpm: ['Regime motore', 'Engine speed', 'RPM'],
    throttle: ['Acceleratore', 'Throttle', ''],
    brake: ['Freno', 'Brake', ''],
    steering: ['Sterzo', 'Steering', ''],
    gear: ['Marcia', 'Gear', ''],
    lateral_g: ['Accelerazione laterale', 'Lateral acceleration', 'g'],
    longitudinal_g: ['Accelerazione longitudinale', 'Longitudinal acceleration', 'g'],
    vertical_g: ['Accelerazione verticale', 'Vertical acceleration', 'g'],
};

export function initializeTelemetryComparison() {
    const root = document.querySelector('[data-pm-telemetry-charts]');
    if (!root || root.dataset.telemetryInitialized) return;
    const { series: datasets, channels: channelNames } = JSON.parse(document.getElementById('telemetry-chart-data').textContent);
    root.dataset.telemetryInitialized = 'true';
    const locale = root.dataset.locale === 'it' ? 'it' : 'en';
    const it = locale === 'it';
    const $ = id => root.querySelector('#' + id);
    const chartRoot = $('telemetry-charts');
    const preferred = ['speed_kmh', 'rpm', 'throttle', 'brake', 'lateral_g', 'longitudinal_g'];
    const selected = new Set(preferred.filter(name => channelNames.includes(name)).slice(0, 4));
    if (!selected.size && channelNames.length) selected.add(channelNames[0]);
    const axis = comparisonAxis(datasets);
    const axisLabel = axis.key === 'distance' ? (it ? 'Distanza' : 'Distance') : (it ? 'Tempo trascorso' : 'Elapsed time');
    const noData = it ? 'Nessun campione disponibile' : 'No samples available';
    const countLabel = count => it ? count + (count === 1 ? ' campione' : ' campioni') : count + (count === 1 ? ' sample' : ' samples');
    const labels = channel => channelLabels[channel] ?? [channel.replaceAll('_', ' '), channel.replaceAll('_', ' '), ''];
    const titleFor = channel => {
        const [italian, english, unit] = labels(channel);
        return (it ? italian : english) + (unit ? ' (' + unit + ')' : '');
    };
    const xValue = point => {
        const value = finiteNumber(point[axis.key]);
        return value === null ? null : value / axis.scale;
    };
    const plots = new Map();
    const trace = prepareSeries(datasets, point => point.lon, point => point.lat);
    const map = $('telemetry-map');
    const mapCaption = $('telemetry-map-caption');
    if (!trace.some(item => item.count)) {
        mapCaption.textContent = it ? 'Nessun dato GPS disponibile.' : 'No GPS data available.';
        map.parentElement.hidden = true;
    }
    renderSeriesSummary($('telemetry-map-series'), trace, { locale, noData, countLabel, showRange: false });

    function renderControls() {
        const controls = $('telemetry-channel-controls');
        for (const channel of channelNames) {
            const label = document.createElement('label');
            label.className = 'flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-pm-border bg-pm-subtle px-3 py-2 text-xs font-bold text-pm-text-secondary';
            const input = document.createElement('input');
            input.type = 'checkbox';
            input.checked = selected.has(channel);
            input.addEventListener('change', () => {
                if (input.checked) selected.add(channel); else selected.delete(channel);
                renderCharts();
            });
            label.append(input, document.createTextNode(titleFor(channel)));
            controls.append(label);
        }
    }

    function renderCharts() {
        chartRoot.replaceChildren();
        plots.clear();
        let index = 0;
        for (const channel of selected) {
            const id = 'telemetry-chart-' + index++;
            const figure = document.createElement('figure');
            figure.className = 'min-w-0 rounded-xl border border-pm-border bg-pm-page p-3';
            const title = document.createElement('h3');
            title.className = 'text-sm font-bold text-pm-text';
            title.textContent = titleFor(channel);
            title.id = id + '-title';
            const caption = document.createElement('p');
            caption.id = id + '-caption';
            caption.className = 'mt-1 text-xs text-pm-text-secondary';
            const series = prepareSeries(datasets, xValue, point => channel === 'speed_kmh' ? point.speed_kmh : point.channels?.[channel], { monotonic: true });
            const hasData = series.some(item => item.count);
            caption.textContent = hasData ? axisLabel + ' (' + axis.unit + ')' : noData;
            const canvas = document.createElement('canvas');
            canvas.className = 'pm-telemetry-canvas mt-3 h-[230px]';
            canvas.setAttribute('role', 'img');
            canvas.setAttribute('aria-labelledby', title.id);
            canvas.setAttribute('aria-describedby', caption.id + ' ' + id + '-series');
            canvas.hidden = !hasData;
            const list = document.createElement('ul');
            list.id = id + '-series';
            list.className = 'pm-telemetry-legend';
            renderSeriesSummary(list, series, { locale, noData, countLabel, unit: labels(channel)[2] });
            figure.append(title, caption, canvas, list);
            chartRoot.append(figure);
            plots.set(canvas, series);
        }
        if (!selected.size) {
            const message = document.createElement('p');
            message.className = 'text-sm text-pm-text-secondary';
            message.textContent = it ? 'Seleziona almeno un canale.' : 'Select at least one channel.';
            chartRoot.append(message);
        }
        redraw();
    }

    function redraw() {
        for (const [canvas, series] of plots) drawLineChart(canvas, series, locale);
        drawTrace(map, trace, { geographic: true });
    }

    renderControls();
    renderCharts();
    const stop = observeChartLayout(root, redraw);
    const cleanup = () => {
        stop();
        delete root.dataset.telemetryInitialized;
        document.removeEventListener('livewire:navigating', cleanup);
        window.removeEventListener('pagehide', cleanup);
    };
    document.addEventListener('livewire:navigating', cleanup, { once: true });
    window.addEventListener('pagehide', cleanup, { once: true });
}
