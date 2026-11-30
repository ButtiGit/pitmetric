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

export function radarTile(frame, coordinates, zoom, arrows = false) {
    return API + '/v2/radar/' + frame.time + '/256/' + zoom + '/' +
        coordinates.lat.toFixed(2) + '/' + coordinates.lon.toFixed(2) + '/10/1_1.png' +
        (arrows ? '?arrows=dark' : '');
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

const strings = {
    it: {
        title: 'Radar precipitazioni', subtitle: 'Controllo perturbazioni attorno alla pista',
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
        frameError: 'Immagine radar non disponibile. Riprova.', attribution: 'Fonti e licenze'
    },
    en: {
        title: 'Precipitation radar', subtitle: 'Trackside weather monitoring',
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
        frameError: 'Radar image unavailable. Try again.', attribution: 'Sources and licenses'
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
            this.arrows = false;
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
            if (this.$('play')) this.$('play').textContent = this.t.play;
        }

        stop() {
            this.stopPlayback();
            this.opened = false;
            this.requestId++;
            this.imageId++;
            this.abort?.abort();
            clearTimeout(this.pollTimer);
            this.frames = [];
        }

        render() {
            this.stop();
            const t = this.t;
            const canOpen = this.online && this.coordinates;
            this.shadowRoot.innerHTML = `<style>
                :host{display:block;color:#e8eef5;font:inherit;margin:1rem 0;min-width:0}
                .card{background:#121c29;border:1px solid #334455;border-radius:20px;padding:16px;box-sizing:border-box}
                h2{font-size:1.15rem;line-height:1.3;margin:0;color:#fff}
                p{font-size:.77rem;line-height:1.5;margin:6px 0;color:#bfcedd}
                .top,.controls,.meta{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
                .tag{font-size:.66rem;color:#91cbff;font-weight:800;letter-spacing:.07em}
                button{font:inherit;font-size:.81rem;font-weight:650;min-height:44px;background:#24394e;color:#fff;border:1px solid #496780;border-radius:10px;padding:8px 12px;cursor:pointer}
                button:disabled{opacity:.5;cursor:default}
                button:focus-visible,input:focus-visible,a:focus-visible{outline:2px solid #85c7ff;outline-offset:3px}
                #open{background:#296094;margin-top:8px;width:100%}
                #panel[hidden]{display:none}
                .map{position:relative;overflow:hidden;isolation:isolate;aspect-ratio:1;max-width:520px;margin:12px auto;background:#c9d4db;border-radius:12px}
                #base,#radar{position:absolute;inset:0;width:100%;height:100%;pointer-events:none}
                #base img{position:absolute;width:100%;height:100%;max-width:none;display:block}
                #radar{object-fit:fill;opacity:.82}
                #radar:not([src]){visibility:hidden}
                .marker{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);width:15px;height:15px;border-radius:50%;background:#ff4545;border:3px solid white;box-shadow:0 0 0 2px #17283e;pointer-events:none}
                .scale{position:absolute;bottom:8px;left:8px;background:#122335dc;color:white;border-radius:5px;padding:5px 8px;font-size:.7rem}
                .map-credit{position:absolute;bottom:0;right:0;background:#ffffffdf;padding:3px 4px;color:#213b50;font-size:10px}
                .map-credit a{color:inherit}
                .timeline{margin:10px 0;display:block;width:100%;accent-color:#79bcff;min-height:34px}
                .meta{font-size:.75rem;color:#c5d6e5}
                #frame[data-kind=nowcast]{color:#ffcf80}
                .controls label{font-size:.78rem;display:flex;align-items:center;gap:6px;min-height:44px}
                .controls input{width:18px;height:18px;accent-color:#79bcff}
                a{color:#a5d6ff;text-decoration:underline}
                #status{min-height:1.3em}
            </style>
            <section class="card" aria-label="${t.title}">
                <div class="top"><div><h2>${t.title}</h2><p>${t.subtitle}</p></div><span class="tag">LIBREWXR</span></div>
                <p id="privacy">${!this.online ? t.offline : !this.coordinates ? t.missing : t.privacy}</p>
                <button id="open" type="button" ${canOpen ? '' : 'disabled'}>${t.open}</button>
                <div id="panel" hidden>
                    <div class="controls"><button id="refresh" type="button">${t.refresh}</button><button id="close" type="button">${t.close}</button></div>
                    <div class="map" role="img" aria-label="${t.title} · ${t.location}">
                        <div id="base" aria-hidden="true"></div><img id="radar" alt="" referrerpolicy="no-referrer">
                        <span class="marker" aria-hidden="true"></span><span class="scale" id="scale"></span>
                        <span class="map-credit">© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a></span>
                    </div>
                    <div class="meta"><span id="frame" aria-live="polite">—</span><span id="stamp"></span></div>
                    <input class="timeline" id="timeline" type="range" min="0" max="0" value="0" aria-label="${t.timeline}" disabled>
                    <div class="controls">
                        <button id="play" type="button" disabled>${t.play}</button>
                        <button id="out" type="button" aria-label="${t.zoomOut}">−</button>
                        <button id="in" type="button" aria-label="${t.zoomIn}">+</button>
                        <label><input id="arrows" type="checkbox">${t.arrows}</label>
                    </div>
                    <p id="status" role="status" aria-live="polite"></p><p id="baseStatus" role="status"></p>
                    <p>${t.source} <a href="https://github.com/JoshuaKimsey/LibreWXR#data-sources" target="_blank" rel="noopener noreferrer">${t.attribution}</a>.
                        Italia: Dipartimento della Protezione Civile — Presidenza del Consiglio dei Ministri (<a href="https://creativecommons.org/licenses/by-sa/4.0/" target="_blank" rel="noopener noreferrer">CC BY-SA 4.0</a>). NOAA Enterprise Rain Rate (RRQPE); ECMWF IFS / Open-Meteo (CC BY 4.0).</p>
                    <p>${t.disclaimer}</p>
                </div>
            </section>`;
            this.$('open').onclick = () => {
                if (!this.online || !this.coordinates) return;
                this.opened = true;
                this.$('open').hidden = true;
                this.$('panel').hidden = false;
                this.zoom = 8;
                this.arrows = false;
                this.drawBase();
                void this.refresh();
            };
            this.$('close').onclick = () => { this.render(); this.$('open').focus(); };
            this.$('refresh').onclick = () => { this.stopPlayback(); void this.refresh(); };
            this.$('timeline').oninput = () => { this.stopPlayback(); this.index = Number(this.$('timeline').value); this.drawFrame(); };
            this.$('play').onclick = () => {
                if (this.playing) { this.stopPlayback(); return; }
                if (this.frames.length < 2) return;
                this.playing = true;
                this.$('play').textContent = t.pause;
                if (this.index === this.frames.length - 1) this.index = 0;
                this.drawFrame();
            };
            this.$('out').onclick = () => this.changeZoom(-1);
            this.$('in').onclick = () => this.changeZoom(1);
            this.$('arrows').onchange = () => { this.arrows = this.$('arrows').checked; this.stopPlayback(); this.drawFrame(); };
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
        }

        async refresh() {
            if (!this.opened || !this.online) return;
            this.abort?.abort();
            clearTimeout(this.pollTimer);
            const id = ++this.requestId;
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
                this.$('timeline').max = String(frames.length - 1);
                this.$('timeline').disabled = frames.length < 2;
                this.$('play').disabled = frames.length < 2;
                this.drawFrame();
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
            this.$('timeline').disabled = true;
            this.$('play').disabled = true;
            this.$('frame').textContent = '—';
            this.$('stamp').textContent = '';
            this.$('status').textContent = message;
        }

        drawFrame() {
            const frame = this.frames[this.index], coordinates = this.coordinates;
            if (!this.opened || !frame || !coordinates) return;
            clearTimeout(this.playTimer);
            const id = ++this.imageId;
            this.$('timeline').value = String(this.index);
            const label = this.$('frame');
            label.dataset.kind = frame.kind;
            label.textContent = frame.kind === 'nowcast' ? this.t.future : this.t.past;
            const stamp = new Intl.DateTimeFormat(this.getAttribute('locale') === 'en' ? 'en-GB' : 'it-IT', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', timeZoneName: 'short' }).format(new Date(frame.time * 1000));
            this.$('stamp').textContent = stamp;
            this.$('timeline').setAttribute('aria-valuetext', label.textContent + ' ' + stamp);
            this.$('status').textContent = this.t.loading;
            const image = this.$('radar');
            const url = radarTile(frame, coordinates, this.zoom, this.arrows);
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
