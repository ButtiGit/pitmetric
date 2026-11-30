import { estimateArrival, forecastMinutes } from './rain-arrival.mjs';

const API = 'https://api.librewxr.net';
const MAX_LAT = 85.05112878;
const EARTH_KM = 40075.016686;

export function radarCoordinates(latitude, longitude) {
    if (latitude == null || longitude == null || String(latitude).trim() === '' || String(longitude).trim() === '') return null;
    const lat = Number(latitude), lon = Number(longitude);
    if (!Number.isFinite(lat) || !Number.isFinite(lon) || Math.abs(lat) > MAX_LAT || Math.abs(lon) > 180) return null;
    return { lat: Math.max(-85.05, Math.min(85.05, Number(lat.toFixed(2)))), lon: Number(lon.toFixed(2)) };
}

export function radarFrames(catalog, now = Date.now() / 1000) {
    const frames = new Map();
    for (const [kind, entries] of [['past', catalog?.radar?.past], ['nowcast', catalog?.radar?.nowcast]]) {
        if (!Array.isArray(entries)) continue;
        for (const entry of entries) {
            const time = entry?.time;
            if (!Number.isSafeInteger(time) || time <= 0 || time < now - 4 * 3600 || time > now + 2 * 3600) continue;
            if (kind === 'past' && time > now + 300) continue;
            if (!frames.has(time)) frames.set(time, { time, kind });
        }
    }
    return [...frames.values()].sort((a, b) => a.time - b.time);
}

export function radarTile(frame, coordinates, zoom) {
    return API + '/v2/radar/' + frame.time + '/256/' + zoom + '/' +
        coordinates.lat.toFixed(2) + '/' + coordinates.lon.toFixed(2) + '/10/1_1.png';
}

export function mapTiles(coordinates, zoom) {
    const n = 2 ** zoom;
    const phi = coordinates.lat * Math.PI / 180;
    const x = (coordinates.lon + 180) / 360 * n;
    const y = (1 - Math.asinh(Math.tan(phi)) / Math.PI) / 2 * n;
    const left = x - 0.5, top = y - 0.5;
    const tiles = [];
    for (let col = Math.floor(left); col < Math.ceil(left + 1); col++) {
        for (let row = Math.floor(top); row < Math.ceil(top + 1); row++) {
            if (row < 0 || row >= n) continue;
            tiles.push({ x: ((col % n) + n) % n, y: row, left: (col - left) * 100, top: (row - top) * 100 });
        }
    }
    return tiles;
}

export function radarWidthKm(coordinates, zoom) {
    return EARTH_KM * Math.cos(coordinates.lat * Math.PI / 180) / (2 ** zoom);
}

const icons = {
    radar: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><path d="M12 12 19 5"/><circle cx="12" cy="12" r="1"/>',
    refresh: '<path d="M20 11a8 8 0 1 0-2 6M20 4v7h-7"/>',
    close: '<path d="m6 6 12 12M18 6 6 18"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    minus: '<path d="M5 12h14"/>',
    center: '<circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/><path d="M12 2v4M12 18v4M2 12h4M18 12h4"/>',
    play: '<path d="m9 5 11 7-11 7Z" fill="currentColor" stroke="none"/>',
    pause: '<path d="M9 5v14M15 5v14" stroke-width="3"/>',
    previous: '<path d="m16 6-7 6 7 6M5 6v12"/>',
    next: '<path d="m8 6 7 6-7 6M19 6v12"/>',
    chevron: '<path d="m9 18 6-6-6-6"/>',
    layers: '<path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5M3 16l9 5 9-5"/>',
    expand: '<path d="M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5"/>',
    collapse: '<path d="M9 4v5H4M20 9h-5V4M15 20v-5h5M4 15h5v5"/>'
};

function glyph(name) {
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + icons[name] + '</svg>';
}

export function timelineState(frames, index) {
    if (!frames.length) return { progress: 0, split: 100, latest: -1, previous: false, next: false };
    const latest = frames.findLastIndex(frame => frame.kind === 'past');
    const end = Math.max(1, frames.length - 1);
    return {
        progress: Math.max(0, Math.min(100, index / end * 100)),
        split: latest < 0 ? 0 : latest / end * 100,
        latest, previous: index > 0, next: index < frames.length - 1
    };
}

