<x-layouts::app title="F1 Live | PitMetric">
    <div class="pitmetric-app min-h-full bg-pm-page px-3 py-5 sm:px-6 lg:px-8" data-f1-dashboard
         data-feed-url="{{ route('studio.f1-live.feed') }}"
         data-events-url="{{ route('studio.f1-live.events') }}"
         data-history-url="{{ route('studio.f1-live.history') }}">
        <div class="mx-auto max-w-[1450px] space-y-5">
            <header class="pm-panel overflow-hidden p-5 sm:p-7">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-[.22em] text-pm-accent">
                            <span class="size-2 animate-pulse rounded-full bg-pm-accent"></span> PITMETRIC / RACE INTELLIGENCE
                        </div>
                        <h1 class="mt-3 text-3xl font-black tracking-tight text-pm-text sm:text-4xl">F1 <span class="text-pm-accent">Live Lab</span></h1>
                        <p class="mt-2 text-sm text-pm-text-secondary">Telemetrie FastF1, confronto piloti, cronologia, condizioni e Race Control.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span id="f1-state" data-chart-load-state data-chart-error="Impossibile caricare F1 Live. Ricarica la pagina." role="status" aria-live="polite" class="rounded-full border border-pm-border px-3 py-2 text-xs font-bold text-pm-text-secondary">Connessione in corso</span>
                        <span id="f1-age" class="text-xs tabular-nums text-pm-muted">—</span>
                    </div>
                </div>
                <div class="mt-5 flex flex-wrap gap-2 border-t border-pm-border pt-5" role="tablist" aria-label="Modalità F1">
                    <button id="f1-live-tab" type="button" aria-selected="true" class="pm-race-button" data-f1-tab="live">● Diretta</button>
                    <button id="f1-history-tab" type="button" aria-selected="false" class="pm-ghost-button" data-f1-tab="history">Sessioni e replay</button>
                </div>
            </header>
            <div id="f1-warning" role="alert" class="hidden rounded-xl border border-pm-warning/40 bg-pm-warning-subtle px-5 py-3 text-sm text-pm-warning"></div>

            <div id="f1-live-view" class="space-y-5">
                <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <div class="pm-panel p-4"><div class="text-xs uppercase tracking-wide text-pm-muted">Sessione attuale</div><p id="f1-session" class="mt-2 text-lg font-black text-pm-text">—</p></div>
                    <div class="pm-panel p-4"><div class="text-xs uppercase tracking-wide text-pm-muted">Giro</div><p id="f1-lap" class="mt-2 text-lg font-black text-pm-text">—</p></div>
                    <div class="pm-panel p-4"><div class="text-xs uppercase tracking-wide text-pm-muted">Pista</div><p id="f1-track" class="mt-2 text-lg font-black text-pm-text">—</p></div>
                    <div class="pm-panel p-4"><div class="text-xs uppercase tracking-wide text-pm-muted">Meteo</div><p id="f1-weather" class="mt-2 text-lg font-black text-pm-text">—</p></div>
                </section>

                <div class="grid gap-5 xl:grid-cols-[minmax(0,1.7fr)_minmax(290px,1fr)]">
                    <section class="pm-panel overflow-hidden">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-pm-border p-5">
                            <div><h2 class="text-lg font-black text-pm-text">Timing tower</h2><p class="text-xs text-pm-muted">Posizione, distacchi, settori, gomme e dati vettura</p></div>
                            <button id="f1-refresh" class="pm-ghost-button text-xs" type="button">Aggiorna ora</button>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="pm-data-table w-full min-w-[780px] text-left text-xs sm:text-sm">
                                <thead class="bg-pm-subtle text-xs uppercase text-pm-muted"><tr>
                                    <th class="px-4 py-3">P</th><th class="px-3 py-3">Pilota</th><th class="px-3 py-3">Gap</th>
                                    <th class="px-3 py-3">Ultimo</th><th class="px-3 py-3">Best</th><th class="px-3 py-3">S1/S2/S3</th>
                                    <th class="px-3 py-3">Gomme</th><th class="px-3 py-3">Km/h</th>
                                </tr></thead>
                                <tbody id="f1-timing" class="divide-y divide-pm-border text-pm-text-secondary">
                                    <tr><td colspan="8" class="px-4 py-8 text-center">In attesa del segnale live…</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                    <section class="pm-panel p-5">
                        <h2 class="text-lg font-black text-pm-text">Race Control</h2>
                        <p class="mb-4 text-xs text-pm-muted">Bandiere, investigazioni, safety car e comunicati disponibili</p>
                        <div id="f1-messages" class="max-h-[420px] space-y-2 overflow-y-auto text-sm text-pm-text-secondary"><p>In attesa di messaggi.</p></div>
                    </section>
                </div>
            </div>

            <div id="f1-history-view" class="hidden space-y-5">
                <section class="pm-panel p-5 sm:p-6">
                    <h2 class="text-lg font-black text-pm-text">Analisi di una sessione conclusa</h2>
                    <p class="mt-1 text-xs text-pm-muted">La libreria FastF1 carica la telemetria storica: può essere disponibile con ritardo dopo la sessione.</p>
                    <form id="f1-history-form" class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
                        <label class="text-xs font-semibold text-pm-text-secondary">Stagione
                            <input id="f1-year" type="number" min="2018" max="2100" value="{{ now('UTC')->year }}" class="mt-1 w-full rounded-lg border border-pm-border bg-pm-subtle px-3 py-2.5 text-sm text-pm-text">
                        </label>
                        <label class="text-xs font-semibold text-pm-text-secondary lg:col-span-2">Gran Premio
                            <select id="f1-event" required class="mt-1 w-full rounded-lg border border-pm-border bg-pm-subtle px-3 py-2.5 text-sm text-pm-text"><option value="">Caricamento calendario…</option></select>
                        </label>
                        <label class="text-xs font-semibold text-pm-text-secondary">Sessione
                            <select id="f1-hsession" class="mt-1 w-full rounded-lg border border-pm-border bg-pm-subtle px-3 py-2.5 text-sm text-pm-text">
                                <option value="R">Gara</option><option value="Q">Qualifiche</option><option value="S">Sprint</option>
                                <option value="SQ">Sprint Qualifying</option><option value="FP1">FP1</option><option value="FP2">FP2</option><option value="FP3">FP3</option>
                            </select>
                        </label>
                        <label class="text-xs font-semibold text-pm-text-secondary">Piloti (max 3)
                            <input id="f1-hdrivers" value="VER,NOR" maxlength="30" placeholder="VER,NOR,LEC" class="mt-1 w-full rounded-lg border border-pm-border bg-pm-subtle px-3 py-2.5 text-sm uppercase text-pm-text">
                        </label>
                        <label class="text-xs font-semibold text-pm-text-secondary">Giro
                            <input id="f1-hlap" value="fastest" placeholder="fastest, latest, 12" class="mt-1 w-full rounded-lg border border-pm-border bg-pm-subtle px-3 py-2.5 text-sm text-pm-text">
                        </label>
                        <div class="sm:col-span-2 lg:col-span-6 flex flex-wrap items-center gap-3">
                            <button type="submit" id="f1-compare" class="pm-race-button">Confronta telemetrie</button>
                            <span id="f1-history-status" class="text-xs text-pm-muted" aria-live="polite">Seleziona una gara.</span>
                        </div>
                    </form>
                </section>
                <div id="f1-history-summary" class="grid gap-3 sm:grid-cols-3"></div>
            </div>

            <section class="grid gap-5 xl:grid-cols-[minmax(0,1.65fr)_minmax(280px,1fr)]">
                <div class="pm-panel min-w-0 p-5 sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <div><h2 class="text-lg font-black text-pm-text">Oscilloscopio telemetria</h2>
                            <p class="text-xs text-pm-muted">Campioni del feed / giro selezionato; niente interpolazioni inventate</p></div>
                        <label class="text-xs font-semibold text-pm-muted">Canale
                            <select id="f1-channel" class="ml-2 rounded-lg border border-pm-border bg-pm-subtle px-3 py-2 text-sm text-pm-text">
                                <option value="speed">Velocità km/h</option><option value="rpm">Regime RPM</option>
                                <option value="throttle">Acceleratore %</option><option value="brake">Freno on/off</option>
                                <option value="gear">Marcia</option><option value="drs">DRS (codice)</option>
                                <option value="distance">Distanza m (archivio)</option>
                            </select>
                        </label>
                    </div>
                    <div id="f1-driver-filters" class="mt-4 flex flex-wrap gap-2"></div>
                    <div class="pm-telemetry-plot mt-4">
                        <canvas id="f1-chart" height="340" width="1000" class="pm-telemetry-canvas h-[280px]" role="img" aria-label="Andamento della telemetria selezionata" aria-describedby="f1-chart-caption f1-chart-series"></canvas>
                    </div>
                    <p id="f1-chart-caption" class="mt-2 text-xs text-pm-text-secondary">Seleziona un pilota per visualizzare i campioni.</p>
                    <ul id="f1-chart-series" class="pm-telemetry-legend"></ul>
                </div>
                <div class="pm-panel p-5 sm:p-6">
                    <h2 class="text-lg font-black text-pm-text">Posizione vetture</h2>
                    <p class="text-xs text-pm-muted">Coordinate X/Y quando trasmesse; non è una mappa ufficiale del circuito.</p>
                    <div class="pm-telemetry-plot mt-4">
                        <canvas id="f1-position" width="500" height="440" class="pm-telemetry-canvas h-[280px]" role="img" aria-label="Coordinate relative delle vetture" aria-describedby="f1-position-caption f1-position-series"></canvas>
                    </div>
                    <p id="f1-position-caption" class="mt-2 text-xs text-pm-text-secondary">Posizioni non ancora disponibili.</p>
                    <ul id="f1-position-series" class="pm-telemetry-legend"></ul>
                </div>
            </section>

            <details class="pm-panel p-5">
                <summary class="cursor-pointer text-sm font-bold text-pm-text">Dati grezzi e canali disponibili (per analisi avanzata)</summary>
                <p id="f1-channels" class="mt-3 text-xs text-pm-muted"></p>
                <pre id="f1-raw" class="mt-3 max-h-[450px] overflow-auto whitespace-pre-wrap break-words text-xs text-pm-text-secondary">Nessun dato ricevuto.</pre>
            </details>
            <p class="px-2 text-xs text-pm-muted">I segnali sono forniti da FastF1 e dalla sorgente live F1 quando accessibile. Le letture possono essere ritardate, incomplete o assenti. La modalità diretta non simula dati.</p>
        </div>
    </div>
</x-layouts::app>
