<x-layouts::app :title="__('Sessions')">
    @php
        $it = app()->getLocale() === 'it';
        $formatUsage = static function (int $value, \App\Models\UsageMetricType $metric): string {
            return match ($metric->key) {
                'distance' => number_format($value / 1000, 1, ',', '.').' km',
                'runtime' => number_format($value / 3600, 1, ',', '.').' h',
                default => number_format($value, 0, ',', '.').' '.$metric->display_unit,
            };
        };
        $selectedVersion = $defaults['configuration_version_id'];
        $selectedSetup = $defaults['technical_setup_id'];
        $selectedLayout = $defaults['circuit_layout_id'];
        $selectedType = $defaults['session_type'];
        $weatherTab = $weatherReady && (request()->query('tab') === 'weather' || (request()->query('tab') !== 'data' && request()->filled('weather_session')));
        $pageQuery = $listFilters->queryParameters();
        if ($sessions->currentPage() > 1) {
            $pageQuery['page'] = $sessions->currentPage();
        }
        if ($relatedVehicle) {
            $pageQuery['vehicle_id'] = $relatedVehicle->id;
        }
        if (request()->integer('record') > 0) {
            $pageQuery['record'] = request()->integer('record');
        }
        $dataUrl = route('sessions.index', $pageQuery);
        $weatherUrl = route('sessions.index', array_merge($pageQuery, ['tab' => 'weather'], $weatherSession ? ['weather_session' => $weatherSession->id] : []));
    @endphp

    <div class="pitmetric-app {{ $weatherTab ? '' : 'pm-mobile-page-with-dock' }} min-h-full w-full bg-pm-page px-4 py-5 sm:px-6 lg:px-8 lg:py-7">
        <div class="mx-auto w-full max-w-[1360px] space-y-5">

            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div><x-pitmetric.page-header :title="$it ? 'Sessioni in pista' : 'Track sessions'" :description="$weatherTab ? ($it ? 'Consulta e registra le condizioni meteorologiche associate alle sessioni.' : 'View and record weather conditions associated with sessions.') : ($it ? 'Registra giri, durata e distanza. Utilizzo dei componenti e costi si aggiornano insieme alla sessione.' : 'Record laps, duration and distance. Component usage and costs update with the session.')" /></div>
                @unless ($weatherTab)
                <x-crud-modal id="record-session" :title="$it ? 'Registra sessione' : 'Record session'" :description="$it ? 'Scegli build componenti e setup tecnico. Se non selezioni un setup, PitMetric usa l’ultimo profilo attivo del mezzo e lo fotografa nello storico.' : 'Choose component build and technical setup. If no setup is selected, PitMetric uses the vehicle’s latest active profile and snapshots it into history.'" :trigger="$it ? '+ Registra sessione' : '+ Record session'" trigger-class="hidden sm:inline-flex pm-race-button" size="max-w-5xl">
                    @can('team-write')<form data-pm-draft method="POST" action="{{ route('sessions.store') }}" class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        @csrf
                        <label class="grid gap-2 xl:col-span-2"><span class="pm-label">{{ $it ? 'Configurazione componenti' : 'Component configuration' }}</span><select class="pm-input" name="configuration_version_id" data-pm-vehicle-options required><option value="">{{ $it ? 'Seleziona configurazione' : 'Select configuration' }}</option>@foreach ($versions as $version)<option value="{{ $version->id }}" data-vehicle-id="{{ $version->configuration->vehicle_id }}" @selected((string) $selectedVersion === (string) $version->id)>{{ $version->configuration->vehicle->name }} · {{ $version->configuration->name }} v{{ $version->version_number }} · {{ $version->components->count() }} {{ $it ? 'componenti' : 'components' }}</option>@endforeach</select></label>
                        <label class="grid gap-2 xl:col-span-2"><span class="pm-label">{{ $it ? 'Setup tecnico' : 'Technical setup' }}</span><select class="pm-input" name="technical_setup_id" data-pm-vehicle-options><option value="">{{ $it ? 'Automatico · ultimo setup attivo del mezzo' : 'Automatic · latest active vehicle setup' }}</option>@foreach ($setups->groupBy('vehicle_id') as $vehicleSetups)<optgroup label="{{ $vehicleSetups->first()->vehicle->name }}">@foreach ($vehicleSetups as $setup)<option value="{{ $setup->id }}" data-vehicle-id="{{ $setup->vehicle_id }}" @selected((string) $selectedSetup === (string) $setup->id)>{{ $setup->name }}</option>@endforeach</optgroup>@endforeach</select><span class="text-xs text-pm-muted"><a class="font-semibold text-pm-accent hover:underline" href="{{ route('setups.index') }}">{{ $it ? 'Gestisci setup tecnici' : 'Manage technical setups' }}</a></span></label>
                        <label class="grid gap-2 xl:col-span-2"><span class="pm-label">{{ $it ? 'Circuito / layout' : 'Circuit / layout' }}</span><select class="pm-input" name="circuit_layout_id"><option value="">{{ $it ? 'Nessun circuito' : 'No circuit' }}</option>@foreach ($layouts as $layout)<option value="{{ $layout->id }}" @selected((string) $selectedLayout === (string) $layout->id)>{{ $layout->circuit->name }} · {{ $layout->name }} · {{ number_format($layout->length_meters, 0, ',', '.') }} m</option>@endforeach</select></label>
                        <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Tipo sessione' : 'Session type' }}</span><select class="pm-input" name="session_type" required>@foreach (['practice' => 'Practice', 'qualifying' => 'Qualifying', 'heat' => 'Heat', 'prefinal' => 'Prefinal', 'final' => 'Final', 'race' => 'Race', 'test' => 'Test'] as $value => $label)<option value="{{ $value }}" @selected($selectedType === $value)>{{ $label }}</option>@endforeach</select></label>
                        <x-pitmetric.previous-values :sources="$previousValues" context="configuration_version_id" context-key="vehicleId" :fields="['technical_setup_id', 'circuit_layout_id', 'session_type']" :button-label="__('workspace-prefill.session_button')" :source-label="__('workspace-prefill.session_source')" :empty-label="__('workspace-prefill.session_empty')" class="md:col-span-2 xl:col-span-4" />
                        <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Data e ora' : 'Date and time' }}</span><input class="pm-input" name="started_at" type="datetime-local" required value="{{ $defaults['started_at'] }}"></label>
                        <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Giri completati' : 'Completed laps' }}</span><input class="pm-input" name="completed_laps" type="number" inputmode="numeric" min="0" max="10000" step="1"></label>
                        <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Durata (min)' : 'Duration (min)' }}</span><input class="pm-input" name="duration_minutes" type="number" inputmode="decimal" min="0" max="1440" step="0.1"></label>
                        <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Distanza manuale (km)' : 'Manual distance (km)' }}</span><input class="pm-input" name="distance_override_km" type="number" inputmode="decimal" min="0" max="100000" step="0.001"><span class="text-xs text-pm-muted">{{ $it ? 'Lascia vuoto per usare lunghezza layout × giri.' : 'Leave empty to use layout length × laps.' }}</span></label>
                        <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Costo sessione (€)' : 'Session cost (€)' }}</span><input class="pm-input" name="session_cost" type="number" inputmode="decimal" min="0" max="1000000" step="0.01"><span class="text-xs text-pm-muted">{{ $it ? 'Opzionale · registrato automaticamente nei Costi' : 'Optional · automatically recorded in Expenses' }}</span></label>
                        <label class="grid gap-2 md:col-span-2"><span class="pm-label">{{ $it ? 'Descrizione costo' : 'Cost description' }}</span><input class="pm-input" name="cost_description" maxlength="180" placeholder="{{ $it ? 'Noleggio pista / iscrizione' : 'Track rental / entry fee' }}"></label>
                        <label class="grid gap-2 md:col-span-2 xl:col-span-4"><span class="pm-label">{{ $it ? 'Note' : 'Notes' }}</span><textarea class="pm-input min-h-20" name="notes" maxlength="4000"></textarea></label>
                        <div class="md:col-span-2 xl:col-span-4 flex justify-end"><button class="pm-race-button" type="submit" @disabled($versions->isEmpty())>{{ $it ? 'Registra sessione' : 'Record session' }}</button></div>
                    </form>@endcan
                </x-crud-modal>
                @endunless
            </div>

            @if (session('status'))<x-pitmetric.feedback variant="success">{{ session('status') }}</x-pitmetric.feedback>@endif
            @if ((int) session('maintenance_attention', 0) > 0)<div class="rounded-xl border border-pm-warning/30 bg-pm-warning-subtle px-4 py-3 text-sm font-semibold text-pm-warning">{{ $it ? session('maintenance_attention').' interventi richiedono attenzione dopo l’aggiornamento utilizzo.' : session('maintenance_attention').' maintenance items need attention after usage was updated.' }} <a href="{{ route('maintenance.index') }}" class="underline">{{ $it ? 'Apri manutenzione' : 'Open maintenance' }}</a></div>@endif
            @if ($errors->any())<x-pitmetric.feedback variant="danger" :title="__('workflow.validation_failed')" data-pm-page-errors><ul class="mt-1 list-disc space-y-1 ps-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></x-pitmetric.feedback>@endif

            <x-pitmetric.related-vehicle-filter :vehicle="$relatedVehicle" route-name="sessions.index" />
            <x-pitmetric.list-filters :filters="$listFilters" route-name="sessions.index" filter-label="session_type" :vehicles="$filterVehicles" :selected-vehicle="$relatedVehicle" :count="$sessions->total()" />

            @if ($weatherReady)
                <nav data-pm-session-tabs aria-label="{{ $it ? 'Sezioni sessioni' : 'Session sections' }}" class="grid grid-cols-2 gap-2 rounded-2xl border border-pm-border bg-pm-surface p-2">
                    <a href="{{ $dataUrl }}" @unless ($weatherTab) aria-current="page" @endunless
                        class="flex min-h-12 min-w-0 items-center justify-center gap-2 rounded-xl border px-3 py-3 text-center text-sm font-bold transition focus-visible:outline-2 focus-visible:outline-pm-accent {{ ! $weatherTab ? 'border-pm-accent/40 bg-pm-accent-subtle text-pm-text' : 'border-transparent text-pm-text-secondary hover:bg-pm-hover hover:text-pm-text' }}">
                        <flux:icon.clipboard-document-list class="size-5 shrink-0" />
                        <span>{{ $it ? 'Dati sessioni' : 'Session data' }}</span>
                    </a>
                    <a href="{{ $weatherUrl }}" @if ($weatherTab) aria-current="page" @endif
                        class="flex min-h-12 min-w-0 items-center justify-center gap-2 rounded-xl border px-3 py-3 text-center text-sm font-bold transition focus-visible:outline-2 focus-visible:outline-pm-accent {{ $weatherTab ? 'border-pm-accent/40 bg-pm-accent-subtle text-pm-text' : 'border-transparent text-pm-text-secondary hover:bg-pm-hover hover:text-pm-text' }}">
                        <flux:icon.cloud class="size-5 shrink-0" />
                        <span>{{ $it ? 'Meteo' : 'Weather' }}</span>
                    </a>
                </nav>
            @endif

            @if ($weatherTab)
                <div data-pm-session-weather-tab>
                    @include('sessions.partials.weather-panel')
                </div>
            @else
            <section class="pm-mobile-stat-strip grid gap-3 sm:grid-cols-3" aria-label="{{ $it ? 'Stato manutenzione' : 'Maintenance status' }}">
                <article class="pm-stat-card"><p class="text-[11px] font-semibold uppercase tracking-[0.12em] text-pm-muted">{{ $it ? 'Scaduti' : 'Overdue' }}</p><p class="mt-3 text-3xl font-black text-pm-danger">{{ $maintenanceSummary['overdue'] }}</p></article>
                <article class="pm-stat-card"><p class="text-[11px] font-semibold uppercase tracking-[0.12em] text-pm-muted">{{ $it ? 'In scadenza' : 'Due soon' }}</p><p class="mt-3 text-3xl font-black text-pm-warning">{{ $maintenanceSummary['due_soon'] }}</p></article>
                <article class="pm-stat-card"><p class="text-[11px] font-semibold uppercase tracking-[0.12em] text-pm-muted">{{ $it ? 'Piani OK' : 'Schedules OK' }}</p><p class="mt-3 text-3xl font-black text-pm-success">{{ $maintenanceSummary['ok'] }}</p></article>
            </section>

            @if ($attentionSchedules->isNotEmpty())
                <section class="pm-panel border-pm-warning/25 p-5 sm:p-6">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><p class="text-[11px] font-bold uppercase tracking-[0.12em] text-pm-warning">{{ $it ? 'Prima di girare' : 'Before running' }}</p><h2 class="mt-2 text-lg font-black text-pm-text">{{ $it ? 'Controlla gli interventi in attenzione' : 'Check maintenance items needing attention' }}</h2></div><a href="{{ route('maintenance.index') }}" class="pm-ghost-button">{{ $it ? 'Apri manutenzione' : 'Open maintenance' }}</a></div>
                    <div class="mt-4 grid gap-2 md:grid-cols-2 xl:grid-cols-3">
                        @foreach ($attentionSchedules->take(6) as $schedule)
                            @php
                                $state = $maintenanceStates[$schedule->getKey()]['status'] ?? 'untracked';
                            @endphp
                            <div class="rounded-xl border border-pm-border bg-pm-subtle p-3"><div class="flex items-start justify-between gap-3"><div><p class="font-bold text-pm-text">{{ $schedule->tracker->component->name }}</p><p class="mt-1 text-xs text-pm-muted">{{ $schedule->name }}</p></div><x-pitmetric.status-badge :label="$state" :variant="$state === 'overdue' ? 'danger' : 'warning'" /></div></div>
                        @endforeach
                    </div>
                </section>
            @endif

            <section id="session-history" class="space-y-3 scroll-mt-20">
                @if (request()->integer('record') > 0)
                    <a class="pm-ghost-button" href="{{ route('sessions.index', $relatedVehicle ? ['vehicle_id' => $relatedVehicle->id] : []) }}">{{ __('workspace-search.all_sessions') }}</a>
                @endif
                @forelse ($sessions as $session)
                    @php
                        $snapshot = $session->setupSnapshot;
                        $snapshotValues = collect($snapshot?->values ?? [])->take(6);
                    @endphp
                    <article id="session-{{ $session->id }}" class="pm-panel scroll-mt-28 target:border-pm-accent p-5 sm:p-6 {{ (string) request('recorded') === (string) $session->id ? 'border-pm-accent/40' : '' }}">
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                            <div><div class="flex flex-wrap items-center gap-2"><h2 class="font-black text-pm-text"><x-pitmetric.related-record-link :record="$session->vehicle" route-name="garage.index" anchor="vehicle-">{{ $session->vehicle->name }}</x-pitmetric.related-record-link></h2><x-pitmetric.status-badge :label="$session->status" variant="success" />@if ((string) request('recorded') === (string) $session->id)<span class="text-[10px] font-black uppercase tracking-[0.1em] text-pm-accent">{{ $it ? 'Appena registrata' : 'Just recorded' }}</span>@endif</div><p class="mt-1 text-sm text-pm-text-secondary"><x-pitmetric.related-record-link :record="$session->configurationVersion->configuration" route-name="configurations.index" anchor="configuration-">{{ $session->configurationVersion->configuration->name }} v{{ $session->configurationVersion->version_number }}</x-pitmetric.related-record-link> · {{ ucfirst($session->session_type) }}</p><p class="mt-1 text-xs text-pm-muted">{{ $session->started_at?->format('d/m/Y H:i') }}@if ($session->circuitLayout) · <x-pitmetric.related-record-link :record="$session->circuitLayout->circuit" route-name="circuits.index" anchor="circuit-" :include-archived="true">{{ $session->circuitLayout->circuit->name }}</x-pitmetric.related-record-link> / {{ $session->circuitLayout->name }}@endif</p></div>
                            <div class="flex flex-wrap gap-2">@foreach ($session->usageValues as $usageValue)<span class="rounded-lg border border-pm-border bg-pm-subtle px-3 py-2 font-mono text-xs font-bold text-pm-text">{{ $usageValue->metric->name }}: {{ $formatUsage($usageValue->value, $usageValue->metric) }}</span>@endforeach</div>
                        </div>

                        <div class="mt-3 flex flex-wrap gap-2">
                            @if ($session->raceEvent && ! $session->raceEvent->trashed())
                                <a class="pm-ghost-button" data-pm-related-record href="{{ route('events.show', $session->raceEvent) }}">{{ __('related-records.weekend') }}: {{ $session->raceEvent->name }}</a>
                            @endif
                            @if ($session->event_entry_id)<a class="pm-ghost-button" href="{{ route('prints.checklist', $session->event_entry_id) }}" target="_blank" rel="noopener">{{ __('checklist.title') }}</a>@endif
                            <a class="pm-ghost-button" href="{{ route('prints.session', $session) }}" target="_blank" rel="noopener">{{ __('prints.print') }}</a>
                            @if ($weatherReady)
                                <a class="pm-ghost-button inline-flex items-center gap-2" href="{{ route('sessions.index', array_merge($pageQuery, ['tab' => 'weather', 'weather_session' => $session->id])) }}">
                                    <flux:icon.cloud class="size-4 shrink-0" />
                                    {{ $it ? 'Meteo sessione' : 'Session weather' }}
                                </a>
                            @endif
                            @if ($session->vehicle->category === 'kart')<a class="pm-ghost-button" href="{{ route('prints.tyres', $session) }}" target="_blank" rel="noopener">{{ __('prints.titles.tyres') }}</a>@endif
                        </div>
