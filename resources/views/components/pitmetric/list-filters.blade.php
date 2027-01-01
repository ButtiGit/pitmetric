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
