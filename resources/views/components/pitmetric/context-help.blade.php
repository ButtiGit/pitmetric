@php
    $context = match (true) {
        request()->routeIs('dashboard') => 'dashboard',
        request()->routeIs('events.*') => 'events',
        request()->routeIs('garage.*', 'demo.garage') => 'garage',
        request()->routeIs('components.*', 'demo.components'), request()->routeIs('component-installations.*') => 'components',
        request()->routeIs('configurations.*', 'demo.configurations') => 'configurations',
        request()->routeIs('setups.*') => 'setups',
        request()->routeIs('circuits.*', 'demo.circuits') => 'circuits',
        request()->routeIs('sessions.*', 'demo.sessions') => 'sessions',
        request()->routeIs('maintenance.*', 'demo.maintenance') => 'maintenance',
        request()->routeIs('expenses.*', 'demo.expenses') => 'expenses',
        request()->routeIs('timing.*') => 'timing',
        request()->routeIs('telemetry.*') => 'telemetry',
        request()->routeIs('team.*') => 'team',
        request()->routeIs('insights.*') => 'insights',
        request()->routeIs('tasks.*') => 'tasks',
        request()->routeIs('pit-mode.*') => 'pit_mode',
        request()->routeIs('follow-ups.*') => 'follow_ups',
        request()->routeIs('championships.*') => 'championships',
        request()->routeIs('contracts.*') => 'contracts',
        request()->routeIs('calendar.*') => 'calendar',
        request()->routeIs('control-center.*') => 'control_center',
        request()->routeIs('profile.edit') => 'profile',
        request()->routeIs('appearance.edit') => 'appearance',
        request()->routeIs('security.edit') => 'security',
        request()->routeIs('studio.updates.*') => 'studio_updates',
        request()->routeIs('studio.users.*') => 'user_admin',
        request()->routeIs('newsletter.*') => 'newsletter',
        default => null,
    };

    $documentation = $context === null ? null : __('context-guide.pages.'.$context);
    $workspaceHelp = in_array($context, [
        'dashboard', 'events', 'garage', 'components', 'configurations', 'setups', 'circuits', 'sessions',
        'maintenance', 'expenses', 'timing', 'telemetry', 'team', 'insights', 'control_center',
        'tasks', 'pit_mode', 'follow_ups', 'championships', 'contracts',
    ], true);
    $realWorkspaceHelp = $workspaceHelp && (auth()->user()?->hasDatabaseAccess() || auth()->user()?->can('manage-updates'));
    $canWriteHelp = $realWorkspaceHelp && auth()->user()?->can('team-write');
    $canManageHelp = $realWorkspaceHelp && is_array($documentation) && isset($documentation['manage']) && auth()->user()?->can('team-manage');

    $tourCopy = $context === null ? [] : [
        'labels' => [
            'dialog' => __('help.tour.labels.dialog'),
            'step' => __('help.tour.labels.step'),
            'close' => __('help.tour.labels.close'),
            'skip' => __('help.tour.labels.skip'),
            'back' => __('help.tour.labels.back'),
            'next' => __('help.tour.labels.next'),
            'done' => __('help.tour.labels.done'),
        ],
        'page' => [
            'title' => __('help.titles.'.$context),
            'description' => __('help.pages.'.$context),
            'workflow_title' => __('help.tour.page.workflow_title'),
            'workflow_body' => __('help.tour.page.workflow_body'),
            'action_title' => __('help.tour.page.action_title'),
            'action_body' => __('help.tour.page.action_body'),
            'detail_title' => __('help.tour.page.detail_title'),
            'detail_body' => __('help.tour.page.detail_body'),
            'help_title' => __('help.tour.page.help_title'),
            'help_body' => __('help.tour.page.help_body'),
        ],
        'full' => [
            'next_title' => __('help.tour.full.next_title'),
            'next_body' => __('help.tour.full.next_body'),
            'role_title' => __('help.tour.full.role_title'),
            'role_body' => __('help.tour.full.role_body'),
            'workflow_title' => __('help.tour.full.workflow_title'),
            'workflow_body' => __('help.tour.full.workflow_body'),
            'navigation_title' => __('help.tour.full.navigation_title'),
            'navigation_body' => __('help.tour.full.navigation_body'),
            'status_title' => __('help.tour.full.status_title'),
            'status_body' => __('help.tour.full.status_body'),
            'event_title' => __('help.tour.full.event_title'),
            'event_body' => __('help.tour.full.event_body'),
            'help_title' => __('help.tour.full.help_title'),
            'help_body' => __('help.tour.full.help_body'),
        ],
    ];
