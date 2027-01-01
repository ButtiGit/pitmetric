@props([
    'id',
    'title',
    'description' => null,
    'trigger' => null,
    'triggerClass' => 'pm-race-button',
    'size' => 'max-w-3xl',
    'permission' => 'team-write',
])

@if ($permission === null || auth()->user()?->can($permission))
@if ($trigger)
    <button type="button" class="{{ $triggerClass }}" aria-haspopup="dialog" aria-controls="{{ $id }}" onclick="document.getElementById('{{ $id }}').showModal()">
        {{ $trigger }}
    </button>
@endif

<dialog id="{{ $id }}" data-pm-crud-dialog aria-labelledby="{{ $id }}-title" @if ($description) aria-describedby="{{ $id }}-description" @endif class="w-[min(94vw,72rem)] {{ $size }} rounded-2xl border border-pm-border bg-pm-surface p-0 text-pm-text shadow-2xl backdrop:bg-black/70">
    <div class="max-h-[88vh] overflow-y-auto p-5 sm:p-6" data-pm-dialog-scroll>
        <div class="hidden" aria-hidden="true" data-pm-dialog-handle></div>

        <div class="mb-5 flex items-start justify-between gap-4" data-pm-dialog-header>
            <div class="min-w-0">
                <h2 id="{{ $id }}-title" class="break-words text-lg font-semibold text-pm-text sm:text-xl">{{ $title }}</h2>
                @if ($description)
                    <p id="{{ $id }}-description" class="mt-1 text-sm leading-6 text-pm-text-secondary">{{ $description }}</p>
                @endif
            </div>
            <button type="button" data-pm-dialog-close class="grid size-11 shrink-0 place-items-center rounded-lg border border-pm-border bg-pm-subtle text-lg text-pm-muted transition hover:text-pm-text" onclick="document.getElementById('{{ $id }}').close()" aria-label="{{ __('Close') }}">×</button>
        </div>

        <div data-pm-dialog-body>
            @if ($errors->any() && old('_pm_dialog') === $id)
                <x-pitmetric.feedback variant="danger" :title="__('workflow.check_fields')" class="mb-4" tabindex="-1" data-pm-form-errors>
                    <ul class="mt-2 list-disc space-y-1 pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </x-pitmetric.feedback>
                @php
                    $recoveryInput = \Illuminate\Support\Arr::undot(collect(\Illuminate\Support\Arr::dot(session()->getOldInput()))
                        ->reject(fn ($value, $key) => str_starts_with((string) $key, '_') || preg_match('/(?:password|passphrase|token|secret|credential|api.?key|recovery|authorization)/i', (string) $key))
                        ->all());
                @endphp
                <script type="application/json" data-pm-form-state>{!! \Illuminate\Support\Js::encode(['form' => old('_pm_form'), 'input' => $recoveryInput, 'errors' => $errors->messages()]) !!}</script>
            @endif
            {{ $slot }}
        </div>

        <div class="mt-4 border-t border-pm-border pt-3" data-pm-dialog-footer><button type="button" data-pm-dialog-cancel class="pm-ghost-button" onclick="document.getElementById('{{ $id }}').close()">{{ __('workflow.cancel') }}</button></div>
    </div>
</dialog>
@endif
