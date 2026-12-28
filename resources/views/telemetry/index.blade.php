<x-layouts::app :title="app()->getLocale() === 'it' ? 'Telemetria' : 'Telemetry'">
    @php
        $it = app()->getLocale() === 'it';
        $selectedIds = $selectedImports->pluck('id')->map(fn ($id) => (string) $id)->all();
        $formatMs = static function (?int $milliseconds): string {
            if ($milliseconds === null) return '—';
            $minutes = intdiv($milliseconds, 60000);
            $seconds = ($milliseconds % 60000) / 1000;
            return $minutes > 0 ? sprintf('%d:%06.3f', $minutes, $seconds) : sprintf('%.3f', $seconds);
        };
    @endphp

    <div class="pitmetric-app min-h-full w-full bg-pm-page px-4 py-5 sm:px-6 lg:px-8 lg:py-7" @if ($selectedImports->isNotEmpty()) data-pm-telemetry-charts data-locale="{{ $it ? 'it' : 'en' }}" @endif>
        <div class="mx-auto w-full max-w-[1600px] space-y-5">
            <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
                <div>

                    <x-pitmetric.page-header
                        :title="$it ? 'Telemetria' : 'Telemetry'"
                        :description="$it ? 'Importa acquisizioni diverse e confronta canali, GPS e tempi nello stesso schermo.' : 'Import different acquisitions and compare channels, GPS and lap timing on one screen.'"
                    />
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('timing.index') }}" class="pm-ghost-button">{{ $it ? 'Apri Tempi' : 'Open Timing' }}</a>
                    @can('team-write')
                        <button type="button" class="pm-race-button" onclick="document.getElementById('telemetry-import-panel').classList.toggle('hidden')">+ {{ $it ? 'Importa file' : 'Import file' }}</button>
                    @endcan
                </div>
            </div>

            <x-pitmetric.form-feedback />

            @if ($importRequests->isNotEmpty())
                <section class="pm-panel p-4" aria-label="{{ $it ? 'Stato importazioni' : 'Import status' }}" data-pm-telemetry-requests>
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-black text-pm-text">{{ $it ? 'Importazioni recenti' : 'Recent imports' }}</h2>
                        <a href="{{ request()->fullUrl() }}" class="pm-row-action">{{ $it ? 'Aggiorna stato' : 'Refresh status' }}</a>
                    </div>
                    <ul class="divide-y divide-pm-border">
                        @foreach ($importRequests as $importRequest)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-pm-import-status="{{ $importRequest->status }}">
                                <div class="min-w-0">
                                    <p class="break-all text-sm font-semibold text-pm-text">{{ $importRequest->original_filename }}</p>
                                    @if ($importRequest->status === 'failed')
                                        <p class="text-xs text-pm-danger">{{ $it ? 'Controlla il formato del file e riprova. Se il problema persiste, contatta il supporto.' : 'Check the file format and try again. Contact support if the problem persists.' }}</p>
                                    @endif
                                </div>
                                <div class="flex items-center gap-2 text-xs font-semibold">
                                    <span class="{{ match ($importRequest->status) { 'completed' => 'text-pm-success', 'failed' => 'text-pm-danger', default => 'text-pm-warning' } }}">{{ match ($importRequest->status) {
                                        'processing' => $it ? 'In elaborazione' : 'Processing',
                                        'completed' => $it ? 'Completata' : 'Completed',
                                        'failed' => $it ? 'Non riuscita' : 'Failed',
                                        default => $it ? 'In coda' : 'Queued',
                                    } }}</span>
                                    @if ($importRequest->telemetry_import_id !== null)
                                        <a class="pm-row-action" href="{{ route('telemetry.index', ['compare' => [$importRequest->telemetry_import_id]]) }}">{{ $it ? 'Apri' : 'Open' }}</a>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @can('team-write')
                <section id="telemetry-import-panel" class="pm-panel {{ $errors->any() ? '' : 'hidden' }} p-5">
                    <div class="mb-4"><h2 class="font-black text-pm-text">{{ $it ? 'Importa acquisizione' : 'Import acquisition' }}</h2><p class="mt-1 text-sm text-pm-muted">CSV / VBO · max 50 MB. {{ $it ? 'Scegli la sessione: veicolo e circuito vengono ereditati automaticamente.' : 'Choose the session: vehicle and circuit are inherited automatically.' }}</p></div>
                    <form method="POST" action="{{ route('telemetry.store') }}" enctype="multipart/form-data" class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">@csrf
                        <label class="grid gap-2 xl:col-span-2"><span class="pm-label">{{ $it ? 'Sessione' : 'Session' }}</span><select class="pm-input" name="session_id" required><option value="">—</option>@foreach ($sessions as $session)<option value="{{ $session->id }}" @selected((string) old('session_id') === (string) $session->id)>#{{ $session->id }} · {{ $session->started_at?->format('d/m/Y H:i') ?? '—' }} · {{ $session->vehicle?->name }} @if($session->circuitLayout)· {{ $session->circuitLayout->circuit?->name }} / {{ $session->circuitLayout->name }}@endif</option>@endforeach</select></label>
                        <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Pilota' : 'Driver' }}</span><select class="pm-input" name="driver_id"><option value="">{{ $it ? 'Da weekend gara / non specificato' : 'From event / unspecified' }}</option>@foreach ($drivers as $driver)<option value="{{ $driver->id }}" @selected((string) old('driver_id') === (string) $driver->id)>{{ $driver->display_name }}</option>@endforeach</select></label>
                        <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Origine' : 'Source' }}</span><select class="pm-input" name="source_vendor" required>@foreach(['generic' => 'Generic CSV', 'aim' => 'AiM / RaceStudio', 'racebox' => 'RaceBox', 'racechrono' => 'RaceChrono', 'vbox' => 'Racelogic VBOX'] as $value => $label)<option value="{{ $value }}" @selected(old('source_vendor', 'generic') === $value)>{{ $label }}</option>@endforeach</select></label>
                        <label class="grid gap-2 md:col-span-2 xl:col-span-3"><span class="pm-label">File</span><input class="pm-input" type="file" name="telemetry_file" accept=".csv,.txt,.vbo,text/csv,text/plain" required></label>
                        <div class="flex items-end"><button class="pm-race-button w-full" type="submit">{{ $it ? 'Importa e normalizza' : 'Import and normalize' }}</button></div>
                    </form>
                </section>
            @endcan

            <form method="GET" action="{{ route('telemetry.index') }}" class="pm-panel p-4">
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                    <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Sessione' : 'Session' }}</span><select class="pm-input" name="session_id"><option value="">{{ $it ? 'Tutte' : 'All' }}</option>@foreach ($sessions as $session)<option value="{{ $session->id }}" @selected((string) ($filters['session_id'] ?? '') === (string) $session->id)>#{{ $session->id }} · {{ $session->vehicle?->name }} · {{ $session->started_at?->format('d/m') }}</option>@endforeach</select></label>
                    <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Pilota' : 'Driver' }}</span><select class="pm-input" name="driver_id"><option value="">{{ $it ? 'Tutti' : 'All' }}</option>@foreach ($drivers as $driver)<option value="{{ $driver->id }}" @selected((string) ($filters['driver_id'] ?? '') === (string) $driver->id)>{{ $driver->display_name }}</option>@endforeach</select></label>
                    <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Tipo veicolo' : 'Vehicle type' }}</span><select class="pm-input" name="vehicle_category"><option value="">{{ $it ? 'Tutti' : 'All' }}</option>@foreach ($vehicleCategories as $category)<option value="{{ $category }}" @selected(($filters['vehicle_category'] ?? '') === $category)>{{ ucfirst(str_replace('_', ' ', $category)) }}</option>@endforeach</select></label>
                    <label class="grid gap-2"><span class="pm-label">Layout</span><select class="pm-input" name="circuit_layout_id"><option value="">{{ $it ? 'Tutti' : 'All' }}</option>@foreach ($layouts as $layout)<option value="{{ $layout->id }}" @selected((string) ($filters['circuit_layout_id'] ?? '') === (string) $layout->id)>{{ $layout->circuit?->name }} · {{ $layout->name }}</option>@endforeach</select></label>
                    <div class="flex items-end gap-2"><button class="pm-race-button flex-1" type="submit">{{ $it ? 'Filtra' : 'Filter' }}</button><a href="{{ route('telemetry.index') }}" class="pm-ghost-button">Reset</a></div>
                </div>

                <div class="mt-4 border-t border-pm-border pt-4">
                    <div class="mb-2 flex items-center justify-between gap-3"><div><p class="pm-label">{{ $it ? 'Confronta acquisizioni' : 'Compare acquisitions' }}</p><p class="mt-1 text-xs text-pm-muted">{{ $it ? 'Seleziona fino a 4 file. I grafici vengono sovrapposti automaticamente.' : 'Select up to 4 files. Charts are overlaid automatically.' }}</p></div><button class="pm-ghost-button" type="submit">{{ $it ? 'Aggiorna confronto' : 'Update comparison' }}</button></div>
                    <div class="grid gap-2 md:grid-cols-2 xl:grid-cols-4">
                        @forelse ($imports as $import)
                            <label class="flex cursor-pointer gap-3 rounded-xl border border-pm-border bg-pm-subtle p-3 hover:border-pm-accent/60">
                                <input class="mt-1 h-4 w-4" type="checkbox" name="compare[]" value="{{ $import->id }}" @checked(in_array((string) $import->id, $selectedIds, true))>
                                <span class="min-w-0"><span class="block truncate text-sm font-bold text-pm-text">{{ $import->driver?->display_name ?? ($it ? 'Pilota non specificato' : 'Unspecified driver') }} · {{ $import->vehicle?->name }}</span><span class="mt-0.5 block truncate text-xs text-pm-muted">{{ strtoupper($import->source_vendor) }} · {{ $import->original_filename }}</span><span class="mt-1 block font-mono text-[11px] text-pm-muted">{{ number_format($import->sample_count, 0, ',', '.') }} samples · {{ $import->lap_count }} laps</span></span>
                            </label>
                        @empty
                            <p class="text-sm text-pm-muted">{{ $it ? 'Nessuna telemetria importata.' : 'No telemetry imported.' }}</p>
                        @endforelse
                    </div>
                </div>
            </form>

            @if ($selectedImports->isNotEmpty())
                <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                    @foreach ($selectedImports as $import)
                        @php($best = $import->laps->where('is_valid', true)->min('lap_time_ms'))
                        <article class="pm-panel p-4" data-pm-telemetry-series="{{ $loop->iteration }}">
                            <div class="mb-2 flex items-center gap-2 text-xs font-semibold text-pm-text-secondary"><span class="pm-telemetry-series-key" aria-hidden="true"></span><span class="min-w-0 break-all">{{ $import->original_filename }}</span></div>
                            <div class="flex items-start justify-between gap-3"><div class="min-w-0"><p class="truncate text-sm font-black text-pm-text">{{ $import->driver?->display_name ?? '—' }}</p><p class="truncate text-xs text-pm-muted">{{ $import->vehicle?->name }} · {{ $import->circuitLayout?->circuit?->name ?? '—' }}</p></div><span class="rounded-md border border-pm-border bg-pm-subtle px-2 py-1 font-mono text-[10px] uppercase text-pm-muted">{{ $import->source_vendor }}</span></div>
                            <div class="mt-4 grid grid-cols-2 gap-2"><div><p class="pm-label">Best lap</p><p class="mt-1 font-mono text-lg font-black text-pm-accent-text">{{ $formatMs($best) }}</p></div><div><p class="pm-label">Samples</p><p class="mt-1 font-mono text-lg font-black text-pm-text">{{ number_format($import->sample_count, 0, ',', '.') }}</p></div></div>
