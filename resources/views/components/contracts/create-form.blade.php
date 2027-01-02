@props(['drivers' => collect(), 'vehicles', 'championships', 'driver' => null, 'dialog' => 'create-contract'])
@php
    $cockpit = $driver !== null;
    $modalOld = static fn (string $key, mixed $default = null): mixed => old('_pm_dialog') === $dialog ? old($key, $default) : $default;
@endphp
<form action="{{ route('contracts.store') }}" method="POST" class="grid min-w-0 gap-4 sm:grid-cols-2" data-pm-cockpit-contract-form
    @if ($cockpit)
        data-pm-contract-availability="{{ route('contracts.availability') }}"
        data-pm-pending="{{ __('driver-cockpit.availability_pending') }}"
        data-pm-ready="{{ __('driver-cockpit.availability_ready') }}"
        data-pm-invalid="{{ __('driver-cockpit.availability_invalid') }}"
        data-pm-error="{{ __('driver-cockpit.availability_error') }}"
        data-pm-conflict="{{ __('driver-cockpit.availability_driver') }}"
        data-pm-none="{{ __('driver-cockpit.availability_none') }}"
        data-pm-unavailable="{{ __('driver-cockpit.availability_booked') }}"
        data-pm-selection="{{ __('driver-cockpit.availability_selection') }}"
    @endif>
    @csrf
    <input type="hidden" name="_pm_dialog" value="{{ $dialog }}">
    @if ($cockpit)
        <input type="hidden" name="from_cockpit" value="1">
        <input type="hidden" name="driver_id" value="{{ $driver->id }}">
        <div class="rounded-lg border border-pm-border bg-pm-subtle p-3 sm:col-span-2">
            <p class="text-sm text-pm-text-secondary">{{ __('prints.driver') }}</p>
            <p class="font-semibold [overflow-wrap:anywhere]">{{ $driver->display_name }}</p>
        </div>
    @else
        <label class="grid min-w-0 gap-2"><span class="pm-label">{{ __('prints.driver') }}</span><select name="driver_id" class="pm-input" required><option value="">{{ __('contracts.choose') }}</option>@foreach ($drivers->whereNull('deleted_at')->where('status', 'active') as $option)<option value="{{ $option->id }}" @selected((string) $modalOld('driver_id') === (string) $option->id)>{{ $option->display_name }}</option>@endforeach</select></label>
    @endif
    <label class="grid min-w-0 gap-2"><span class="pm-label">{{ __('contracts.season') }}</span><input name="season" class="pm-input" value="{{ $modalOld('season', now()->format('Y')) }}" maxlength="40" required></label>
    <label class="grid min-w-0 gap-2"><span class="pm-label">{{ __('contracts.initial') }}</span><input name="initial_races" class="pm-input" type="number" min="1" max="10000" value="{{ $modalOld('initial_races', 5) }}" required></label>
    <label class="grid min-w-0 gap-2"><span class="pm-label">{{ __('contracts.start') }}</span><input name="starts_on" type="date" class="pm-input" value="{{ $modalOld('starts_on', now()->startOfYear()->toDateString()) }}" required></label>
    <label class="grid min-w-0 gap-2"><span class="pm-label">{{ __('contracts.end') }}</span><input name="ends_on" type="date" class="pm-input" value="{{ $modalOld('ends_on', now()->endOfYear()->toDateString()) }}" required></label>
    <label class="grid min-w-0 gap-2 {{ $cockpit ? 'sm:col-span-2' : '' }}">
        <span class="pm-label">{{ __('contracts.primary') }}</span>
        <select name="vehicle_id" class="pm-input" required><option value="">{{ __('contracts.choose') }}</option>@foreach ($vehicles->whereNull('deleted_at')->where('status', 'active') as $option)<option value="{{ $option->id }}" @selected((string) $modalOld('vehicle_id') === (string) $option->id)>{{ $option->name }}</option>@endforeach</select>
        @if ($cockpit)
            <span class="min-h-12 text-sm leading-5 text-pm-text-secondary" role="status" aria-live="polite" data-pm-availability-status data-state="unchecked">{{ __('driver-cockpit.period_check') }}</span>
        @endif
    </label>
    <label class="grid min-w-0 gap-2 sm:col-span-2"><span class="pm-label">{{ __('championship.title') }}</span><select class="pm-input" name="championship_id"><option value="">{{ __('contracts.no_championship') }}</option>@foreach ($championships as $championship)<option value="{{ $championship->id }}" @selected((string) $modalOld('championship_id') === (string) $championship->id)>{{ $championship->name }} · {{ $championship->season }}</option>@endforeach</select></label>
    <label class="grid min-w-0 gap-2 sm:col-span-2"><span class="pm-label">{{ __('prints.notes') }}</span><textarea name="notes" class="pm-input" maxlength="2000">{{ $modalOld('notes') }}</textarea></label>
    <button class="pm-race-button sm:col-span-2" type="submit">{{ $cockpit ? __('driver-cockpit.confirm_contract') : __('Save') }}</button>
</form>
