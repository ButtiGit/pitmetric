<x-pulse>
    <x-pulse::card cols="full">
        <a href="{{ route('studio.site.index') }}" class="font-semibold underline text-gray-700 dark:text-gray-300">{{ app()->getLocale() === 'it' ? 'Torna a Controlli e analisi' : 'Back to Checks and analytics' }}</a>
        <p class="mt-2 text-sm text-gray-700 dark:text-gray-300">
            @if (config('pulse.enabled'))
                {{ app()->getLocale() === 'it' ? 'Monitoraggio locale attivo. Query identificate tramite impronta, senza SQL o parametri. Le risorse mostrate sono quelle visibili al container.' : 'Local monitoring enabled. Queries are identified by fingerprints, without SQL or parameters. Resources reflect what the container can see.' }}
            @else
                {{ app()->getLocale() === 'it' ? 'Raccolta disattivata. Imposta PULSE_ENABLED=true e ridistribuisci l’applicazione per iniziare a raccogliere nuove metriche.' : 'Recording disabled. Set PULSE_ENABLED=true and redeploy to begin recording new metrics.' }}
            @endif
        </p>
    </x-pulse::card>

    <livewire:pulse.servers cols="full" />
    <livewire:pulse.queues cols="6" />
    <livewire:pulse.slow-jobs cols="6" />
    <livewire:pulse.slow-queries cols="6" without-highlighting />
    <livewire:pulse.slow-requests cols="6" />
</x-pulse>