@endphp

@if ($context !== null)
    <div
        class="relative"
        data-pitmetric-context-help
        data-pm-guide
        data-pm-context="{{ $context }}"
        data-pm-user-id="{{ auth()->id() }}"
        data-pm-dashboard-url="{{ route('dashboard') }}"
    >
        <button
            type="button"
            class="inline-flex size-11 items-center justify-center rounded-full border border-pm-accent/35 bg-[#111317]/95 text-base font-black text-pm-accent shadow-xl shadow-black/25 backdrop-blur transition hover:border-pm-accent hover:bg-pm-accent/10 focus:outline-none focus:ring-2 focus:ring-pm-accent/60"
            aria-label="{{ __('help.open') }}"
            aria-expanded="false"
            aria-controls="pitmetric-guide-panel"
            data-pm-guide-toggle
        >?</button>

        <div
            id="pitmetric-guide-panel"
            class="pm-guide-panel"
            role="dialog"
            aria-label="{{ __('help.titles.'.$context) }}"
            data-pm-guide-panel
            hidden
        >
            <div class="pm-guide-panel__header">
                <p class="pm-guide-panel__eyebrow">{{ __('help.guide.eyebrow') }}</p>
                <h2 class="pm-guide-panel__title">{{ __('help.titles.'.$context) }}</h2>
                <p class="pm-guide-panel__copy">{{ __('help.pages.'.$context) }}</p>
            </div>

            @if (is_array($documentation))
                <details class="border-t border-pm-border px-4 py-3" data-pm-context-documentation>
                    <summary class="cursor-pointer break-words text-sm font-bold text-pm-text">{{ __('context-guide.title') }}</summary>
                    <ol class="mt-3 grid list-decimal gap-2 ps-5 text-sm leading-5 text-pm-text-secondary">
                        @foreach ($documentation['steps'] as $instruction)
                            <li class="break-words">{{ $instruction }}</li>
                        @endforeach
                    </ol>
                    @if ($workspaceHelp && ! $realWorkspaceHelp)
                        <p class="mt-3 break-words text-xs leading-5 text-pm-muted" data-pm-context-demo>{{ __('context-guide.demo') }}</p>
                    @elseif ($realWorkspaceHelp && ! $canWriteHelp)
                        <p class="mt-3 rounded-lg border border-pm-border bg-pm-subtle p-2 text-xs leading-5 text-pm-text-secondary" data-pm-context-read-only>{{ __('context-guide.read_only') }}</p>
                    @endif
                    @if ($canWriteHelp && isset($documentation['write']))
                        <div class="mt-3 grid gap-1 border-t border-pm-border pt-3" data-pm-context-write-help>
                            <p class="text-xs font-bold text-pm-text">{{ __('context-guide.write') }}</p>
                            <p class="break-words text-sm leading-5 text-pm-text-secondary">{{ $documentation['write'] }}</p>
                        </div>
                    @endif
                    @if ($canManageHelp)
                        <div class="mt-3 grid gap-1 border-t border-pm-border pt-3" data-pm-context-manage-help>
                            <p class="text-xs font-bold text-pm-text">{{ __('context-guide.manage') }}</p>
                            <p class="break-words text-sm leading-5 text-pm-text-secondary">{{ $documentation['manage'] }}</p>
                        </div>
                    @endif
                </details>
            @endif

            <div class="pm-guide-panel__actions">
                <button type="button" class="pm-guide-action" data-pm-start-page-tour>
                    <span>{{ __('help.guide.page_tour') }}</span>
                    <span class="pm-guide-action__hint">{{ __('help.guide.page_tour_hint') }}</span>
                </button>
                <button type="button" class="pm-guide-action" data-pm-start-full-tour>
                    <span>{{ __('help.guide.full_tour') }}</span>
                    <span class="pm-guide-action__hint">{{ __('help.guide.full_tour_hint') }}</span>
                </button>
            </div>
        </div>

        <script type="application/json" data-pm-tour-copy>@json($tourCopy)</script>
    </div>
@endif
