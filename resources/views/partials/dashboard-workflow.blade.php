<section class="pm-panel p-5 sm:p-6" data-pm-dashboard-workflow @if ($onboardingActive) data-pm-onboarding @endif>
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <h2 class="text-xl font-black text-pm-text">{{ $onboardingActive && $canWrite ? __('onboarding.title') : __('onboarding.readiness') }}</h2>
            <p class="mt-2 text-sm text-pm-text-secondary">{{ $onboardingActive && $canWrite ? __('onboarding.description') : __('onboarding.readiness_description') }}</p>
        </div>
        <a href="{{ route('dashboard', ['pm-tour' => 'full']) }}" class="pm-ghost-button w-full shrink-0 sm:w-auto" data-pm-resume-onboarding>{{ __('onboarding.tour') }}</a>
    </div>

    <div class="mt-4 grid min-w-0 gap-2" data-pm-onboarding-progress>
        <p class="text-sm font-semibold text-pm-text">{{ __('onboarding.progress', ['completed' => $onboardingCompleted, 'total' => $onboardingTotal]) }}</p>
        <progress class="h-2 w-full accent-pm-accent" value="{{ $onboardingCompleted }}" max="{{ $onboardingTotal }}" aria-label="{{ __('onboarding.progress', ['completed' => $onboardingCompleted, 'total' => $onboardingTotal]) }}"></progress>
        @if ($onboardingActive && ! $canWrite)
            <p class="text-sm text-pm-muted">{{ __('onboarding.read_only') }}</p>
        @elseif (! $onboardingActive)
            <p class="text-sm font-semibold text-pm-success">{{ __('onboarding.complete') }}</p>
        @endif
    </div>

    <div class="mt-5 grid grid-cols-[repeat(auto-fit,minmax(min(100%,16rem),1fr))] gap-3">
        @foreach ([
            ['vehicle', $it ? '1. Mezzo' : '1. Vehicle', $it ? 'Base fisica del programma' : 'Physical program base'],
            ['components', $it ? '2. Componenti' : '2. Components', $it ? 'Parti realmente installate' : 'Physically installed parts'],
            ['configuration', $it ? '3. Configurazione' : '3. Configuration', $it ? 'Snapshot della build reale' : 'Snapshot of the real build'],
            ['event', $it ? '4. Weekend' : '4. Weekend', $it ? 'Contenitore operativo' : 'Operational container'],
            ['session', $it ? '5. Sessione' : '5. Session', $it ? 'Attività reale finalizzata' : 'Finalized real activity'],
            ['usage', $it ? '6. Utilizzo' : '6. Usage', $it ? 'Propagato automaticamente' : 'Automatically propagated'],
            ['maintenance', $it ? '7. Manutenzione' : '7. Maintenance', $it ? 'Intervalli e azioni tecniche' : 'Service intervals and actions'],
        ] as [$key, $title, $copy])
            @continue($key === 'event' && ! $eventsReady)
            @php
                $done = $workflowSnapshot['steps'][$key]['complete'] ?? false;
                $isNext = $onboardingActive && ($workflowSnapshot['next']['stage'] ?? null) === $key;
                $routeName = $workflowSnapshot['steps'][$key]['route'] ?? null;
                $statusLabel = $done
                    ? ($it ? 'Pronto' : 'Ready')
                    : ($isNext ? ($it ? 'Prossimo' : 'Next') : ($key === 'usage' ? ($it ? 'Auto' : 'Auto') : ($it ? 'Manca' : 'Missing')));
            @endphp

            @if ($routeName)
                <a href="{{ route($routeName) }}" class="min-w-0 rounded-xl border {{ $done ? 'border-pm-success/25 bg-pm-success-subtle' : ($isNext ? 'border-pm-accent/40 bg-pm-accent/5' : 'border-pm-border bg-pm-subtle') }} p-4 transition hover:border-pm-border-strong">
                    <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2"><p data-pm-workflow-title class="shrink-0 whitespace-nowrap font-bold text-pm-text">{{ $title }}</p><span data-pm-workflow-status class="shrink-0 whitespace-nowrap text-[10px] font-black uppercase tracking-[0.1em] {{ $done ? 'text-pm-success' : ($isNext ? 'text-pm-accent' : 'text-pm-warning') }}">{{ $statusLabel }}</span></div>
                    <p class="mt-2 text-xs text-pm-text-secondary">{{ $copy }}</p>
                </a>
            @else
                <div class="min-w-0 rounded-xl border {{ $done ? 'border-pm-success/25 bg-pm-success-subtle' : ($isNext ? 'border-pm-accent/40 bg-pm-accent/5' : 'border-pm-border bg-pm-subtle') }} p-4">
                    <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2"><p data-pm-workflow-title class="shrink-0 whitespace-nowrap font-bold text-pm-text">{{ $title }}</p><span data-pm-workflow-status class="shrink-0 whitespace-nowrap text-[10px] font-black uppercase tracking-[0.1em] {{ $done ? 'text-pm-success' : ($isNext ? 'text-pm-accent' : 'text-pm-muted') }}">{{ $statusLabel }}</span></div>
                    <p class="mt-2 text-xs text-pm-text-secondary">{{ $copy }}</p>
                </div>
            @endif
        @endforeach
    </div>
</section>
