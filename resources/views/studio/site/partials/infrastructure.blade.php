<section id="infrastruttura" aria-labelledby="infrastructure-title" class="scroll-mt-6 space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="infrastructure-title" class="text-xl font-black text-pm-text">Stato dell'infrastruttura</h2>
        <a class="pm-ghost-button" href="{{ route('studio.site.index') }}#infrastruttura">Aggiorna stato</a>
    </div>
    <p class="text-xs leading-5 text-pm-muted">Controlli locali al caricamento della pagina, {{ now('Europe/Rome')->format('d/m/Y · H:i') }}. La disponibilità dall'esterno e la consegna degli avvisi richiedono un test separato.</p>
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($infrastructure as $check)
            <article class="pm-panel min-w-0 space-y-3 p-4">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <h3 class="text-sm font-bold text-pm-text">{{ $check['name'] }}</h3>
                    <span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ $check['status'] === 'ok' ? 'bg-pm-success-subtle text-pm-success' : ($check['status'] === 'warning' ? 'bg-pm-warning-subtle text-pm-warning' : 'bg-[#E10600]/15 text-[#FA7773]') }}">
                        {{ $check['status'] === 'ok' ? 'OK' : ($check['status'] === 'warning' ? 'Da verificare' : 'Errore') }}
                    </span>
                </div>
                <p class="text-xs leading-5 text-pm-text-secondary">{{ $check['detail'] }}</p>
                @if ($check['key'] === 'backups')
                    @can('manage-backups')
                        <a class="pm-ghost-button inline-flex" href="{{ route('studio.backups.index') }}">{{ __('backups.title') }}</a>
                    @endcan
                @endif
            </article>
        @endforeach
    </div>
    @include('studio.site.partials.infrastructure-alerts')
</section>