const strings = {
    it: {
        title: 'Radar precipitazioni', subtitle: 'Segui le perturbazioni attorno alla pista',
        previous: 'Fotogramma precedente', next: 'Fotogramma successivo', latest: 'Ultimo radar', history: 'Storico', forecast: 'Previsione', opacity: 'Opacità radar', reset: 'Zoom iniziale', expand: 'Espandi mappa', collapse: 'Riduci mappa', radarDetails: 'Informazioni e fonti', selectedLocation: 'Pista / GPS', loadingShort: 'Caricamento…', noFrame: 'Nessun fotogramma', frameCount: 'Fotogramma', viewArea: 'Area visualizzata',
        privacy: 'Aprendo il radar, la posizione approssimata (due decimali) e l’indirizzo IP vengono comunicati ai servizi cartografici e meteo. Non è richiesto un nuovo accesso GPS.',
        open: 'Apri radar', close: 'Chiudi radar', refresh: 'Aggiorna', play: 'Riproduci', pause: 'Pausa',
        offline: 'Radar non disponibile offline. Le previsioni salvate restano consultabili.',
        missing: 'Rileva il meteo o imposta la posizione del circuito per usare il radar.',
        loading: 'Caricamento precipitazioni…', error: 'Radar temporaneamente non disponibile. Riprova.',
        baseError: 'Mappa di base non disponibile. La posizione centrale rimane indicativa.',
        empty: 'Nessun fotogramma recente disponibile.', past: 'Storico / stima', future: 'Previsione nowcast',
        old: 'Dati non recenti: non usare come situazione attuale.', arrows: 'Movimento stimato', range: 'Area indicativa',
        source: 'Dati: LibreWXR, radar regionali e stime satellitari/modelli. Una zona vuota non garantisce assenza di pioggia.',
        disclaimer: 'Le proiezioni sono stime, non misure in pista. Non sostituiscono gli avvisi ufficiali.',
        location: 'Posizione approssimata', timeline: 'Fotogramma radar', zoomIn: 'Ingrandisci', zoomOut: 'Riduci',
        frameError: 'Immagine radar non disponibile. Riprova.', attribution: 'Fonti e licenze',
        predictorTitle: 'Arrivo precipitazioni', predictorLoading: 'Analisi nowcast in corso…', predictorUnknown: 'Stima non disponibile',
        predictorUnknownDetail: 'Copertura, fotogrammi recenti o dati previsionali insufficienti.', predictorDetected: 'Precipitazioni rilevate',
        predictorDetectedDetail: 'L’ultimo fotogramma mostra precipitazioni vicino alla posizione.', predictorApproaching: 'Precipitazioni in arrivo',
        predictorDry: 'Nessun segnale rilevato', predictorDryDetail: 'Nei fotogrammi disponibili fino a', predictorEstimate: 'Intervallo indicativo',
        predictorArea: 'Raggio ~3 km · posizione approssimata', predictorNote: 'Stima sperimentale, non misura in pista né probabilità di pioggia. Può includere neve o grandine. Non garantisce pista asciutta.', predictorObserved: 'Ultimo fotogramma', predictorMinutes: 'min', predictorSource: 'NOWCAST / LIBREWXR', predictorDetectedValue: 'Ultimo radar', predictorDryValue: 'Fino a'
    },
    en: {
        title: 'Precipitation radar', subtitle: 'Track precipitation around your location',
        previous: 'Previous frame', next: 'Next frame', latest: 'Latest radar', history: 'History', forecast: 'Forecast', opacity: 'Radar opacity', reset: 'Reset zoom', expand: 'Expand map', collapse: 'Reduce map', radarDetails: 'Information and sources', selectedLocation: 'Track / GPS', loadingShort: 'Loading…', noFrame: 'No frame', frameCount: 'Frame', viewArea: 'Visible area',
        privacy: 'Opening the radar shares approximate coordinates (two decimals) and your IP address with weather and map providers. No new GPS permission is needed.',
        open: 'Open radar', close: 'Close radar', refresh: 'Refresh', play: 'Play', pause: 'Pause',
        offline: 'Radar is unavailable offline. Saved forecasts remain accessible.',
        missing: 'Capture weather or set a circuit location to use radar.',
        loading: 'Loading precipitation…', error: 'Radar temporarily unavailable. Try again.',
        baseError: 'Base map unavailable. The center location remains approximate.',
        empty: 'No recent frames available.', past: 'History / estimate', future: 'Nowcast forecast',
        old: 'Older data: do not treat as current conditions.', arrows: 'Estimated motion', range: 'Approximate area',
        source: 'Data: LibreWXR, regional radar and satellite/model estimates. An empty area does not guarantee no rain.',
        disclaimer: 'Projections are estimates, not track measurements. Follow official warnings.',
        location: 'Approximate location', timeline: 'Radar frame', zoomIn: 'Zoom in', zoomOut: 'Zoom out',
        frameError: 'Radar image unavailable. Try again.', attribution: 'Sources and licenses',
        predictorTitle: 'Precipitation arrival', predictorLoading: 'Analysing nowcast…', predictorUnknown: 'Estimate unavailable',
        predictorUnknownDetail: 'Coverage, recent frames or forecast data are insufficient.', predictorDetected: 'Precipitation detected',
        predictorDetectedDetail: 'The latest frame shows precipitation near this location.', predictorApproaching: 'Precipitation approaching',
        predictorDry: 'No signal detected', predictorDryDetail: 'In available forecast frames until', predictorEstimate: 'Estimated interval',
        predictorArea: '~3 km radius · approximate location', predictorNote: 'Experimental estimate, not an on-track measurement or rain probability. May include snow or hail. Does not guarantee a dry track.', predictorObserved: 'Latest frame', predictorMinutes: 'min', predictorSource: 'NOWCAST / LIBREWXR', predictorDetectedValue: 'Latest radar', predictorDryValue: 'Until'
    }
};

