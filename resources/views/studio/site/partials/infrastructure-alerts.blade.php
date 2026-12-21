<div class="pm-panel space-y-4 p-4 sm:p-5" aria-labelledby="infrastructure-alerts-title">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h3 id="infrastructure-alerts-title" class="text-lg font-black text-pm-text">Avvisi automatici</h3>
            <p class="mt-1 text-xs leading-5 text-pm-muted">Gli incidenti e i ripristini vengono confermati dopo due controlli programmati. Gli avvisi non dipendono dal queue worker.</p>
        </div>
        <span class="rounded-full px-3 py-1 text-xs font-bold {{ $infrastructureAlerts['email_enabled'] ? 'bg-pm-success-subtle text-pm-success' : 'bg-pm-warning-subtle text-pm-warning' }}">
            {{ $infrastructureAlerts['email_enabled'] ? 'Email configurata' : 'Email non configurata' }}
        </span>
    </div>

    @if (! $infrastructureAlerts['ready'])
        <p class="text-sm text-pm-warning">Applica le migrazioni per attivare gli avvisi.</p>
    @elseif (! $infrastructureAlerts['last_checked_at'] || now()->timestamp - $infrastructureAlerts['last_checked_at'] > 900)
        <p class="text-sm text-pm-warning">Nessun controllo automatico recente. Verifica l'attività pianificata in Coolify.</p>
    @else
        <p class="text-xs text-pm-muted">Ultimo controllo automatico: {{ now('Europe/Rome')->setTimestamp($infrastructureAlerts['last_checked_at'])->format('d/m/Y · H:i') }}</p>
    @endif

    @if ($infrastructureAlerts['ready'])
        <div class="rounded-xl border border-pm-border bg-pm-subtle p-3">
            <h4 class="text-sm font-bold text-pm-text">Incidenti confermati attivi</h4>
            @forelse ($infrastructureAlerts['active'] as $name)
                <p class="mt-2 text-sm text-pm-warning">{{ $name }} — da verificare</p>
            @empty
                <p class="mt-2 text-xs text-pm-muted">Nessun incidente confermato registrato.</p>
            @endforelse
        </div>

        <h4 class="text-sm font-bold text-pm-text">Ultimi eventi</h4>
        @forelse ($infrastructureAlerts['events'] as $event)
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-pm-border p-3">
                <div class="min-w-0">
                    <p class="text-sm font-bold text-pm-text">{{ $event['name'] }} — {{ match ($event['severity']) { 'ok' => 'Ripristinato', 'error' => 'Errore', default => 'Da verificare' } }}</p>
                    <p class="mt-1 text-xs text-pm-muted">{{ now('Europe/Rome')->setTimestamp($event['time'])->format('d/m/Y · H:i') }}</p>
                </div>
                <span class="text-xs font-semibold {{ match ($event['delivery']) { 'submitted' => 'text-pm-success', 'failed', 'uncertain' => 'text-pm-warning', default => 'text-pm-muted' } }}">
                    {{ match ($event['delivery']) { 'submitted' => 'Email affidata al servizio', 'pending' => 'Email in attesa', 'sending' => 'Tentativo in corso', 'failed' => 'Invio non riuscito', 'uncertain' => 'Esito invio sconosciuto', default => 'Solo storico' } }}
                </span>
            </div>
        @empty
            <p class="text-xs text-pm-muted">Nessun evento registrato.</p>
        @endforelse
    @endif
</div>
