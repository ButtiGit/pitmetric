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
}; ?>

<div class="contents" data-pm-dashboard-widgets>
    @island(name: 'monthly-expense', lazy: true)
        @placeholder
            <article class="pm-panel min-h-48 min-w-0 p-5 sm:p-6" data-pm-dashboard-widget="monthly-expense" data-pm-dashboard-loading aria-busy="true">
                <p class="text-[11px] font-bold uppercase tracking-[0.12em] text-pm-muted">{{ app()->getLocale() === 'it' ? 'Spesa del mese' : 'This month spend' }}</p>
                <div class="mt-4 h-9 w-36 max-w-full rounded-lg bg-pm-subtle motion-safe:animate-pulse" aria-hidden="true"></div>
                <p class="mt-3 text-sm text-pm-text-secondary" role="status">{{ app()->getLocale() === 'it' ? 'Caricamento delle spese…' : 'Loading expenses…' }}</p>
                <a href="{{ route('expenses.index') }}" class="mt-4 inline-flex text-sm font-bold text-pm-accent hover:underline">{{ app()->getLocale() === 'it' ? 'Analizza i costi' : 'Review costs' }}</a>
            </article>
        @endplaceholder
        @php
            $it = app()->getLocale() === 'it';
            $monthExpenseCents = $this->monthlyExpenseCents;
        @endphp
        <article class="pm-panel min-h-48 min-w-0 p-5 sm:p-6" data-pm-dashboard-widget="monthly-expense" data-pm-dashboard-loaded>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-[11px] font-bold uppercase tracking-[0.12em] text-pm-muted">{{ $it ? 'Spesa del mese' : 'This month spend' }}</p>
                <flux:button size="xs" variant="ghost" type="button" wire:click="$refresh" wire:island="monthly-expense" wire:loading.attr="disabled" data-pm-dashboard-refresh="monthly-expense" aria-label="{{ $it ? 'Aggiorna spesa del mese' : 'Refresh monthly spend' }}">{{ $it ? 'Aggiorna' : 'Refresh' }}</flux:button>
            </div>
            @if ($monthExpenseCents === null)
                <p class="mt-3 text-sm text-pm-warning" role="status" data-pm-dashboard-error>{{ $it ? 'Spese temporaneamente non disponibili. Riprova.' : 'Expenses temporarily unavailable. Try again.' }}</p>
            @else
                <p class="mt-3 break-words text-3xl font-black text-pm-text" data-pm-dashboard-amount>€ {{ number_format($monthExpenseCents / 100, 2, ',', '.') }}</p>
                <p class="mt-2 text-sm leading-6 text-pm-text-secondary">{{ $it ? 'Include spese manuali e costi collegati automaticamente a componenti, sessioni e manutenzione.' : 'Includes manual costs plus component, session and maintenance costs linked automatically.' }}</p>
            @endif
            <a href="{{ route('expenses.index') }}" class="mt-4 inline-flex text-sm font-bold text-pm-accent hover:underline">{{ $it ? 'Analizza i costi' : 'Review costs' }}</a>
        </article>
    @endisland

    @island(name: 'recent-session', lazy: true)
        @placeholder
            <article class="pm-panel min-h-48 min-w-0 p-5 sm:p-6" data-pm-dashboard-widget="recent-session" data-pm-dashboard-loading aria-busy="true">
                <p class="text-[11px] font-bold uppercase tracking-[0.12em] text-pm-muted">{{ app()->getLocale() === 'it' ? 'Ultima sessione' : 'Last session' }}</p>
                <div class="mt-4 h-6 w-40 max-w-full rounded-lg bg-pm-subtle motion-safe:animate-pulse" aria-hidden="true"></div>
                <div class="mt-3 h-4 w-28 max-w-full rounded-lg bg-pm-subtle motion-safe:animate-pulse" aria-hidden="true"></div>
                <p class="mt-3 text-sm text-pm-text-secondary" role="status">{{ app()->getLocale() === 'it' ? 'Caricamento dell’ultima sessione…' : 'Loading the last session…' }}</p>
                <a href="{{ route('sessions.index') }}" class="mt-4 inline-flex text-sm font-bold text-pm-accent hover:underline">{{ app()->getLocale() === 'it' ? 'Vai alle sessioni' : 'Open sessions' }}</a>
            </article>
        @endplaceholder
        @php
            $it = app()->getLocale() === 'it';
            $sessionData = $this->recentSession;
            $lastSession = $sessionData['session'];
        @endphp
        <article class="pm-panel min-h-48 min-w-0 p-5 sm:p-6" data-pm-dashboard-widget="recent-session" data-pm-dashboard-loaded>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-[11px] font-bold uppercase tracking-[0.12em] text-pm-muted">{{ $it ? 'Ultima sessione' : 'Last session' }}</p>
                <flux:button size="xs" variant="ghost" type="button" wire:click="$refresh" wire:island="recent-session" wire:loading.attr="disabled" data-pm-dashboard-refresh="recent-session" aria-label="{{ $it ? 'Aggiorna ultima sessione' : 'Refresh last session' }}">{{ $it ? 'Aggiorna' : 'Refresh' }}</flux:button>
            </div>
            @if (! $sessionData['available'] || ($lastSession && (! $lastSession->vehicle || ! $lastSession->configurationVersion?->configuration)))
                <p class="mt-3 text-sm text-pm-warning" role="status" data-pm-dashboard-error>{{ $it ? 'Ultima sessione temporaneamente non disponibile. Riprova.' : 'Last session temporarily unavailable. Try again.' }}</p>
                <a href="{{ route('sessions.index') }}" class="mt-4 inline-flex text-sm font-bold text-pm-accent hover:underline">{{ $it ? 'Vai alle sessioni' : 'Open sessions' }}</a>
            @elseif ($lastSession)
                <h2 class="mt-3 break-words text-lg font-black text-pm-text">{{ $lastSession->vehicle->name }}</h2>
                <p class="mt-1 break-words text-sm text-pm-text-secondary">{{ $lastSession->configurationVersion->configuration->name }} v{{ $lastSession->configurationVersion->version_number }} · {{ ucfirst($lastSession->session_type) }}</p>
                <p class="mt-2 text-xs text-pm-muted">{{ $lastSession->started_at?->format('d/m/Y H:i') }}{{ $lastSession->circuitLayout?->circuit ? ' · '.$lastSession->circuitLayout->circuit->name.' / '.$lastSession->circuitLayout->name : '' }}</p>
                @if ($lastSession->raceEvent)
                    <a href="{{ route('events.show', $lastSession->raceEvent) }}" class="mt-4 inline-flex text-sm font-bold text-pm-accent hover:underline">{{ $it ? 'Apri il weekend' : 'Open weekend' }}</a>
                @else
                    <a href="{{ route('sessions.index') }}" class="mt-4 inline-flex text-sm font-bold text-pm-accent hover:underline">{{ $it ? 'Vai alle sessioni' : 'Open sessions' }}</a>
                @endif
            @else
                <h2 class="mt-3 text-lg font-black text-pm-text">{{ $it ? 'Ancora nessuna sessione' : 'No session yet' }}</h2>
                <p class="mt-2 text-sm leading-6 text-pm-text-secondary">{{ $it ? 'Quando registri la prima sessione vedrai qui l’ultima attività operativa.' : 'After the first session, the latest operational activity will appear here.' }}</p>
                <a href="{{ route('events.index') }}" class="mt-4 inline-flex text-sm font-bold text-pm-accent hover:underline">{{ $it ? 'Apri i weekend' : 'Open weekends' }}</a>
            @endif
        </article>
    @endisland
</div>
