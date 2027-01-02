<?php

use App\Models\Session;
use App\Services\DashboardWidgetService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public int $workspaceId;

    #[Locked]
    public int $userId;

    public function mount(): void
    {
        $this->workspaceId = app(DashboardWidgetService::class)->activeWorkspaceId();
        $this->userId = (int) Auth::id();
    }

    public function hydrate(): void
    {
        abort_unless((int) Auth::id() === $this->userId, 403);
        abort_unless(app(DashboardWidgetService::class)->activeWorkspaceId() === $this->workspaceId, 403);
    }

    #[Computed]
    public function monthlyExpenseCents(): ?int
    {
        try {
            return app(DashboardWidgetService::class)->monthlyExpenseCents($this->workspaceId);
        } catch (QueryException $exception) {
            report($exception);

            return null;
        }
    }

    /** @return array{available: bool, session: Session|null} */
    #[Computed]
    public function recentSession(): array
    {
        try {
            return ['available' => true, 'session' => app(DashboardWidgetService::class)->latestSession($this->workspaceId)];
        } catch (QueryException $exception) {
            report($exception);

            return ['available' => false, 'session' => null];
        }
    }

    #[Computed]
    public function recentActivity(): ?array
    {
        try {
            return app(DashboardWidgetService::class)->recentActivity();
        } catch (QueryException $exception) {
            report($exception);

            return null;
        }
    }
}; ?>

