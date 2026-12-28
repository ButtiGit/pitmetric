import { prepareSeries, drawLineChart, drawTrace, seriesKey, renderSeriesSummary, observeChartLayout } from './telemetry-charts.js';

export function initializeF1Live() {
    const root = document.querySelector('[data-f1-dashboard]');
    if (!root || root.dataset.f1Initialized) return;
    root.dataset.f1Initialized = '1';
    const $ = id => root.querySelector('#' + id);
    const escapeHtml = value => String(value ?? '—').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const metricLabels = {speed:'km/h',rpm:'RPM',throttle:'%',brake:'on/off',gear:'gear',drs:'DRS',distance:'m'};
    let mode = 'live', current = null, replay = null, loading = false, calendar = [], selected = null;
    const slots = new Map();
    let graphSeries = [], positionSeries = [];
    const noData = 'Nessun campione disponibile';
    const countLabel = count => count + (count === 1 ? ' campione' : ' campioni');
    let interval = null;
    const requests = new AbortController();
    const stopObserving = observeChartLayout(root, redrawCharts);
    const cleanup = () => {
        stopObserving();
        delete root.dataset.f1Initialized;
        clearInterval(interval);
        requests.abort();
        document.removeEventListener('livewire:navigating', cleanup);
        window.removeEventListener('pagehide', cleanup);
    };
    const status = (message, okay) => {
        $('f1-state').textContent = message;
        $('f1-state').style.color = okay ? 'var(--pm-success)' : 'var(--pm-warning)';
    };
    const val = item => item && typeof item === 'object' && 'Value' in item ? item.Value : item;
    const maybe = item => { const data = val(item); return data == null || data === '' ? '—' : String(data); };
    const driverLabel = (driver, number) => maybe(driver.Tla && driver.Tla !== '' ? driver.Tla : (driver.BroadcastName || driver.FullName || number));

    async function json(url) {
        const response = await fetch(url, {signal:requests.signal,credentials:'same-origin',headers:{'Accept':'application/json'},cache:'no-store'});
        const body = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(body.message || ('HTTP ' + response.status));
        return body;
    }
    function switchMode(next) {
        mode = next;
        $('f1-live-view').classList.toggle('hidden', next !== 'live');
        $('f1-history-view').classList.toggle('hidden', next !== 'history');
        for (const button of root.querySelectorAll('[data-f1-tab]')) {
            const active = button.dataset.f1Tab === next;
            button.className = active ? 'pm-race-button' : 'pm-ghost-button';
            button.setAttribute('aria-selected', active ? 'true' : 'false');
        }
        selected = null;
        slots.clear();
        render();
    }
    root.querySelectorAll('[data-f1-tab]').forEach(button => button.addEventListener('click', () => switchMode(button.dataset.f1Tab)));

    function filterDrivers(names, data) {
        const filter = $('f1-driver-filters');
        const previouslyFocused = filter.contains(document.activeElement) ? document.activeElement.dataset.driver : null;
        if (selected === null && !names.length) {
            filter.replaceChildren();
            return;
        }
        selected = selected === null ? names.slice(0, 2) : selected.filter(name => names.includes(name));
        for (const name of slots.keys()) if (!selected.includes(name)) slots.delete(name);
        for (const name of selected) {
            if (!slots.has(name)) slots.set(name, [0, 1, 2, 3].find(slot => !Array.from(slots.values()).includes(slot)));
        }
        filter.replaceChildren();
        names.forEach(name => {
            const active = selected.includes(name);
            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.driver = name;
            button.className = 'flex min-h-11 items-center gap-2 rounded-lg border border-pm-border bg-pm-subtle px-3 py-2 text-xs font-bold text-pm-text';
            button.setAttribute('aria-pressed', String(active));
            if (active) {
                const slot = slots.get(name);
                button.dataset.pmTelemetrySeries = String(slot + 1);
                button.append(seriesKey());
            }
            const label = mode === 'live' ? driverLabel(data.drivers[name], name) + ' #' + name : name;
            button.append(document.createTextNode(label + (active ? ' (attivo)' : '')));
            button.addEventListener('click', () => {
                selected = selected.includes(name) ? selected.filter(value => value !== name) : [...selected, name].slice(-3);
                render();
            });
            filter.append(button);
            if (name === previouslyFocused) button.focus({ preventScroll: true });
        });
    }

    function redrawCharts() {
        drawLineChart($('f1-chart'), graphSeries, 'it');
        drawTrace($('f1-position'), positionSeries, { markLast: true });
    }

    function render() {
        const data = mode === 'live' ? current : replay;
        const names = Object.keys(data?.drivers || {}).filter(name => mode === 'live' || data.drivers[name].telemetry);
        if (data) filterDrivers(names, data);
        else $('f1-driver-filters').replaceChildren();
        const graph = [], positions = [];
        // All live drivers share one UTC origin, preserving the actual time offsets.
        let origin = Infinity;
        if (mode === 'live') {
            for (const name of selected ?? []) {
                for (const point of data?.history?.[name] || []) {
                    const utc = Date.parse(point.utc);
                    if (Number.isFinite(utc)) origin = Math.min(origin, utc);
                }
            }
        }
        for (const name of data ? selected ?? [] : []) {
            const label = mode === 'live' ? driverLabel(data.drivers[name], name) + ' #' + name : name;
            const slot = slots.get(name);
            if (mode === 'live') {
                const hist = data.history?.[name] || [];
                graph.push({ label, slot, points: hist.map(point => {
                    const utc = Date.parse(point.utc);
                    return { ...point, t: Number.isFinite(utc) && Number.isFinite(origin) ? (utc - origin) / 1000 : null };
                }) });
                const position = data.drivers?.[name]?.position;
                positions.push({ label, slot, points: position ? [position] : [] });
            } else {
                const lap = data.drivers?.[name];
                graph.push({ label, slot, points: lap?.telemetry || [] });
                positions.push({ label, slot, points: lap?.position || [] });
            }
        }
        const channel = $('f1-channel').value;
        const unit = metricLabels[channel] || '';
        graphSeries = prepareSeries(graph, point => point.t, point => channel === 'brake' && typeof point[channel] === 'boolean' ? Number(point[channel]) : point[channel], { monotonic: true });
        positionSeries = prepareSeries(positions, point => point.x, point => point.y);
        const count = graphSeries.reduce((sum, item) => sum + item.count, 0);
        $('f1-chart-caption').textContent = count
            ? graphSeries.length + ' piloti · ' + countLabel(count) + ' · ' + unit + ' · ' + (mode === 'live' ? 'Tempo dal primo campione (s)' : 'Tempo nel giro (s)')
            : noData + ' per questo canale.';
        $('f1-position-caption').textContent = positionSeries.some(item => item.count)
            ? 'Coordinate relative dei piloti selezionati; nessun tracciato ricostruito.'
            : 'Nessuna posizione X/Y disponibile.';
        $('f1-chart').parentElement.hidden = count === 0;
        $('f1-position').parentElement.hidden = !positionSeries.some(item => item.count);
        renderSeriesSummary($('f1-chart-series'), graphSeries, { locale: 'it', noData, unit, countLabel });
        renderSeriesSummary($('f1-position-series'), positionSeries, { locale: 'it', noData, countLabel, showRange: false, numbered: true });
        redrawCharts();
        $('f1-raw').textContent = data ? JSON.stringify(data, null, 2).slice(0,150000) : 'Nessun dato ricevuto.';
        $('f1-channels').textContent = !data ? '' : mode === 'live' ? 'Canali ricevuti: ' + (data.channels || []).join(' · ') : 'Canali FastF1: velocità, RPM, marcia, acceleratore, freno, DRS, distanza e X/Y/Z separati.';
    }
    function renderLive(data) {
        const age = data.age_seconds;
        status(data.live ? '● LIVE · FastF1' : '○ Nessuna sessione live', data.live);
        $('f1-age').textContent=age == null ? 'Nessun messaggio' : 'Ultimo messaggio '+age+' s fa';
        $('f1-warning').classList.toggle('hidden',Boolean(data.live));
        $('f1-warning').textContent = data.live ? '' : (data.error ? 'Feed non disponibile ('+data.error+'). ' : '') + 'Nessun segnale in diretta. La sessione potrebbe non essere in corso oppure la sorgente non è raggiungibile.';
        $('f1-session').textContent = maybe(data.session?.Name || data.session?.Meeting?.Name || data.session?.Type);
        $('f1-lap').textContent = maybe(data.lap_count?.CurrentLap) + ' / ' + maybe(data.lap_count?.TotalLaps);
        $('f1-track').textContent = maybe(data.track?.Message || data.track?.Status || data.session_status?.Status);
        $('f1-weather').textContent = maybe(data.weather?.AirTemp)+'° aria · '+maybe(data.weather?.TrackTemp)+'° pista';
        const driverList = Object.entries(data.drivers || {}).sort((a,b)=>(Number(a[1].timing?.Position)||99)-(Number(b[1].timing?.Position)||99));
        $('f1-timing').innerHTML = driverList.length ? driverList.map(([number,d])=>{
            const timing=d.timing || {}, compounds=d.stints?.Stints || [], stint=Object.values(compounds).at(-1) || {};
            const sectors=Object.values(timing.Sectors || {}).map(s=>maybe(s?.Value)).join(' / ');
            return '<tr class="hover:bg-pm-subtle"><td class="px-4 py-3 font-black text-pm-text">'+escapeHtml(maybe(timing.Position))+'</td>'
                +'<td class="px-3 py-3 font-bold text-pm-text">'+escapeHtml(driverLabel(d,number))+' <span class="text-pm-muted">#'+escapeHtml(number)+'</span></td>'
                +'<td class="px-3 py-3">'+escapeHtml(maybe(timing.GapToLeader || timing.IntervalToPositionAhead))+'</td>'
                +'<td class="px-3 py-3 tabular-nums">'+escapeHtml(maybe(timing.LastLapTime))+'</td>'
                +'<td class="px-3 py-3 tabular-nums">'+escapeHtml(maybe(timing.BestLapTime))+'</td>'
                +'<td class="px-3 py-3 tabular-nums">'+escapeHtml(sectors || '—')+'</td>'
                +'<td class="px-3 py-3">'+escapeHtml(maybe(stint.Compound))+'</td>'
                +'<td class="px-3 py-3 font-semibold text-pm-text">'+escapeHtml(maybe(d.car?.speed))+'</td></tr>';
        }).join('') : '<tr><td colspan="8" class="px-4 py-8 text-center">Nessun pilota trasmesso. Nessun dato simulato.</td></tr>';
        const messages=(data.race_control || []).slice(-18).reverse();
        $('f1-messages').innerHTML=messages.length ? messages.map(m=>'<article class="rounded-lg border border-pm-border bg-pm-subtle p-3"><span class="text-xs font-bold text-pm-accent">'+escapeHtml(m.Category || m.Flag || 'FIA')+'</span><p class="mt-1">'+escapeHtml(m.Message || '—')+'</p></article>').join('') : '<p>Nessun messaggio disponibile.</p>';
        if(mode==='live') render();
    }
    async function refreshLive() {
        if (loading) return;
        loading=true;
        try {
            const picks=(selected ?? []).filter(x=>/^\d{1,3}$/.test(x));
            const data=await json(root.dataset.feedUrl + (picks.length ? '?drivers='+encodeURIComponent(picks.join(',')) : ''));
            current=data;
            renderLive(data);
        } catch(error) {
            if (requests.signal.aborted) return;
            status('○ FastF1 non raggiungibile',false);
            $('f1-warning').textContent = error.message;
            $('f1-warning').classList.remove('hidden');
            $('f1-age').textContent='Offline';
        } finally {loading=false;}
    }
    async function loadCalendar(){
        const year=Number($('f1-year').value);
        try {
            const data=await json(root.dataset.eventsUrl+'?year='+encodeURIComponent(year));
            calendar=data.events || [];
            const select=$('f1-event'); select.innerHTML='';
            const now=Date.now();
            const recent=[...calendar].reverse().find(e => e.sessions?.some(s => s.date_utc && new Date(s.date_utc).getTime()<now));
            calendar.forEach(e=>{const option=new Option('R'+e.round+' · '+e.name,String(e.round));select.add(option);});
            if(recent) select.value=String(recent.round);
            $('f1-history-status').textContent=calendar.length+' GP disponibili nel calendario '+year;
        }catch(error){if (!requests.signal.aborted) $('f1-history-status').textContent=error.message;}
    }
    async function loadReplay(event){
        event.preventDefault();
        const year=Number($('f1-year').value), round=Number($('f1-event').value);
        const session=$('f1-hsession').value;
        const drivers=$('f1-hdrivers').value.toUpperCase().replace(/\s/g,'');
        const lap=$('f1-hlap').value.trim() || 'fastest';
        if (!round || !/^[A-Z0-9]{1,3}(,[A-Z0-9]{1,3}){0,2}$/.test(drivers) || !/^(fastest|latest|[1-9][0-9]?)$/.test(lap)) {
            $('f1-history-status').textContent='Controlla GP, piloti (es. VER,NOR) e giro.';return;
        }
        $('f1-compare').disabled=true;
        $('f1-history-status').textContent='FastF1 sta caricando telemetrie e giri…';
        try{
            const q=new URLSearchParams({year,round,session,drivers,lap});
            let attempts=0;
            do {
                if (requests.signal.aborted) return;
                replay=await json(root.dataset.historyUrl+'?'+q.toString());
                if (replay.pending) {
                    $('f1-history-status').textContent='FastF1 sta elaborando la sessione…';
                    await new Promise(resolve=>setTimeout(resolve,3000));
                }
            } while (replay.pending && ++attempts<45);
            if (replay.pending) throw new Error('Elaborazione in corso: riprova tra poco.');
            if (mode === 'history') {
                selected = null;
                slots.clear();
            }
            $('f1-history-status').textContent=replay.event+' · '+session+' · dati caricati';
            $('f1-history-summary').innerHTML=Object.values(replay.drivers).map(d=>'<div class="pm-panel p-4"><div class="text-sm font-bold text-pm-text">'+escapeHtml(d.driver || 'Pilota')+'</div><p class="mt-1 text-xl font-black text-pm-accent">'+escapeHtml(d.lap_seconds ? d.lap_seconds.toFixed(3)+' s' : '—')+'</p><p class="text-xs text-pm-muted">Giro '+escapeHtml(d.lap)+' · '+escapeHtml(d.compound || d.error)+'</p></div>').join('');
            render();
        }catch(error){if (!requests.signal.aborted) $('f1-history-status').textContent=error.message;}
        finally{$('f1-compare').disabled=false;}
    }
    $('f1-channel').addEventListener('change',render);
    $('f1-refresh').addEventListener('click',refreshLive);
    $('f1-year').addEventListener('change',loadCalendar);
    $('f1-history-form').addEventListener('submit',loadReplay);
    render();
    refreshLive();
    loadCalendar();
    interval=setInterval(()=>{if(!document.hidden && mode === 'live')refreshLive();},5000);
    window.addEventListener('pagehide',cleanup,{once:true});
    document.addEventListener('livewire:navigating',cleanup,{once:true});
}
