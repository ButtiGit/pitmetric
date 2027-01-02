<dialog id="pm-command-palette" class="pitmetric-app pm-command-palette"
    data-pm-command-palette
    data-search-url="{{ auth()->user()->hasDatabaseAccess() || auth()->user()->can('manage-updates') ? route('workspace.search', [], false) : '' }}"
    data-navigation="{{ __('workspace-search.navigation') }}"
    data-searching="{{ __('workspace-search.searching') }}"
    data-empty="{{ __('workspace-search.empty') }}"
    data-hint="{{ __('workspace-search.hint') }}"
    data-unavailable="{{ __('workspace-search.unavailable') }}"
    data-pages-only="{{ __('workspace-search.pages_only') }}"
    aria-labelledby="pm-command-title">
    <div class="pm-command-header">
        <h2 id="pm-command-title" class="text-lg font-semibold">{{ __('workspace-search.title') }}</h2>
        <button type="button" class="pm-command-close" data-pm-command-close aria-label="{{ __('workspace-search.close') }}"><flux:icon.x-mark class="size-5" /></button>
    </div>
    <div class="pm-command-input-wrap">
        <flux:icon.magnifying-glass class="size-5 shrink-0 text-pm-text-secondary" />
        <input type="search" data-pm-command-input class="min-w-0 flex-1 bg-transparent text-pm-text"
            aria-label="{{ __('workspace-search.title') }}" placeholder="{{ __('workspace-search.placeholder') }}"
            role="combobox" aria-controls="pm-command-results" aria-expanded="false" aria-autocomplete="list"
            autocomplete="off" maxlength="100" autofocus>
    </div>
    <p data-pm-command-status class="px-4 py-2 text-sm text-pm-text-secondary" role="status"></p>
    <div id="pm-command-results" role="listbox" aria-label="{{ __('workspace-search.title') }}" data-pm-command-results class="pm-command-results"></div>
    <p class="pm-command-keyboard-hint">{{ __('workspace-search.keyboard') }}</p>
    <details class="mx-4 mb-4 rounded-lg border border-pm-border bg-pm-subtle p-3 text-sm text-pm-text">
        <summary class="cursor-pointer font-semibold">{{ __('workspace-search.shortcuts.title') }}</summary>
        <dl class="mt-3 grid gap-2">
            @foreach (['D' => __('Dashboard'), 'G' => __('demo.nav.garage'), 'E' => __('demo.nav.events'), 'S' => __('demo.nav.sessions'), 'M' => __('demo.nav.maintenance')] as $key => $label)
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <dt>{{ $label }}</dt><dd><kbd class="whitespace-nowrap rounded border border-pm-border px-2 py-1 text-xs font-semibold">Alt+Shift+{{ $key }}</kbd></dd>
                </div>
            @endforeach
        </dl>
        <p class="mt-3 text-sm text-pm-text-secondary">{{ __('workspace-search.shortcuts.hint') }}</p>
    </details>
</dialog>