<div class="contents" data-pm-dashboard-widgets>
    @island(name: 'monthly-expense', lazy: true)
        @placeholder
            <x-pitmetric.loading-card :label="app()->getLocale() === 'it' ? 'Spesa del mese' : 'This month spend'" :message="app()->getLocale() === 'it' ? 'Caricamento delle spese…' : 'Loading expenses…'" data-pm-dashboard-widget="monthly-expense" data-pm-dashboard-loading>
                <a href="{{ route('expenses.index') }}" class="mt-4 inline-flex text-sm font-bold text-pm-accent-text hover:underline">{{ app()->getLocale() === 'it' ? 'Analizza i costi' : 'Review costs' }}</a>
            </x-pitmetric.loading-card>
        @endplaceholder
        @php
            $it = app()->getLocale() === 'it';
            $monthExpenseCents = $this->monthlyExpenseCents;
        @endphp
        <article class="pm-panel min-h-48 min-w-0 p-5 sm:p-6" data-pm-dashboard-widget="monthly-expense" data-pm-dashboard-loaded>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm font-semibold text-pm-text-secondary">{{ $it ? 'Spesa del mese' : 'This month spend' }}</p>
                <flux:button size="xs" variant="ghost" type="button" wire:click="$refresh" wire:island="monthly-expense" wire:loading.attr="disabled" data-pm-dashboard-refresh="monthly-expense" aria-label="{{ $it ? 'Aggiorna spesa del mese' : 'Refresh monthly spend' }}">{{ $it ? 'Aggiorna' : 'Refresh' }}</flux:button>
            </div>
            @if ($monthExpenseCents === null)
                <x-pitmetric.feedback variant="warning" class="mt-3" data-pm-dashboard-error>{{ $it ? 'Spese temporaneamente non disponibili. Riprova.' : 'Expenses temporarily unavailable. Try again.' }}</x-pitmetric.feedback>
            @else
                <p class="mt-3 break-words text-3xl font-black text-pm-text" data-pm-dashboard-amount>€ {{ number_format($monthExpenseCents / 100, 2, ',', '.') }}</p>
                <p class="mt-2 text-sm leading-6 text-pm-text-secondary">{{ $it ? 'Include spese manuali e costi collegati automaticamente a componenti, sessioni e manutenzione.' : 'Includes manual costs plus component, session and maintenance costs linked automatically.' }}</p>
            @endif
            <a href="{{ route('expenses.index') }}" class="mt-4 inline-flex text-sm font-bold text-pm-accent hover:underline">{{ $it ? 'Analizza i costi' : 'Review costs' }}</a>
        </article>
    @endisland

    @island(name: 'recent-session', lazy: true)
        @placeholder
            <x-pitmetric.loading-card :label="app()->getLocale() === 'it' ? 'Ultima sessione' : 'Last session'" :message="app()->getLocale() === 'it' ? 'Caricamento dell’ultima sessione…' : 'Loading the last session…'" :detail="true" data-pm-dashboard-widget="recent-session" data-pm-dashboard-loading>
                <a href="{{ route('sessions.index') }}" class="mt-4 inline-flex text-sm font-bold text-pm-accent-text hover:underline">{{ app()->getLocale() === 'it' ? 'Vai alle sessioni' : 'Open sessions' }}</a>
            </x-pitmetric.loading-card>
        @endplaceholder
        @php
            $it = app()->getLocale() === 'it';
            $sessionData = $this->recentSession;
            $lastSession = $sessionData['session'];
        @endphp
        <article class="pm-panel min-h-48 min-w-0 p-5 sm:p-6" data-pm-dashboard-widget="recent-session" data-pm-dashboard-loaded>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm font-semibold text-pm-text-secondary">{{ $it ? 'Ultima sessione' : 'Last session' }}</p>
                <flux:button size="xs" variant="ghost" type="button" wire:click="$refresh" wire:island="recent-session" wire:loading.attr="disabled" data-pm-dashboard-refresh="recent-session" aria-label="{{ $it ? 'Aggiorna ultima sessione' : 'Refresh last session' }}">{{ $it ? 'Aggiorna' : 'Refresh' }}</flux:button>
            </div>
            @if (! $sessionData['available'] || ($lastSession && (! $lastSession->vehicle || ! $lastSession->configurationVersion?->configuration)))
                <x-pitmetric.feedback variant="warning" class="mt-3" data-pm-dashboard-error>{{ $it ? 'Ultima sessione temporaneamente non disponibile. Riprova.' : 'Last session temporarily unavailable. Try again.' }}</x-pitmetric.feedback>
                <a href="{{ route('sessions.index') }}" class="mt-4 inline-flex text-sm font-bold text-pm-accent hover:underline">{{ $it ? 'Vai alle sessioni' : 'Open sessions' }}</a>
            @elseif ($lastSession)
                <h2 class="mt-3 break-words text-lg font-black text-pm-text">{{ $lastSession->vehicle->name }}</h2>
                <p class="mt-1 break-words text-sm text-pm-text-secondary">{{ $lastSession->configurationVersion->configuration->name }} v{{ $lastSession->configurationVersion->version_number }} · {{ \Illuminate\Support\Facades\Lang::has('list-filters.options.'.$lastSession->session_type) ? __('list-filters.options.'.$lastSession->session_type) : ucfirst($lastSession->session_type) }}</p>
                <p class="mt-2 text-xs text-pm-muted">{{ $lastSession->started_at?->format('d/m/Y H:i') }}{{ $lastSession->circuitLayout?->circuit ? ' · '.$lastSession->circuitLayout->circuit->name.' / '.$lastSession->circuitLayout->name : '' }}</p>
                @if ($lastSession->raceEvent)
                    <a href="{{ route('events.show', $lastSession->raceEvent) }}" class="mt-4 inline-flex text-sm font-bold text-pm-accent hover:underline">{{ $it ? 'Apri il weekend' : 'Open weekend' }}</a>
                @else
                    <a href="{{ route('sessions.index') }}" class="mt-4 inline-flex text-sm font-bold text-pm-accent hover:underline">{{ $it ? 'Vai alle sessioni' : 'Open sessions' }}</a>
                @endif
            @else
                <h2 class="mt-3 text-lg font-black text-pm-text">{{ $it ? 'Ancora nessuna sessione' : 'No session yet' }}</h2>
                <p class="mt-2 text-sm leading-6 text-pm-text-secondary">{{ $it ? 'Quando registri la prima sessione vedrai qui l’ultima sessione registrata.' : 'After the first session, it will appear here.' }}</p>
                <a href="{{ route('events.index') }}" class="mt-4 inline-flex text-sm font-bold text-pm-accent hover:underline">{{ $it ? 'Apri i weekend' : 'Open weekends' }}</a>
            @endif
        </article>
    @endisland

    @island(name: 'recent-activity', lazy: true)
        @placeholder
            <x-pitmetric.loading-card :label="__('dashboard.activity.title')" :message="__('dashboard.activity.loading')" class="xl:col-span-3" data-pm-dashboard-widget="recent-activity" data-pm-dashboard-loading />
        @endplaceholder
        @php
            $activity = $this->recentActivity;
        @endphp
        <article class="pm-panel min-w-0 p-4 sm:p-6 xl:col-span-3" data-pm-dashboard-widget="recent-activity" data-pm-dashboard-loaded aria-labelledby="dashboard-activity-title">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="dashboard-activity-title" class="text-lg font-bold text-pm-text">{{ __('dashboard.activity.title') }}</h2>
                <flux:button size="xs" variant="ghost" type="button" wire:click="$refresh" wire:island="recent-activity" wire:loading.attr="disabled" data-pm-dashboard-refresh="recent-activity" aria-label="{{ __('dashboard.activity.refresh_label') }}">{{ __('dashboard.activity.refresh') }}</flux:button>
            </div>

            @if ($activity === null)
                <x-pitmetric.feedback variant="warning" class="mt-3" data-pm-dashboard-error>{{ __('dashboard.activity.unavailable') }}</x-pitmetric.feedback>
            @elseif ($activity === [])
                <p class="mt-3 text-sm text-pm-text-secondary" data-pm-dashboard-activity-empty>{{ __('dashboard.activity.empty') }}</p>
            @else
                <ul class="mt-3 divide-y divide-pm-border" data-pm-dashboard-activity-list>
                    @foreach ($activity as $item)
                        <li wire:key="dashboard-activity-{{ $item['id'] }}" class="flex min-w-0 flex-wrap items-start justify-between gap-x-4 gap-y-2 py-3" data-pm-dashboard-activity-item>
                            <div class="min-w-0 flex-1">
                                <p class="break-words text-sm font-semibold text-pm-text">{{ __('dashboard.activity.types.'.$item['type']) }} · {{ $item['label'] }}</p>
                                <p class="mt-1 text-xs text-pm-text-secondary">{{ __('dashboard.activity.actions.'.$item['action']) }} · <time datetime="{{ $item['datetime'] }}">{{ $item['date'] }}</time></p>
                            </div>
                            <a href="{{ route($item['route']) }}" class="inline-flex max-w-full items-center gap-1 break-words py-2 text-sm font-semibold text-pm-accent-text hover:underline focus-visible:outline-2 focus-visible:outline-pm-accent" aria-label="{{ __('dashboard.activity.open_area', ['area' => __('demo.nav.'.$item['area'])]) }}">
                                {{ __('demo.nav.'.$item['area']) }}
                                <flux:icon.chevron-right class="size-4 shrink-0" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </article>
    @endisland
</div>
