const pageFeatures = [
    { selector: '#pitmetric-demo, [data-demo-count]', load: () => import('./pitmetric-demo.js'), initialize: 'initializeDemo' },
    { selector: '[data-pm-championship-import]', load: () => import('./championship-import.js'), initialize: 'initializeChampionshipImports' },
    { selector: '[data-pm-weather-gps], pm-weather-radar', load: () => import('./session-weather.js'), initialize: 'initializeSessionWeather' },
    { selector: '[data-pm-circuit-gps]', load: () => import('./circuit-geolocation.js'), initialize: 'initializeCircuitGeolocation' },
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
