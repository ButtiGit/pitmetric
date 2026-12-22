@php
    $it = app()->getLocale() === 'it';
    $user = auth()->user();
    $operational = $user->hasDatabaseAccess() || $user->can('manage-updates');
    $manage = $user->hasManagerAccess() || $user->can('manage-updates');
    $areas = [
        [
            'label' => $it ? 'Pista e gare' : 'Track & races',
            'items' => [
                ['events.index', ['events.*'], __('demo.nav.events'), true],
                ['sessions.index', ['sessions.*'], __('demo.nav.sessions'), true],
                ['circuits.index', ['circuits.*'], __('demo.nav.circuits'), true],
                ['championships.index', ['championships.*'], __('championship.title'), $operational],
                ['tasks.index', ['tasks.*'], __('tasks.title'), $operational],
            ],
        ],
        [
            'label' => $it ? 'Garage e tecnica' : 'Garage & technical',
            'items' => [
                ['garage.index', ['garage.*'], 'Garage', true],
                ['components.index', ['components.*', 'component-installations.*'], __('demo.nav.components'), true],
                ['configurations.index', ['configurations.*'], __('demo.nav.configurations'), true],
                ['setups.index', ['setups.*'], 'Setup', true],
                ['maintenance.index', ['maintenance.*'], __('demo.nav.maintenance'), true],
            ],
        ],
        [
            'label' => $it ? 'Analisi e dati' : 'Data & analysis',
            'items' => [
                ['timing.index', ['timing.*'], $it ? 'Tempi' : 'Timing', true],
                ['telemetry.index', ['telemetry.*'], $it ? 'Telemetria' : 'Telemetry', true],
                ['insights.index', ['insights.*'], $it ? 'Report e analisi' : 'Reports & analysis', $manage],
            ],
        ],
        [
            'label' => $it ? 'Organizzazione' : 'Organisation',
            'items' => [
                ['expenses.index', ['expenses.*'], __('demo.nav.expenses'), true],
                ['calendar.index', ['calendar.*'], $it ? 'Calendario' : 'Calendar', $operational],
                ['contracts.index', ['contracts.*'], __('contracts.title'), app(\App\Services\WorkspaceContext::class)->isContractsReady()],
                ['team.index', ['team.*'], 'Team', $manage],
                ['control-center.index', ['control-center.*'], 'Control Center', $manage && $user->can('team-manage')],
            ],
        ],
    ];
    $activeArea = collect($areas)->first(fn ($area) => collect($area['items'])->contains(fn ($item) => $item[3] && request()->routeIs(...$item[1])));
@endphp

@if ($activeArea)
    <div data-pm-area-nav-shell>
        <nav data-pm-area-nav aria-label="{{ $activeArea['label'] }}" class="mx-4 flex min-w-0 flex-col gap-2 rounded-xl border border-pm-border bg-pm-surface p-3 sm:mx-6 lg:mx-8">
            <p class="px-2 text-xs font-semibold text-pm-text-secondary">{{ $activeArea['label'] }}</p>
            <div data-pm-area-links class="flex flex-wrap gap-1">
                @foreach ($activeArea['items'] as [$routeName, $patterns, $label, $allowed])
                    @if ($allowed)
                        @php($active = request()->routeIs(...$patterns))
                        <a href="{{ route($routeName) }}" @if ($active) aria-current="page" @endif
                            class="inline-flex min-h-11 items-center rounded-lg border px-3 py-2 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pm-accent {{ $active ? 'border-pm-accent/40 bg-pm-accent-subtle text-pm-text' : 'border-transparent text-pm-text-secondary hover:bg-pm-hover hover:text-pm-text' }}">
                            {{ $label }}
                        </a>
                    @endif
                @endforeach
            </div>
        </nav>
    </div>
@endif