<div class="mt-3"><p class="whitespace-pre-wrap text-sm text-pm-text-secondary">{{ $session->notes }}</p><x-pitmetric.record-editor id="edit-session-{{ $session->id }}" :title="$it ? 'Modifica note' : 'Edit notes'" :trigger="$it ? 'Modifica note' : 'Edit notes'" :action="route('sessions.update', $session)">
<label class="grid gap-2 sm:col-span-2"><span class="pm-label">Note</span><textarea class="pm-input min-h-24" name="notes" maxlength="4000">{{ $session->notes }}</textarea></label>
</x-pitmetric.record-editor>
</div>
                        <div class="mt-4 rounded-xl border border-pm-border bg-pm-subtle p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2"><div><p class="text-[10px] font-black uppercase tracking-[0.12em] text-pm-accent">{{ $it ? 'Setup utilizzato' : 'Setup used' }}</p><p class="mt-1 text-sm font-bold text-pm-text">{{ $snapshot?->name ?? ($it ? 'Setup non disponibile' : 'Setup unavailable') }}</p></div>@if ($snapshot)<span class="text-xs text-pm-muted">{{ $it ? 'Catturato' : 'Captured' }} {{ $snapshot->captured_at?->format('d/m/Y H:i') }}</span>@endif</div>
                            @if ($snapshot?->technicalSetup && ! $snapshot->technicalSetup->trashed())
                                <p class="mt-2 text-xs"><x-pitmetric.related-record-link :record="$snapshot->technicalSetup" route-name="setups.index" anchor="setup-">{{ __('related-records.current_setup') }}</x-pitmetric.related-record-link></p>
                            @endif
                            @if ($snapshotValues->isNotEmpty())
                                <div class="mt-3 flex flex-wrap gap-2">
                                    @foreach ($snapshotValues as $key => $value)
                                        @php
                                            $definition = \App\Models\TechnicalSetup::FIELD_DEFINITIONS[$key] ?? ['label' => $key, 'unit' => ''];
                                        @endphp
                                        <span class="rounded-lg border border-pm-border bg-pm-panel px-2.5 py-1.5 text-xs text-pm-text-secondary"><strong class="text-pm-text">{{ $definition['label'] }}</strong> · {{ $value }}{{ $definition['unit'] !== '' ? ' '.$definition['unit'] : '' }}</span>
                                    @endforeach
                                    @if (count($snapshot?->values ?? []) > 6)<span class="px-2.5 py-1.5 text-xs font-bold text-pm-muted">+{{ count($snapshot->values) - 6 }}</span>@endif
                                </div>
                            @else
                                <p class="mt-2 text-xs text-pm-muted">{{ $it ? 'Snapshot storico senza parametri tecnici specificati.' : 'Historical snapshot with no technical parameters specified.' }}</p>
                            @endif
                        </div>

                        @if ($tyreReadingsReady && $session->vehicle->category === 'kart')
                            @php
                                $corners = ['fl' => 'Ant. SX', 'fr' => 'Ant. DX', 'rl' => 'Post. SX', 'rr' => 'Post. DX'];
                                $setupCold = collect($corners)->mapWithKeys(fn ($label, $corner) => [$corner => $snapshot?->values['tyre_pressure_'.$corner] ?? null])->all();
                                $measuredCold = $session->tyreReadings->where('phase', 'cold')->reverse()->reduce(fn ($pressures, $reading) => array_replace($pressures, $reading->pressures), []);
                                $hotPressures = $session->tyreReadings->where('phase', 'hot')->reverse()->reduce(fn ($pressures, $reading) => array_replace($pressures, $reading->pressures), []);
                                $coldPressures = array_replace($setupCold, $measuredCold);
                            @endphp
                            <section class="mt-4 rounded-xl border border-pm-border bg-pm-subtle p-4">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div><p class="text-[10px] font-black uppercase tracking-[0.12em] text-pm-accent">KART · {{ $it ? 'PNEUMATICI' : 'TYRES' }}</p><h3 class="mt-1 text-sm font-bold text-pm-text">{{ $it ? 'Pressioni a freddo / a caldo' : 'Cold / hot pressures' }}</h3></div>
                                    @can('update', $session)
                                        <x-crud-modal id="add-tyre-reading-{{ $session->id }}" :title="$it ? 'Registra pressioni kart' : 'Record kart pressures'" :trigger="$it ? '+ Registra pressioni' : '+ Record pressures'" trigger-class="pm-ghost-button" size="max-w-lg">
                                            <form method="POST" action="{{ route('sessions.tyre-readings.store', $session) }}" class="grid gap-3 sm:grid-cols-2">
                                                @csrf
                                                <label class="grid gap-1.5 sm:col-span-2"><span class="pm-label">{{ $it ? 'Misurazione' : 'Measurement' }}</span><select class="pm-input" name="phase"><option value="hot">{{ $it ? 'A caldo · dopo la sessione' : 'Hot · after session' }}</option><option value="cold">{{ $it ? 'A freddo' : 'Cold' }}</option></select></label>
                                                @foreach (['fl' => 'FL', 'fr' => 'FR', 'rl' => 'RL', 'rr' => 'RR'] as $corner => $label)
                                                    <label class="grid gap-1.5"><span class="pm-label">{{ $label }} · bar</span><input class="pm-input" name="pressure_{{ $corner }}" type="number" min="0.1" max="10" step="0.01" inputmode="decimal" placeholder="—"></label>
                                                @endforeach
                                                <label class="grid gap-1.5 sm:col-span-2"><span class="pm-label">{{ $it ? 'Data e ora misura' : 'Measurement time' }}</span><input class="pm-input" name="measured_at" type="datetime-local" value="{{ now()->format('Y-m-d\TH:i') }}"></label>
                                                <label class="grid gap-1.5 sm:col-span-2"><span class="pm-label">{{ $it ? 'Note opzionali' : 'Optional notes' }}</span><textarea class="pm-input min-h-16" name="notes" maxlength="1000"></textarea></label>
                                                <p class="text-xs text-pm-muted sm:col-span-2">{{ $it ? 'Compila solo i valori misurati. Lo snapshot del setup non cambia.' : 'Enter only measured values. The setup snapshot stays unchanged.' }}</p>
                                                <div class="flex justify-end sm:col-span-2"><button class="pm-race-button" type="submit">{{ $it ? 'Salva misurazione' : 'Save measurement' }}</button></div>
                                            </form>
                                        </x-crud-modal>
                                    @endcan
                                </div>
                                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                    @foreach (['cold' => $coldPressures, 'hot' => $hotPressures] as $phase => $pressures)
                                        <div class="rounded-lg border border-pm-border bg-pm-panel p-3">
                                            <p class="text-xs font-bold text-pm-text">{{ $phase === 'cold' ? ($it ? 'A freddo' : 'Cold') : ($it ? 'A caldo' : 'Hot') }}</p>
                                            <div class="mt-2 grid grid-cols-2 gap-2">
                                                @foreach ($corners as $corner => $label)
                                                    <div><span class="block text-[10px] text-pm-muted">{{ $label }}</span><strong class="font-mono text-sm text-pm-text">{{ isset($pressures[$corner]) ? number_format((float) $pressures[$corner], 2, ',', '.') . ' bar' : '—' }}</strong>
                                                        @if ($phase === 'hot' && isset($pressures[$corner], $coldPressures[$corner]))
                                                            <span class="block text-[10px] text-pm-muted">{{ sprintf('%+.2f', (float) $pressures[$corner] - (float) $coldPressures[$corner]) }} bar</span>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                                @if ($session->tyreReadings->isNotEmpty())
                                    <details class="mt-3 text-xs text-pm-text-secondary"><summary class="cursor-pointer font-semibold">{{ $it ? 'Storico misurazioni' : 'Measurement history' }} · {{ $session->tyreReadings->count() }}</summary>
                                        <ul class="mt-2 space-y-2">
                                            @foreach ($session->tyreReadings as $reading)
                                                <li class="rounded-lg border border-pm-border bg-pm-panel p-3">
                                                    <strong class="text-pm-text">{{ $reading->phase === 'hot' ? ($it ? 'Caldo' : 'Hot') : ($it ? 'Freddo' : 'Cold') }} · {{ $reading->measured_at->format('d/m/Y H:i') }}</strong>
                                                    <p class="mt-1 font-mono">@foreach ($reading->pressures as $corner => $value){{ strtoupper($corner) }} {{ number_format((float) $value, 2, ',', '.') }} bar{{ ! $loop->last ? ' · ' : '' }}@endforeach</p>
                                                    @if ($reading->notes)<p class="mt-1 whitespace-pre-wrap">{{ $reading->notes }}</p>@endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @endif
                            </section>
                        @endif
                    </article>
                @empty
                    @if ($listFilters->isFiltered())
                        <x-pitmetric.empty-state :title="__('list-filters.no_matches')" :description="__('list-filters.no_matches_help')" />
                    @else
                    <x-pitmetric.empty-state :title="$it ? 'Nessuna sessione' : 'No sessions'" :description="$it ? 'Crea una configurazione, prepara un setup tecnico e registra la prima sessione. PitMetric collegherà automaticamente componenti, setup, utilizzo, manutenzione e costi.' : 'Create a configuration, prepare a technical setup and record the first session. PitMetric will automatically connect components, setup, usage, maintenance and costs.'" />
                    @endif
                @endforelse
            </section>
            @endif
            {{ $sessions->links() }}
        </div>

        @unless ($weatherTab)
            @include('sessions.partials.mobile-actions')
        @endunless
    </div>
</x-layouts::app>