<x-pitmetric.record-delete :action="route('telemetry.destroy', $import)" :label="$it ? 'Elimina acquisizione' : 'Delete acquisition'" :message="$it ? 'Eliminare file, campioni e giri di questa acquisizione? La sessione resta nello storico.' : 'Delete this acquisition, its file, samples and laps? The session stays in history.'" />
                        </article>
                    @endforeach
                </div>

                <section class="pm-panel p-4 sm:p-5">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"><div><h2 class="font-black text-pm-text">{{ $it ? 'Canali sincronizzati' : 'Synchronized channels' }}</h2><p class="mt-1 text-xs text-pm-muted">{{ $it ? 'Asse X: distanza se disponibile per tutte le acquisizioni, altrimenti tempo. I campioni mancanti interrompono la linea.' : 'Distance is used when available for every recording, otherwise elapsed time. Missing samples break the line.' }}</p></div><div id="telemetry-channel-controls" class="flex max-w-full flex-wrap gap-2"></div></div>
                    <div id="telemetry-charts" class="mt-5 grid min-w-0 gap-4"><p data-chart-load-state class="text-sm text-pm-text-secondary" data-chart-error="{{ $it ? 'Impossibile caricare i grafici. Ricarica la pagina.' : 'Unable to load charts. Reload the page.' }}">{{ $it ? 'Caricamento grafici…' : 'Loading charts…' }}</p></div>
                </section>

                <div class="grid min-w-0 gap-5 xl:grid-cols-[minmax(0,1.2fr)_minmax(0,0.8fr)]">
                    <section class="pm-panel min-w-0 p-4 sm:p-5">
                        <h2 class="font-black text-pm-text">{{ $it ? 'Traccia GPS' : 'GPS trace' }}</h2>
                        <p id="telemetry-map-caption" class="mt-1 text-xs text-pm-text-secondary">{{ $it ? 'Tracce sovrapposte quando latitudine/longitudine sono presenti.' : 'Overlaid traces when latitude/longitude are present.' }}</p>
                        <div class="pm-telemetry-plot mt-4">
                            <canvas id="telemetry-map" class="pm-telemetry-canvas h-[280px] sm:h-[360px]" role="img" aria-label="{{ $it ? 'Tracce GPS delle acquisizioni selezionate' : 'GPS traces of selected recordings' }}" aria-describedby="telemetry-map-caption telemetry-map-series"></canvas>
                        </div>
                        <ul id="telemetry-map-series" class="pm-telemetry-legend"></ul>
                    </section>
                    <section class="pm-panel overflow-hidden"><div class="border-b border-pm-border px-4 py-3"><h2 class="font-black text-pm-text">{{ $it ? 'Giri importati' : 'Imported laps' }}</h2></div><div class="max-h-[420px] overflow-auto"><table class="pm-data-table w-full min-w-[480px] text-sm"><thead class="sticky top-0 bg-pm-subtle text-left text-[10px] uppercase tracking-[0.08em] text-pm-muted"><tr><th class="px-4 py-3">Dataset</th><th class="px-4 py-3">Lap</th><th class="px-4 py-3">Time</th><th class="px-4 py-3">Sectors</th></tr></thead><tbody class="divide-y divide-pm-border">@foreach($selectedImports as $import)@forelse($import->laps->sortBy('lap_number') as $lap)<tr><td class="max-w-[180px] truncate px-4 py-3 text-xs text-pm-muted">{{ $import->driver?->display_name ?? '—' }} / {{ $import->vehicle?->name }}</td><td class="px-4 py-3 font-mono font-bold text-pm-text">{{ $lap->lap_number }}</td><td class="px-4 py-3 font-mono font-black text-pm-accent-text">{{ $formatMs($lap->lap_time_ms) }}</td><td class="px-4 py-3 font-mono text-xs text-pm-muted">@forelse(($lap->sector_times_ms ?? []) as $sector => $ms)S{{ $sector }} {{ $formatMs((int)$ms) }}@if(!$loop->last) · @endif @empty—@endforelse</td></tr>@empty<tr><td colspan="4" class="px-4 py-4 text-xs text-pm-muted">{{ $import->original_filename }}: {{ $it ? 'nessun giro codificato nel file' : 'no encoded laps in file' }}</td></tr>@endforelse @endforeach</tbody></table></div></section>
                </div>
            @else
                <x-pitmetric.empty-state :title="$it ? 'Importa la prima acquisizione' : 'Import your first acquisition'" :description="$it ? 'PitMetric conserverà il file originale e normalizzerà i canali per confrontarli qui.' : 'PitMetric will keep the source file and normalize channels for comparison here.'" />
            @endif
        </div>
    </div>

    @if ($selectedImports->isNotEmpty())
        <script type="application/json" id="telemetry-chart-data">{!! \Illuminate\Support\Js::encode(['series' => $series, 'channels' => $availableChannels]) !!}</script>
    @endif
</x-layouts::app>
