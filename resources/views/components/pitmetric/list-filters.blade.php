@props(['filters', 'routeName', 'filterLabel' => 'status', 'filterLabels' => [], 'vehicles' => null, 'selectedVehicle' => null, 'count' => null])

<form method="GET" action="{{ route($routeName) }}" class="pm-panel grid min-w-0 gap-3 p-4 sm:grid-cols-2 xl:flex xl:flex-wrap xl:items-end" data-pm-list-filters>
    <label class="grid min-w-0 gap-1 xl:flex-1">
        <span class="pm-label">{{ __('list-filters.search') }}</span>
        <input type="search" class="pm-input min-w-0 w-full" name="q" maxlength="120" value="{{ $filters->search }}" placeholder="{{ __('list-filters.search_placeholder') }}">
    </label>
    @if ($vehicles !== null)
        <label class="grid min-w-0 gap-1 xl:max-w-52">
            <span class="pm-label">{{ __('list-filters.vehicle') }}</span>
            <select class="pm-input min-w-0 w-full" name="vehicle_id">
                <option value="">{{ __('list-filters.all') }}</option>
                @foreach ($vehicles as $vehicle)
                    <option value="{{ $vehicle->id }}" @selected((string) $selectedVehicle?->id === (string) $vehicle->id)>{{ $vehicle->name }}</option>
                @endforeach
            </select>
        </label>
    @endif
    @if ($filters->choices !== [])
        <label class="grid min-w-0 gap-1 xl:max-w-52">
            <span class="pm-label">{{ __('list-filters.'.$filterLabel) }}</span>
            <select class="pm-input min-w-0 w-full" name="filter">
                <option value="">{{ __('list-filters.all') }}</option>
                @foreach ($filters->choices as $choice)
                    <option value="{{ $choice }}" @selected($filters->filter === $choice)>{{ $filterLabels[$choice] ?? (\Illuminate\Support\Facades\Lang::has('list-filters.options.'.$choice) ? __('list-filters.options.'.$choice) : \Illuminate\Support\Str::headline($choice)) }}</option>
                @endforeach
            </select>
        </label>
    @endif
    <label class="grid min-w-0 gap-1 xl:max-w-52">
        <span class="pm-label">{{ __('list-filters.sort') }}</span>
        <select class="pm-input min-w-0 w-full" name="sort">
            @foreach (array_keys($filters->sorts) as $sort)
                <option value="{{ $sort }}" @selected($filters->sort === $sort)>{{ __('list-filters.sorts.'.$sort) }}</option>
            @endforeach
        </select>
    </label>
    <div class="flex flex-wrap items-center gap-2">
        <button type="submit" class="pm-race-button">{{ __('list-filters.apply') }}</button>
        <a class="pm-ghost-button" href="{{ route($routeName) }}">{{ __('list-filters.reset') }}</a>
    </div>
    @if ($count !== null)
        <p class="text-sm text-pm-muted sm:col-span-2 xl:basis-full" role="status">{{ __('list-filters.results', ['count' => $count]) }}</p>
    @endif
</form>

@if ($presetsReady ?? false)
    @php
        $presetParameters = $filters->queryParameters();
        if ($selectedVehicle !== null) {
            $presetParameters['vehicle_id'] = (string) $selectedVehicle->id;
        }
    @endphp
    <details class="pm-panel mt-2 min-w-0 p-4" data-pm-list-presets @if ($errors->has('preset_name') || session('list_preset_open') === $routeName) open @endif>
        <summary class="cursor-pointer font-semibold text-pm-text">{{ __('list-filters.presets.title') }} ({{ count($savedPresets) }})</summary>
        <div class="mt-3 grid min-w-0 gap-3">
            @foreach ($savedPresets as $preset)
                @php
                    $vehicleId = $preset['parameters']['vehicle_id'] ?? null;
                    $available = $vehicleId === null || ($vehicles !== null && $vehicles->contains('id', (int) $vehicleId));
                @endphp
                <div class="flex min-w-0 flex-wrap items-center justify-between gap-2 rounded-lg border border-pm-border bg-pm-subtle p-2">
                    @if ($available)
                        <a class="min-w-0 break-words text-sm font-semibold text-pm-accent hover:underline" href="{{ route($routeName, $preset['parameters']) }}">{{ $preset['name'] }}</a>
                    @else
                        <span class="min-w-0 break-words text-sm text-pm-muted">{{ $preset['name'] }} — {{ __('list-filters.presets.vehicle_unavailable') }}</span>
                    @endif
                    <form method="POST" action="{{ route('workspace.list-preferences.destroy', ['list' => $routeName, 'preset' => $preset['id']]) }}" onsubmit="return confirm(@js(__('list-filters.presets.confirm_remove')))">
                        @csrf
                        @method('DELETE')
                        <button class="pm-ghost-button" type="submit">{{ __('list-filters.presets.remove') }}</button>
                    </form>
                </div>
            @endforeach

            <form method="POST" action="{{ route('workspace.list-preferences.store', ['list' => $routeName]) }}" class="grid min-w-0 items-end gap-2 sm:flex sm:flex-wrap" data-pm-save-preset>
                @csrf
                @foreach ($presetParameters as $key => $value)
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endforeach
                <label class="grid min-w-0 flex-1 gap-1">
                    <span class="pm-label">{{ __('list-filters.presets.name') }}</span>
                    <input class="pm-input w-full min-w-0" name="preset_name" maxlength="50" value="{{ old('preset_name') }}" required>
                </label>
                <button class="pm-race-button" type="submit" @disabled(count($savedPresets) >= \App\Services\WorkspaceListPreferences::LIMIT)>{{ __('list-filters.presets.save') }}</button>
            </form>
            <p class="text-xs text-pm-muted">{{ __('list-filters.presets.hint', ['count' => \App\Services\WorkspaceListPreferences::LIMIT]) }}</p>
        </div>
    </details>
@endif
