@props(['eventsReady', 'domainReady'])

<dialog id="pm-desktop-dashboard-settings" class="pitmetric-app pm-command-palette" data-pm-desktop-dashboard-settings aria-labelledby="pm-desktop-dashboard-title">
    <div class="pm-command-header">
        <h2 id="pm-desktop-dashboard-title" class="text-xl font-semibold text-pm-text">{{ __('dashboard.preferences.title') }}</h2>
        <button type="button" class="pm-command-close" data-pm-desktop-preferences-close aria-label="{{ __('workspace-search.close') }}"><flux:icon.x-mark class="size-5" /></button>
    </div>
    <p class="px-4 text-sm leading-6 text-pm-text-secondary">{{ __('dashboard.preferences.description') }}</p>
    <div class="grid gap-3 p-4">
        <fieldset class="min-w-0 space-y-2">
            <legend class="mb-2 text-sm font-bold text-pm-text">{{ __('dashboard.preferences.sections') }}</legend>
            <div class="grid gap-2" data-pm-desktop-section-list>
                @foreach (['stats', ...($eventsReady ? ['event'] : []), 'areas'] as $key)
                    <div class="flex min-w-0 flex-wrap items-center justify-between gap-2 rounded-lg border border-pm-border bg-pm-subtle p-3" data-pm-desktop-section-row="{{ $key }}">
                        <label class="flex min-w-0 flex-1 items-center gap-2 text-sm font-semibold text-pm-text">
                            <input type="checkbox" class="size-5 shrink-0 accent-pm-accent" data-pm-desktop-section-toggle="{{ $key }}" checked>
                            <span class="min-w-0 break-words">{{ __('dashboard.preferences.widgets.'.$key) }}</span>
                        </label>
                        <div class="flex shrink-0 gap-1">
                            <button type="button" class="pm-ghost-button min-h-11 px-2" data-pm-desktop-move="up" aria-label="{{ __('dashboard.preferences.move_up', ['section' => __('dashboard.preferences.widgets.'.$key)]) }}">
                                <flux:icon.chevron-up class="size-5" />
                            </button>
                            <button type="button" class="pm-ghost-button min-h-11 px-2" data-pm-desktop-move="down" aria-label="{{ __('dashboard.preferences.move_down', ['section' => __('dashboard.preferences.widgets.'.$key)]) }}">
                                <flux:icon.chevron-down class="size-5" />
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
        </fieldset>
        @if ($domainReady)
            <fieldset class="min-w-0 space-y-2">
                <legend class="mb-2 text-sm font-bold text-pm-text">{{ __('dashboard.preferences.operational') }}</legend>
                @foreach (['monthly-expense', 'recent-session', 'recent-activity'] as $key)
                    <label class="flex items-center gap-3 rounded-lg border border-pm-border bg-pm-subtle p-3 text-sm font-semibold text-pm-text">
                        <input type="checkbox" class="size-5 shrink-0 accent-pm-accent" data-pm-desktop-widget-toggle="{{ $key }}" checked>
                        {{ __('dashboard.preferences.widgets.'.$key) }}
                    </label>
                @endforeach
            </fieldset>
        @endif
        <p class="text-sm text-pm-text-secondary">{{ __('dashboard.preferences.required') }}</p>
        <div class="flex flex-wrap justify-between gap-2 border-t border-pm-border pt-3">
            <button type="button" class="pm-ghost-button whitespace-nowrap" data-pm-desktop-preferences-reset>{{ __('dashboard.preferences.reset') }}</button>
            <button type="button" class="pm-race-button whitespace-nowrap" data-pm-desktop-preferences-close>{{ __('dashboard.preferences.done') }}</button>
        </div>
    </div>
</dialog>