if (typeof customElements !== 'undefined' && !customElements.get('pm-weather-radar')) {
    class WeatherRadar extends HTMLElement {
        static observedAttributes = ['latitude', 'longitude', 'offline', 'locale'];

        constructor() {
            super();
            this.attachShadow({ mode: 'open' });
            this.zoom = 8;
            this.frames = [];
            this.index = 0;
            this.requestId = 0;
            this.imageId = 0;
            this.opened = false;
            this.playing = false;
            this.networkChanged = () => this.render();
        }

        connectedCallback() {
            this.render();
            window.addEventListener('online', this.networkChanged);
            window.addEventListener('offline', this.networkChanged);
        }

        disconnectedCallback() {
            window.removeEventListener('online', this.networkChanged);
            window.removeEventListener('offline', this.networkChanged);
            this.stop();
        }

        attributeChangedCallback() {
            if (this.isConnected) this.render();
        }

        get coordinates() {
            return radarCoordinates(this.getAttribute('latitude'), this.getAttribute('longitude'));
        }

        get online() {
            return navigator.onLine !== false && this.getAttribute('offline') !== 'true';
        }

        get t() {
            return strings[this.getAttribute('locale') === 'en' ? 'en' : 'it'];
        }

        $(id) {
            return this.shadowRoot.getElementById(id);
        }

        stopPlayback() {
            this.playing = false;
            clearTimeout(this.playTimer);
            this.setPlaying(false);
        }

        setPlaying(playing) {
            this.playing = playing;
            const button = this.$('play');
            if (!button) return;
            button.innerHTML = glyph(playing ? 'pause' : 'play');
            button.setAttribute('aria-label', playing ? this.t.pause : this.t.play);
            button.title = playing ? this.t.pause : this.t.play;
            button.setAttribute('aria-pressed', String(playing));
        }

        stop() {
            this.stopPlayback();
            this.opened = false;
            this.requestId++;
            this.imageId++;
            this.abort?.abort();
            this.predictorAbort?.abort();
            clearTimeout(this.pollTimer);
            this.frames = [];
        }

        render() {
            this.stop();
            const t = this.t;
            const canOpen = this.online && this.coordinates;
            this.shadowRoot.innerHTML = `<style>
                :host{display:block;color:#edf4fb;font:inherit;margin:1rem 0;min-width:0;container-type:inline-size}
                *,*::before,*::after{box-sizing:border-box}
                [hidden]{display:none!important}
                .card{background:#101a27;border:1px solid #35495c;border-radius:22px;overflow:hidden;box-shadow:0 10px 24px #08142122}
                .header{padding:18px 18px 14px;display:flex;align-items:center;gap:12px}
                .heading-icon{display:grid;place-items:center;flex:none;width:46px;height:46px;border-radius:15px;background:#233a53;color:#99d0ff}
                .heading-icon svg{width:26px;height:26px}
                .heading-copy{flex:1;min-width:0}
                .eyebrow{font-size:10px;font-weight:800;letter-spacing:.13em;color:#9ebbd6;line-height:1.4;margin-bottom:4px}
                h2{font-size:1.18rem;line-height:1.18;margin:0;color:#fff;letter-spacing:-.025em}
                p{font-size:.77rem;line-height:1.5;margin:6px 0;color:#bfcedd}
                .heading-copy p{margin:4px 0 0}
                .tag{font-size:.65rem;color:#91cbff;font-weight:800;letter-spacing:.07em}
                button{font:inherit;font-size:.81rem;font-weight:750;min-height:44px;background:#223447;color:#eff6fc;border:1px solid #3c5269;border-radius:12px;padding:8px 12px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:7px;line-height:1.2;touch-action:manipulation;-webkit-tap-highlight-color:transparent;transition:background .15s,border-color .15s,transform .15s}
                button svg{width:20px;height:20px;flex:none}
                button:disabled{opacity:.42;cursor:default}
                button:not(:disabled):active{transform:translateY(1px);background:#37516b}
                @media(hover:hover){button:not(:disabled):hover{background:#304960;border-color:#7896b3}}
                button:focus-visible,input:focus-visible,a:focus-visible,summary:focus-visible{outline:2px solid #a4d5ff;outline-offset:3px}
                .icon-btn{width:44px;min-width:44px;height:44px;padding:0}
                .intro{padding:0 18px 18px}
                .intro p{margin:0 0 12px}
                #open{width:100%;justify-content:flex-start;background:#e6f2ff;color:#16344f;border-color:#e6f2ff;min-height:50px;padding:12px 14px}
                #open:not(:disabled):hover{background:#c9e6ff;color:#16344f}
                #open svg:last-child{margin-left:auto}
                #panel{padding:0 12px 12px}
                .workspace{display:grid;grid-template-columns:minmax(0,1fr);gap:12px}
                .map-module{min-width:0;background:#172536;border:1px solid #33495f;border-radius:16px;overflow:hidden}
                .map-toolbar{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:9px 10px;flex-wrap:wrap}
                .map-toolbar .tag{display:inline-flex;align-items:center;gap:6px}
                .map-toolbar .tag::before{content:'';width:7px;height:7px;border-radius:50%;background:#83b9eb}
                .map-tools{display:flex;gap:6px;margin-left:auto}
                .map-tools button{border-color:transparent;background:#263a50}
                .map{position:relative;overflow:hidden;isolation:isolate;aspect-ratio:1;max-width:760px;margin:0 auto;background:#c9d4db}
                #base,#radar{position:absolute;inset:0;width:100%;height:100%;pointer-events:none}
                #base img{position:absolute;width:100%;height:100%;max-width:none;display:block}
                #radar{object-fit:fill;opacity:var(--radar-opacity,.82)}
                #radar:not([src]){visibility:hidden}
                .map-hud{position:absolute;inset:10px 10px auto;display:flex;align-items:flex-start;justify-content:space-between;gap:6px;pointer-events:none}
                .hud-label{display:flex;align-items:center;gap:6px;min-height:28px;padding:5px 8px;border-radius:8px;background:#112235ed;color:#f5f8ff;font-size:.68rem;font-weight:750;box-shadow:0 2px 6px #0003}
                .hud-label svg{width:15px;height:15px;flex:none}
                .north{font-size:.7rem;line-height:1;display:grid;justify-items:center;gap:4px}
                .north::after{content:'';border-left:4px solid transparent;border-right:4px solid transparent;border-bottom:9px solid #f5f8ff}
                .marker{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);width:15px;height:15px;border-radius:50%;background:#d70b05;border:3px solid white;box-shadow:0 0 0 2px #17283e;pointer-events:none}
                .marker::before,.marker::after{content:'';position:absolute;inset:-13px;border:1px solid #122a46aa;border-radius:50%}
                .marker::after{inset:-23px;border-color:#fff9}
                .map-buttons{position:absolute;right:10px;top:56px;display:grid;gap:5px}
                .map-buttons button{color:#152e47;background:#fff;border:1px solid #d5e0e9;box-shadow:0 2px 7px #12223535}
                .map-buttons button:not(:disabled):active,.map-buttons button:not(:disabled):hover{background:#dcecff;color:#152e47}
                .map-buttons button:disabled{opacity:.68}
                .scale{position:absolute;bottom:22px;left:10px;background:#122335ed;color:white;border-radius:7px;padding:5px 8px;font-size:.68rem;font-weight:650}
                .map-credit{position:absolute;bottom:0;right:0;background:#ffffffec;padding:3px 5px;color:#213b50;font-size:10px}
                .map-credit a{color:inherit}
                .frame-panel{padding:12px}
                .frame-header{display:flex;align-items:center;justify-content:space-between;gap:6px;flex-wrap:wrap}
                .frame-kind{display:inline-flex;align-items:center;gap:6px;font-size:.67rem;font-weight:800;color:#b9daf6}
                .frame-kind::before{content:'';width:7px;height:7px;border-radius:50%;background:#8ac7ff}
                #frame[data-kind=nowcast]{color:#ffcf80}
                #frame[data-kind=nowcast]::before{background:#ffcf80}
                #stamp{font-size:.76rem;color:#fff;font-weight:700;font-variant-numeric:tabular-nums}
                .timeline-wrap{padding-top:10px}
                .timeline{appearance:none;-webkit-appearance:none;display:block;width:100%;height:30px;margin:0;cursor:pointer;background:transparent;--split:100%;--progress:0%}
                .timeline:disabled{opacity:.55;cursor:default}
                .timeline::-webkit-slider-runnable-track{height:6px;border-radius:5px;background:linear-gradient(to right,#78b8f2 0 var(--split),#d6a35c var(--split) 100%)}
                .timeline::-moz-range-track{height:6px;border-radius:5px;background:linear-gradient(to right,#78b8f2 0 var(--split),#d6a35c var(--split) 100%)}
                .timeline::-webkit-slider-thumb{-webkit-appearance:none;width:20px;height:20px;background:#fff;border:3px solid #183652;border-radius:50%;margin-top:-7px;box-shadow:0 0 0 1px #fff}
                .timeline::-moz-range-thumb{width:16px;height:16px;background:#fff;border:3px solid #183652;border-radius:50%;box-shadow:0 0 0 1px #fff}
                .timeline-labels{display:flex;justify-content:space-between;gap:8px;font-size:.65rem;color:#b7c8da;min-height:1em}
                .timeline-labels span:last-child{text-align:right}
                .playback{display:grid;grid-template-columns:44px 52px 44px minmax(0,1fr);gap:6px;align-items:center;margin-top:12px}
                #play{width:52px;min-height:48px;background:#dceeff;border-color:#dceeff;color:#173b5b}
                #play:not(:disabled):hover{background:#b9dfff;color:#173b5b}
                #latest{min-width:0;padding:8px;font-size:.71rem}
                #latest[aria-pressed=true]{border-color:#83b9eb;background:#253f5a;color:#cae7ff}
                .opacity-control{display:flex;align-items:center;gap:9px;margin-top:13px;border-top:1px solid #35485a;padding-top:10px;color:#c5d6e5;font-size:.71rem}
                .opacity-control svg{width:17px;height:17px;flex:none}
                .opacity-control input{min-width:36px;width:100%;flex:1;accent-color:#83b9eb;min-height:32px}
                .opacity-control output{min-width:34px;text-align:right;font-weight:700;font-variant-numeric:tabular-nums}
                .map-status{padding:0 12px 9px;color:#ffda9d;font-size:.73rem}
                .map-status:empty{display:none}
                .predictor{margin:0;padding:16px;border:1px solid #3b5065;border-radius:16px;background:linear-gradient(135deg,#203246,#152230);overflow:hidden;min-width:0}
                .predictor[data-state=approaching],.predictor[data-state=detected]{border-color:#b78449;background:linear-gradient(135deg,#433326,#202938)}
                .predictor[data-state=not_detected]{border-color:#467469}
                .predictor-head{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
                .predictor-kicker{font-size:.65rem;letter-spacing:.1em;font-weight:800;color:#9bbbd8}
                .predictor h3{margin:5px 0 0;font-size:.95rem;color:#fff;line-height:1.35}
                .predictor-value{display:block;color:#e3effb;font-size:clamp(1.45rem,6vw,2.2rem);font-weight:750;line-height:1.15;letter-spacing:-.045em;margin:12px 0 4px;overflow-wrap:anywhere;font-variant-numeric:tabular-nums}
                .predictor[data-state=approaching] .predictor-value,.predictor[data-state=detected] .predictor-value{color:#ffd18d}
                .predictor-caption{font-size:.75rem;font-weight:700;color:#e2eaf2}
                .predictor-meta{display:flex;flex-wrap:wrap;gap:6px 12px;border-top:1px solid #ffffff20;margin-top:12px;padding-top:10px;font-size:.7rem;color:#c2d1e0}
                .predictor-note{font-size:.69rem;color:#afbfce;margin:10px 0 0}
                .predictor-icon{width:36px;height:36px;flex:none;color:#a9c8e8;background:#ffffff0b;border-radius:12px;padding:8px}
                .details{margin-top:12px;padding:0 5px;color:#b8c8d9}
                .details summary{display:flex;align-items:center;gap:6px;min-height:44px;cursor:pointer;font-size:.75rem;font-weight:700}
                .details summary svg{width:16px;height:16px;margin-left:auto}
                .details[open] summary svg{transform:rotate(90deg)}
                .details p{font-size:.7rem}
                a{color:#a5d6ff;text-decoration:underline}
                .map-module[data-expanded=true] .map{max-width:none}
                @container (max-width:679px){.map-module[data-expanded=true]{margin-inline:-12px;border-radius:0;border-left:0;border-right:0}}
                @container (min-width:680px){.workspace{grid-template-columns:minmax(0,1.7fr) minmax(0,1fr);align-items:start}.map-module[data-expanded=true]{grid-column:1/-1}.map-module[data-expanded=true]+.predictor{grid-column:1/-1}.header{padding:20px}.frame-panel{padding:15px}}
                @container (max-width:340px){.header{padding:13px 12px;gap:8px}.heading-icon{width:38px;height:38px}.heading-icon svg{width:22px;height:22px}#panel{padding:0 8px 8px}.frame-panel{padding:10px}.playback{grid-template-columns:44px 48px 44px minmax(0,1fr);gap:4px}#play{width:48px}.predictor{padding:12px}.opacity-control{gap:5px}}
                @media(prefers-reduced-motion:reduce){button{transition:none}}
            </style>
            <section class="card" aria-label="${t.title}">
                <header class="header">
                    <div class="heading-icon">${glyph('radar')}</div>
                    <div class="heading-copy"><div class="eyebrow">TRACKSIDE / WEATHER</div><h2>${t.title}</h2><p>${t.subtitle}</p></div>
                    <button class="icon-btn" id="close" type="button" aria-label="${t.close}" title="${t.close}" hidden>${glyph('close')}</button>
                </header>
                <div class="intro" id="intro">
                    <p id="privacy">${!this.online ? t.offline : !this.coordinates ? t.missing : t.privacy}</p>
                    <button id="open" type="button" aria-expanded="false" aria-controls="panel" ${canOpen ? '' : 'disabled'}>${glyph('radar')}<span>${t.open}</span>${glyph('chevron')}</button>
                </div>
                <div id="panel" hidden>
                    <div class="workspace">
                        <section class="map-module" id="mapModule" data-expanded="false">
                            <div class="map-toolbar">
                                <span class="tag">LIBREWXR / RADAR</span>
                                <div class="map-tools">
                                    <button class="icon-btn" id="refresh" type="button" aria-label="${t.refresh}" title="${t.refresh}">${glyph('refresh')}</button>
                                    <button class="icon-btn" id="expand" type="button" aria-label="${t.expand}" title="${t.expand}" aria-pressed="false">${glyph('expand')}</button>
                                </div>
                            </div>
                            <div class="map" id="map" role="group" aria-label="${t.title} · ${t.location}">
                                <div id="base" aria-hidden="true"></div><img id="radar" alt="" referrerpolicy="no-referrer">
                                <div class="map-hud" aria-hidden="true"><span class="hud-label">${glyph('center')}${t.selectedLocation}</span><span class="hud-label north">N</span></div>
                                <span class="marker" aria-hidden="true"></span>
                                <div class="map-buttons">
                                    <button class="icon-btn" id="in" type="button" aria-label="${t.zoomIn}" title="${t.zoomIn}">${glyph('plus')}</button>
                                    <button class="icon-btn" id="out" type="button" aria-label="${t.zoomOut}" title="${t.zoomOut}">${glyph('minus')}</button>
                                    <button class="icon-btn" id="reset" type="button" aria-label="${t.reset}" title="${t.reset}">${glyph('center')}</button>
                                </div>
                                <span class="scale" id="scale"></span>
                                <span class="map-credit">© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a></span>
                            </div>
                            <div class="frame-panel">
                                <div class="frame-header"><span class="frame-kind" id="frame" aria-live="polite">${t.noFrame}</span><span id="stamp"></span></div>
                                <div class="timeline-wrap">
                                    <input class="timeline" id="timeline" type="range" min="0" max="0" value="0" aria-label="${t.timeline}" disabled>
                                    <div class="timeline-labels"><span id="timelineStart"></span><span id="timelineEnd"></span></div>
                                </div>
                                <div class="playback">
                                    <button class="icon-btn" id="previous" type="button" aria-label="${t.previous}" title="${t.previous}" disabled>${glyph('previous')}</button>
                                    <button id="play" type="button" aria-label="${t.play}" title="${t.play}" aria-pressed="false" disabled>${glyph('play')}</button>
                                    <button class="icon-btn" id="next" type="button" aria-label="${t.next}" title="${t.next}" disabled>${glyph('next')}</button>
                                    <button id="latest" type="button" aria-pressed="false" disabled>${t.latest}</button>
                                </div>
                                <label class="opacity-control" for="opacity">${glyph('layers')}<span>${t.opacity}</span><input id="opacity" type="range" min="0" max="100" step="1" value="82"><output id="opacityValue" for="opacity">82%</output></label>
                            </div>
                            <p class="map-status" id="status" role="status" aria-live="polite"></p><p class="map-status" id="baseStatus" role="status"></p>
                        </section>
                        <section class="predictor" id="predictor" data-state="loading" aria-label="${t.predictorTitle}">
                        <div class="predictor-head"><div><div class="predictor-kicker">RAIN ARRIVAL PREDICTOR</div><h3>${t.predictorTitle}</h3></div><svg class="predictor-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><path d="M12 12 19 5M12 3v2M3 12h2M12 19v2M19 12h2"/></svg></div>
                        <div role="status" aria-live="polite" aria-atomic="true"><strong class="predictor-value" id="predictorValue">—</strong><div class="predictor-caption" id="predictorCaption">${t.predictorLoading}</div><p id="predictorDetail"></p></div>
                        <div class="predictor-meta"><span>${t.predictorArea}</span><span id="predictorObserved"></span></div>
                        <p class="predictor-note">${t.predictorNote} · ${t.predictorSource}</p>
                    </section>
                    </div>
                    <details class="details"><summary>${t.radarDetails}${glyph('chevron')}</summary><p>${t.privacy}</p><p>${t.source} <a href="https://github.com/JoshuaKimsey/LibreWXR#data-sources" target="_blank" rel="noopener noreferrer">${t.attribution}</a>.
                        Italia: Dipartimento della Protezione Civile — Presidenza del Consiglio dei Ministri (<a href="https://creativecommons.org/licenses/by-sa/4.0/" target="_blank" rel="noopener noreferrer">CC BY-SA 4.0</a>). NOAA Enterprise Rain Rate (RRQPE); ECMWF IFS / Open-Meteo (CC BY 4.0).</p>
                    <p>${t.disclaimer}</p></details>
                </div>
            </section>`;
            this.$('open').onclick = () => {
                if (!this.online || !this.coordinates) return;
                this.opened = true;
                this.$('open').setAttribute('aria-expanded', 'true');
                this.$('intro').hidden = true;
                this.$('close').hidden = false;
                this.$('panel').hidden = false;
                this.$('close').focus({ preventScroll: true });
                this.zoom = 8;
                this.drawBase();
                void this.refresh();
            };
            this.$('close').onclick = () => { this.render(); this.$('open').focus(); };
            this.$('refresh').onclick = () => { this.stopPlayback(); void this.refresh(); };
            this.$('timeline').oninput = () => this.selectFrame(Number(this.$('timeline').value));
            this.$('play').onclick = () => {
                if (this.playing) { this.stopPlayback(); return; }
                if (this.frames.length < 2) return;
                this.setPlaying(true);
                if (this.index === this.frames.length - 1) this.index = 0;
                this.drawFrame();
            };
            this.$('out').onclick = () => this.changeZoom(-1);
            this.$('in').onclick = () => this.changeZoom(1);
            this.$('reset').onclick = () => this.changeZoom(8 - this.zoom);
            this.$('previous').onclick = () => this.selectFrame(this.index - 1);
            this.$('next').onclick = () => this.selectFrame(this.index + 1);
            this.$('latest').onclick = () => this.selectFrame(timelineState(this.frames, this.index).latest);
            this.$('opacity').oninput = () => {
                const value = Number(this.$('opacity').value);
                this.$('map').style.setProperty('--radar-opacity', String(value / 100));
                this.$('opacityValue').textContent = value + '%';
            };
            this.$('expand').onclick = () => {
                const module = this.$('mapModule');
                const expanded = module.dataset.expanded !== 'true';
                module.dataset.expanded = String(expanded);
                const button = this.$('expand');
                button.innerHTML = glyph(expanded ? 'collapse' : 'expand');
                button.setAttribute('aria-pressed', String(expanded));
                button.setAttribute('aria-label', expanded ? t.collapse : t.expand);
                button.title = expanded ? t.collapse : t.expand;
            };
        }

        selectFrame(index) {
            if (!Number.isInteger(index) || index < 0 || index >= this.frames.length) return;
            this.stopPlayback();
            this.index = index;
            this.drawFrame();
        }

        updateTimeline() {
            const state = timelineState(this.frames, this.index);
            const timeline = this.$('timeline');
            timeline.max = String(Math.max(0, this.frames.length - 1));
            timeline.value = String(this.frames.length ? this.index : 0);
            timeline.disabled = this.frames.length < 2;
            timeline.style.setProperty('--split', state.split + '%');
            this.$('play').disabled = this.frames.length < 2;
            this.$('previous').disabled = !state.previous;
            this.$('next').disabled = !state.next;
            this.$('latest').disabled = state.latest < 0;
            this.$('latest').setAttribute('aria-pressed', String(state.latest >= 0 && this.index === state.latest));
            const format = frame => new Intl.DateTimeFormat(this.getAttribute('locale') === 'en' ? 'en-GB' : 'it-IT', {hour:'2-digit', minute:'2-digit'}).format(new Date(frame.time * 1000));
            this.$('timelineStart').textContent = this.frames.length ? (this.frames[0].kind === 'nowcast' ? this.t.forecast : this.t.history) + ' · ' + format(this.frames[0]) : '';
            const end = this.frames.at(-1);
            this.$('timelineEnd').textContent = end ? (end.kind === 'nowcast' ? this.t.forecast : this.t.latest) + ' · ' + format(end) : '';
        }

        changeZoom(delta) {
            const next = Math.max(6, Math.min(10, this.zoom + delta));
            if (next === this.zoom) return;
            this.stopPlayback();
            this.zoom = next;
            this.drawBase();
            this.drawFrame();
        }

        drawBase() {
            const coordinates = this.coordinates;
            if (!this.opened || !coordinates) return;
            const base = this.$('base');
            base.replaceChildren();
            this.$('baseStatus').textContent = '';
            for (const tile of mapTiles(coordinates, this.zoom)) {
                const image = document.createElement('img');
                image.alt = '';
                image.style.left = tile.left + '%';
                image.style.top = tile.top + '%';
                image.onerror = () => {
                    if (image.isConnected) this.$('baseStatus').textContent = this.t.baseError;
                };
                image.src = 'https://tile.openstreetmap.org/' + this.zoom + '/' + tile.x + '/' + tile.y + '.png';
                base.append(image);
            }
            this.$('scale').textContent = this.t.range + ' ~' + Math.round(radarWidthKm(coordinates, this.zoom)) + ' km';
            this.$('out').disabled = this.zoom <= 6;
            this.$('in').disabled = this.zoom >= 10;
            this.$('reset').disabled = this.zoom === 8;
        }

        async refresh() {
            if (!this.opened || !this.online) return;
            this.abort?.abort();
            this.predictorAbort?.abort();
            this.stopPlayback();
            clearTimeout(this.pollTimer);
            const id = ++this.requestId;
            this.showPrediction({ state: 'loading' });
            const controller = new AbortController();
            this.abort = controller;
            const timeout = setTimeout(() => controller.abort(), 12000);
            this.$('status').textContent = this.t.loading;
            this.$('refresh').disabled = true;
            try {
                const response = await fetch(API + '/public/weather-maps.json', { signal: controller.signal, credentials: 'omit', cache: 'no-cache' });
                if (!response.ok) throw new Error('HTTP ' + response.status);
                const frames = radarFrames(await response.json());
                if (id !== this.requestId || !this.opened) return;
                this.frames = frames;
                if (!frames.length) {
                    this.clearFrames(this.t.empty);
                    return;
                }
                const latest = frames.findLastIndex(frame => frame.kind === 'past');
                this.index = latest < 0 ? 0 : latest;
                this.updateTimeline();
                this.drawFrame();
                void this.updatePrediction(frames, id);
            } catch {
                if (id === this.requestId && this.opened) this.clearFrames(this.t.error);
            } finally {
                clearTimeout(timeout);
                if (id === this.requestId && this.opened) {
                    this.$('refresh').disabled = false;
                    this.pollTimer = setTimeout(() => {
                        if (this.opened && this.online && !this.playing && !document.hidden) void this.refresh();
                        else if (this.opened) this.pollTimer = setTimeout(() => { if (this.opened && this.online) { this.stopPlayback(); void this.refresh(); } }, 300000);
                    }, 300000);
                }
            }
        }

        clearFrames(message) {
            this.stopPlayback();
            this.frames = [];
            this.imageId++;
            this.$('radar').removeAttribute('src');
            this.index = 0;
            this.updateTimeline();
            this.$('frame').removeAttribute('data-kind');
            this.$('frame').textContent = this.t.noFrame;
            this.$('stamp').textContent = '';
            this.$('status').textContent = message;
            this.showPrediction({ state: 'unavailable' });
        }

        async updatePrediction(frames, id) {
            this.predictorAbort?.abort();
            const controller = new AbortController();
            this.predictorAbort = controller;
            const timer = setTimeout(() => controller.abort(), 20000);
            try {
                const estimate = await estimateArrival(frames, this.coordinates, controller.signal);
                if (id === this.requestId && this.opened) this.showPrediction(estimate);
            } catch {
                if (id === this.requestId && this.opened) this.showPrediction({ state: 'unavailable' });
            } finally { clearTimeout(timer); }
        }

        showPrediction(result) {
            const card = this.$('predictor');
            if (!card) return;
            const t = this.t;
            const now = Math.floor(Date.now() / 1000);
            const clock = time => new Intl.DateTimeFormat(this.getAttribute('locale') === 'en' ? 'en-GB' : 'it-IT', {hour:'2-digit', minute:'2-digit'}).format(new Date(time * 1000));
            card.dataset.state = result.state;
            let value = '—', caption = t.predictorUnknown, detail = t.predictorUnknownDetail;
            if (result.state === 'loading') { caption = t.predictorLoading; detail = ''; }
            else if (result.state === 'detected') { value = t.predictorDetectedValue; caption = t.predictorDetected; detail = t.predictorDetectedDetail; }
            else if (result.state === 'approaching') {
                const [from, to] = forecastMinutes(result.from, result.to, now);
                value = from + '–' + to + ' ' + t.predictorMinutes;
                caption = t.predictorApproaching;
                detail = t.predictorEstimate + ' · ' + clock(result.from) + '–' + clock(result.to);
            } else if (result.state === 'not_detected') {
                value = t.predictorDryValue + ' ' + clock(result.until);
                caption = t.predictorDry;
                detail = t.predictorDryDetail + ' ' + clock(result.until) + '.';
            }
            this.$('predictorValue').textContent = value;
            this.$('predictorCaption').textContent = caption;
            this.$('predictorDetail').textContent = detail;
            this.$('predictorObserved').textContent = result.observedAt ? t.predictorObserved + ' ' + clock(result.observedAt) : '';
        }

        drawFrame() {
            const frame = this.frames[this.index], coordinates = this.coordinates;
            if (!this.opened || !frame || !coordinates) return;
            clearTimeout(this.playTimer);
            const id = ++this.imageId;
            this.updateTimeline();
            const label = this.$('frame');
            label.dataset.kind = frame.kind;
            label.textContent = frame.kind === 'nowcast' ? this.t.future : this.t.past;
            const stamp = new Intl.DateTimeFormat(this.getAttribute('locale') === 'en' ? 'en-GB' : 'it-IT', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', timeZoneName: 'short' }).format(new Date(frame.time * 1000));
            this.$('stamp').textContent = stamp + ' · ' + (this.index + 1) + '/' + this.frames.length;
            this.$('timeline').setAttribute('aria-valuetext', label.textContent + ' ' + stamp);
            this.$('status').textContent = this.t.loading;
            const image = this.$('radar');
            const url = radarTile(frame, coordinates, this.zoom);
            image.onload = () => {
                if (id !== this.imageId || !this.opened) return;
                const latestPast = this.frames.findLast(item => item.kind === 'past');
                this.$('status').textContent = !latestPast || Date.now() / 1000 - latestPast.time > 1800 ? this.t.old : '';
                if (this.playing) this.playTimer = setTimeout(() => {
                    if (!this.playing || !this.opened) return;
                    if (document.hidden) { this.stopPlayback(); return; }
                    this.index = (this.index + 1) % this.frames.length;
                    this.drawFrame();
                }, 1000);
            };
            image.onerror = () => {
                if (id !== this.imageId || !this.opened) return;
                this.stopPlayback();
                image.removeAttribute('src');
                this.$('status').textContent = this.t.frameError;
            };
            image.removeAttribute('src');
            image.src = url;
        }
    }
    customElements.define('pm-weather-radar', WeatherRadar);
}
