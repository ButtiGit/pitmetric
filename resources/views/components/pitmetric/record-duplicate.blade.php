@props(['id', 'action', 'sourceName', 'description', 'field' => 'name', 'maxLength' => 120])

<x-crud-modal :$id :title="__('record-duplicate.title')" :$description :trigger="__('record-duplicate.action')" trigger-class="pm-ghost-button">
    <form method="POST" action="{{ $action }}" class="grid gap-4">
        @csrf
        <p class="min-w-0 break-words text-sm text-pm-text-secondary">{{ __('record-duplicate.source') }}: <strong>{{ $sourceName }}</strong></p>
        <label class="grid gap-2">
            <span class="pm-label">{{ __('record-duplicate.new_name') }}</span>
            <input class="pm-input" name="{{ $field }}" required maxlength="{{ $maxLength }}" value="{{ \Illuminate\Support\Str::limit($sourceName, $maxLength - mb_strlen(__('record-duplicate.suffix')), '').__('record-duplicate.suffix') }}">
        </label>
        <div class="flex justify-end"><button class="pm-race-button" type="submit">{{ __('record-duplicate.create') }}</button></div>
    </form>
</x-crud-modal>
