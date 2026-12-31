@props(['vehicle', 'routeName'])

@if ($vehicle)
    <div data-pm-vehicle-filter class="pm-panel flex flex-wrap items-center justify-between gap-3 p-4">
        <p class="min-w-0 text-sm text-pm-text-secondary">{{ __('related-records.filtered_vehicle') }}:
            <x-pitmetric.related-record-link :record="$vehicle" route-name="garage.index" anchor="vehicle-" class="font-bold">{{ $vehicle->name }}</x-pitmetric.related-record-link>
        </p>
        <a class="pm-ghost-button" href="{{ route($routeName) }}">{{ __('related-records.show_all') }}</a>
    </div>
@endif
