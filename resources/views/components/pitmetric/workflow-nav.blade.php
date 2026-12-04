@php
    $coreRoutePatterns = [
        'garage.*',
        'components.*',
        'component-installations.*',
        'configurations.*',
        'events.*',
        'sessions.*',
        'maintenance.*',
    ];

    $showCoreWorkflow = request()->routeIs(...$coreRoutePatterns);
    $workflowSnapshot = null;

    if ($showCoreWorkflow && auth()->check()) {
        $user = auth()->user();
        $workspaceContext = app(\App\Services\WorkspaceContext::class);
        $hasDatabaseAccess = $user->hasDatabaseAccess() || $user->can('manage-updates');

        if ($hasDatabaseAccess && $workspaceContext->isCoreReady()) {
            $workspaceContext->personal($user);
            $workflowSnapshot = app(\App\Services\CoreWorkflowService::class)
                ->snapshot($workspaceContext->isEventsReady());
        }
    }

    $workflowSteps = [
        [
            'key' => 'vehicle',
            'label' => __('workflow.vehicle'),
            'route' => 'garage.index',
            'matches' => ['garage.*'],
        ],
        [
            'key' => 'components',
            'label' => __('workflow.components'),
            'route' => 'components.index',
            'matches' => ['components.*', 'component-installations.*'],
        ],
        [
            'key' => 'configuration',
            'label' => __('workflow.configuration'),
            'route' => 'configurations.index',
            'matches' => ['configurations.*'],
        ],
        [
            'key' => 'event',
            'label' => __('workflow.event'),
            'route' => 'events.index',
            'matches' => ['events.*'],
        ],
        [
            'key' => 'session',
            'label' => __('workflow.session'),
            'route' => 'sessions.index',
            'matches' => ['sessions.*'],
        ],
        [
            'key' => 'usage',
            'label' => __('workflow.usage'),
            'route' => null,
            'matches' => [],
            'automatic' => true,
        ],
        [
            'key' => 'maintenance',
            'label' => __('workflow.maintenance'),
            'route' => 'maintenance.index',
            'matches' => ['maintenance.*'],
        ],
    ];
@endphp

@if ($showCoreWorkflow)
    <details data-pm-workflow-nav class="mx-4 mt-3 rounded-xl border border-pm-border bg-pm-surface p-3 sm:mx-6 lg:mx-8" aria-label="{{ __('workflow.navigation') }}">
        <summary class="cursor-pointer rounded-lg px-2 py-1 text-sm font-semibold text-pm-text focus-visible:outline-2 focus-visible:outline-pm-accent">{{ __('workflow.core_flow') }} @if ($workflowSnapshot !== null && ! $workflowSnapshot['complete']) · {{ __('workflow.next') }}: {{ __('workflow.'.$workflowSnapshot['next']['stage']) }} @endif</summary>
        <div class="mt-3">
        <div class="flex min-w-0 flex-col gap-3">
            <div class="min-w-0">
                <p class="text-[10px] font-black uppercase tracking-[0.14em] text-pm-accent">{{ __('workflow.core_flow') }}</p>
                <p class="mt-1 text-xs text-pm-muted">{{ __('workflow.core_flow_description') }}</p>
                @if ($workflowSnapshot !== null && ! $workflowSnapshot['complete'])
                    <p class="mt-2 text-xs font-semibold text-pm-text-secondary">
                        {{ __('workflow.next') }}:
                        <span class="text-pm-accent">{{ __('workflow.'.$workflowSnapshot['next']['stage']) }}</span>
                    </p>
                @elseif ($workflowSnapshot !== null)
                    <p class="mt-2 text-xs font-semibold text-pm-success">{{ __('workflow.ready') }}</p>
                @endif
            </div>

            <nav class="min-w-0" aria-label="{{ __('workflow.navigation') }}">
                <ol class="flex flex-wrap items-stretch gap-2">
                    @foreach ($workflowSteps as $index => $step)
                        @php
                            $active = $step['matches'] !== [] && request()->routeIs(...$step['matches']);
                            $automatic = $step['automatic'] ?? false;
                            $complete = $workflowSnapshot['steps'][$step['key']]['complete'] ?? false;
                            $isNext = $workflowSnapshot !== null && $workflowSnapshot['next']['stage'] === $step['key'] && ! $workflowSnapshot['complete'];
                            $routeName = $workflowSnapshot['steps'][$step['key']]['route'] ?? $step['route'];

                            $classes = match (true) {
                                $active => 'border-pm-accent/50 bg-pm-accent/10 text-pm-accent',
                                $complete => 'border-pm-success/30 bg-pm-success-subtle text-pm-success',
                                $isNext => 'border-pm-accent/40 bg-pm-accent/5 text-pm-text',
                                $automatic => 'border-pm-border bg-pm-subtle text-pm-muted',
                                default => 'border-pm-border bg-pm-subtle text-pm-text-secondary hover:border-pm-accent/30 hover:text-pm-text',
                            };
                        @endphp

                        <li class="flex min-w-0 max-w-full">
                            @if ($routeName !== null)
                                <a
                                    href="{{ route($routeName) }}"
                                    @if ($active) aria-current="step" @endif
                                    class="inline-flex min-h-10 max-w-full flex-wrap items-center gap-x-2 gap-y-1 rounded-lg border px-3 py-2 text-xs font-bold transition {{ $classes }}"
                                >
                                    <span class="shrink-0 whitespace-nowrap font-mono text-[10px] opacity-60">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                    <span data-pm-workflow-title class="shrink-0 whitespace-nowrap">{{ $step['label'] }}</span>
                                    @if ($complete)
                                        <span data-pm-workflow-status class="shrink-0 whitespace-nowrap rounded bg-pm-success/10 px-1.5 py-0.5 text-[9px] font-black uppercase tracking-[0.08em]">{{ __('workflow.done') }}</span>
                                    @elseif ($isNext)
                                        <span data-pm-workflow-status class="shrink-0 whitespace-nowrap rounded bg-pm-accent/10 px-1.5 py-0.5 text-[9px] font-black uppercase tracking-[0.08em]">{{ __('workflow.next_short') }}</span>
                                    @endif
                                </a>
                            @else
                                <span
                                    class="inline-flex min-h-10 max-w-full flex-wrap items-center gap-x-2 gap-y-1 rounded-lg border px-3 py-2 text-xs font-bold {{ $classes }}"
                                    title="{{ __('workflow.usage_automatic') }}"
                                >
                                    <span class="shrink-0 whitespace-nowrap font-mono text-[10px] opacity-60">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                    <span data-pm-workflow-title class="shrink-0 whitespace-nowrap">{{ $step['label'] }}</span>
                                    <span data-pm-workflow-status class="shrink-0 whitespace-nowrap rounded bg-pm-success/10 px-1.5 py-0.5 text-[9px] font-black uppercase tracking-[0.08em]">{{ $complete ? __('workflow.done') : __('workflow.automatic') }}</span>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </nav>
        </div>

        @cannot('team-write')
            <p class="mt-3 rounded-lg border border-pm-border bg-pm-subtle p-3 text-sm text-pm-muted" role="status">{{ __('workflow.read_only') }}</p>
        @endcannot
        </div>
    </details>
@endif
