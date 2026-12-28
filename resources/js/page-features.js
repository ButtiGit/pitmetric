const pageFeatures = [
    { selector: '[data-pm-design-system]', load: () => import('./design-system.js'), initialize: 'initializeDesignSystem' },
    { selector: '#pitmetric-demo, [data-demo-count]', load: () => import('./pitmetric-demo.js'), initialize: 'initializeDemo' },
    { selector: '[data-pm-championship-import]', load: () => import('./championship-import.js'), initialize: 'initializeChampionshipImports' },
    { selector: '[data-pm-weather-gps], pm-weather-radar', load: () => import('./session-weather.js'), initialize: 'initializeSessionWeather' },
    { selector: '[data-pm-circuit-gps]', load: () => import('./circuit-geolocation.js'), initialize: 'initializeCircuitGeolocation' },
    { selector: '[data-pm-telemetry-charts]', load: () => import('./telemetry-comparison.js'), initialize: 'initializeTelemetryComparison', chart: true },
    { selector: '[data-f1-dashboard]', load: () => import('./f1-live.js'), initialize: 'initializeF1Live', chart: true },
    { selector: '[data-in-pista]', load: () => import('./in-pista.js'), initialize: 'initializeInPista' },
];

export async function loadPageFeatures(root = document, features = pageFeatures) {
    await Promise.all(features.filter(feature => root.querySelector(feature.selector)).map(async feature => {
        try {
            const module = await feature.load();
            // The navigation may have changed before a chunk arrived.
            if (root.querySelector(feature.selector)) module[feature.initialize]();
        } catch (error) {
            if (feature.initialize === 'initializeChampionshipImports') {
                for (const element of root.querySelectorAll(feature.selector)) {
                    const notice = element.querySelector('[data-import-error]');
                    if (notice) {
                        notice.textContent = element.dataset.importLoadError;
                        notice.hidden = false;
                    }
                }
            }
            if (feature.chart) {
                const notice = root.querySelector(feature.selector)?.querySelector('[data-chart-load-state]');
                if (notice) notice.textContent = notice.dataset.chartError;
            }
            console.error('Unable to initialize PitMetric page feature:', feature.initialize, error);
        }
    }));
}

if (typeof document !== 'undefined') {
    const initialize = () => { void loadPageFeatures(); };
    document.addEventListener('livewire:navigated', initialize);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, { once: true });
    } else {
        initialize();
    }
}
