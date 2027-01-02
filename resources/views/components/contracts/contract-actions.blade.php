@props(['contract'])
@can('update', $contract)
    <x-crud-modal id="edit-contract" :title="__('contracts.edit')" :trigger="__('contracts.edit')" trigger-class="pm-ghost-button">
        <form method="POST" action="{{ route('contracts.update', $contract) }}" class="grid min-w-0 gap-4 sm:grid-cols-2" onsubmit="return confirm(@js(__('driver-cockpit.confirm_edit')))">@csrf @method('PUT')<input type="hidden" name="revision" value="{{ old('_pm_dialog') === 'edit-contract' ? (filter_var(old('revision'), FILTER_VALIDATE_INT) ?: 0) : $contract->revision }}">
            <p class="text-sm text-pm-muted sm:col-span-2">{{ __('contracts.terms') }}</p>
            <label class="grid min-w-0 gap-2"><span class="pm-label">{{ __('contracts.start') }}</span><input class="pm-input" name="starts_on" type="date" value="{{ $contract->starts_on->toDateString() }}" required></label>
            <label class="grid min-w-0 gap-2"><span class="pm-label">{{ __('contracts.end') }}</span><input class="pm-input" name="ends_on" type="date" value="{{ $contract->ends_on->toDateString() }}" required></label>
            <label class="grid min-w-0 gap-2 sm:col-span-2"><span class="pm-label">{{ __('prints.status') }}</span><select name="status" class="pm-input" required>@foreach (['active','suspended','completed'] as $state)<option value="{{ $state }}" @selected($contract->status === $state)>{{ __('contracts.states.'.$state) }}</option>@endforeach</select></label>
            <label class="grid min-w-0 gap-2 sm:col-span-2"><span class="pm-label">{{ __('prints.notes') }}</span><textarea class="pm-input" name="notes" maxlength="2000">{{ $contract->notes }}</textarea></label>
            <label class="grid min-w-0 gap-2 sm:col-span-2"><span class="pm-label">{{ __('contracts.reason') }}</span><textarea class="pm-input" name="reason" maxlength="1000" required></textarea></label>
            <button type="submit" class="pm-race-button min-h-11 sm:col-span-2">{{ __('Save') }}</button>
        </form>
    </x-crud-modal>
    @if ($contract->status !== 'completed')
        <x-crud-modal id="extend-contract" :title="__('contracts.extend')" :trigger="__('contracts.extend')" trigger-class="pm-ghost-button">
            <form method="POST" action="{{ route('contracts.extend', $contract) }}" class="grid min-w-0 gap-4" onsubmit="return confirm(@js(__('driver-cockpit.confirm_extension')))">@csrf<input type="hidden" name="revision" value="{{ old('_pm_dialog') === 'extend-contract' ? (filter_var(old('revision'), FILTER_VALIDATE_INT) ?: 0) : $contract->revision }}">
                <label class="grid min-w-0 gap-2"><span class="pm-label">{{ __('contracts.added') }}</span><input class="pm-input" type="number" name="added_races" min="1" max="10000" required></label>
                <label class="grid min-w-0 gap-2"><span class="pm-label">{{ __('contracts.end') }}</span><input class="pm-input" type="date" name="ends_on" value="{{ $contract->ends_on->toDateString() }}" min="{{ $contract->ends_on->toDateString() }}"></label>
                <label class="grid min-w-0 gap-2"><span class="pm-label">{{ __('contracts.reason') }}</span><textarea class="pm-input" name="reason" maxlength="1000" required></textarea></label>
                <button type="submit" class="pm-race-button min-h-11">{{ __('Save') }}</button>
            </form>
        </x-crud-modal>
    @endif
@endcan
