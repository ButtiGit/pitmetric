@php
    $it = app()->getLocale() === 'it';
    $palette = [
        ($it ? 'Marchio' : 'Brand') => ['brand', 'brand-hover', 'brand-pressed', 'brand-on'],
        ($it ? 'Superfici e testo' : 'Surfaces and text') => ['page', 'nav', 'surface', 'elevated', 'subtle', 'border', 'border-strong', 'text', 'text-secondary', 'muted', 'checker'],
        ($it ? 'Azioni e interazione' : 'Actions and interaction') => ['accent', 'accent-hover', 'action-hover', 'accent-pressed', 'accent-text', 'text-on-accent', 'accent-subtle', 'focus', 'hover', 'selected', 'disabled-surface', 'disabled-text'],
        ($it ? 'Stati operativi' : 'Operational states') => ['success', 'success-subtle', 'warning', 'warning-subtle', 'danger', 'danger-subtle', 'info', 'info-subtle'],
        ($it ? 'Serie dei grafici' : 'Chart series') => ['chart-series-1', 'chart-series-2', 'chart-series-3', 'chart-series-4'],
    ];
    $dimensions = ['control-height', 'control-radius', 'card-radius', 'dialog-radius', 'section-gap', 'control-font', 'label-font', 'elevation-shadow'];
    $variants = [
        'neutral' => $it ? 'Non pianificato' : 'Unscheduled',
        'success' => $it ? 'Completato' : 'Complete',
        'warning' => $it ? 'In corso' : 'In progress',
        'danger' => $it ? 'Bloccato' : 'Blocked',
        'info' => $it ? 'Pianificato' : 'Planned',
    ];
@endphp

<x-layouts::app :title="__('pitmetric.design_system.title')">
    <div data-pm-design-system class="mx-auto grid w-full min-w-0 max-w-[1400px] gap-6 px-3 py-5 pb-32 sm:px-6 lg:px-8 lg:pb-10">
        <x-pitmetric.page-header :title="__('pitmetric.design_system.title')" :description="__('pitmetric.design_system.description')" />

        <section class="pm-panel grid min-w-0 gap-4 p-4 sm:p-5" aria-labelledby="ds-theme">
            <h2 id="ds-theme" class="text-lg font-semibold">{{ $it ? 'Anteprima tema' : 'Theme preview' }}</h2>
            <div class="flex flex-wrap items-center gap-3">
                <flux:radio.group x-data variant="segmented" x-model="$flux.appearance">
                    <flux:radio value="light" icon="sun">{{ __('Light') }}</flux:radio>
                    <flux:radio value="dark" icon="moon">{{ __('Dark') }}</flux:radio>
                    <flux:radio value="system" icon="computer-desktop">{{ __('System') }}</flux:radio>
                </flux:radio.group>
                <x-pitmetric.sunlight-toggle />
            </div>
            <p class="text-sm text-pm-text-secondary">{{ $it ? 'Questi comandi modificano la preferenza di aspetto del browser, anche nelle altre pagine.' : 'These controls update the browser appearance preference, including other pages.' }}</p>
        </section>

        <section class="grid min-w-0 gap-4" aria-labelledby="ds-palette">
            <h2 id="ds-palette" class="text-lg font-semibold">{{ $it ? 'Palette e token colore' : 'Palette and colour tokens' }}</h2>
            <p class="text-sm text-pm-text-secondary">{{ $it ? 'Valori letti direttamente dallo stile attivo, senza duplicare la palette.' : 'Values read directly from the active stylesheet, without duplicating the palette.' }} <code class="break-all">resources/css/brand-tokens.css</code> · <code class="break-all">resources/css/app.css</code></p>
            @foreach ($palette as $group => $tokens)
                <section class="pm-panel grid min-w-0 gap-3 p-4 sm:p-5">
                    <h3 class="font-semibold">{{ $group }}</h3>
                    <div class="grid min-w-0 gap-2 min-[440px]:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        @foreach ($tokens as $token)
                            <div class="flex min-w-0 items-center gap-3 rounded-md border border-pm-border bg-pm-elevated p-2" data-pm-ds-token="--pm-{{ $token }}">
                                <span aria-hidden="true" data-pm-ds-swatch class="size-10 shrink-0 rounded border border-pm-border-strong" style="background-color: var(--pm-{{ $token }})"></span>
                                <div class="min-w-0">
                                    <code class="block break-all text-xs font-semibold text-pm-text">--pm-{{ $token }}</code>
                                    <span data-pm-ds-value class="block break-all font-mono text-xs text-pm-text-secondary">—</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </section>

        <section class="pm-panel grid min-w-0 gap-4 p-4 sm:p-5" aria-labelledby="ds-scale">
            <h2 id="ds-scale" class="text-lg font-semibold">{{ $it ? 'Scala e tipografia' : 'Scale and typography' }}</h2>
            <dl class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($dimensions as $token)
                    <div class="grid min-w-0 gap-1 rounded-md border border-pm-border p-3" data-pm-ds-token="--pm-{{ $token }}">
                        <dt class="break-all font-mono text-xs text-pm-text-secondary">--pm-{{ $token }}</dt>
                        <dd class="font-mono font-semibold" data-pm-ds-value>—</dd>
                    </div>
                @endforeach
            </dl>
            <div class="grid gap-2 border-t border-pm-border pt-3">
                <p class="text-2xl font-semibold tracking-tight">Instrument Sans</p>
                <p class="text-sm text-pm-text-secondary">{{ $it ? 'Testo secondario e descrizioni' : 'Secondary text and descriptions' }}</p>
                <p class="tabular-nums text-3xl font-semibold">1:02.384</p>
            </div>
        </section>

        <section class="grid min-w-0 gap-3" aria-labelledby="ds-components">
            <h2 id="ds-components" class="text-lg font-semibold">{{ $it ? 'Componenti operativi' : 'Operational components' }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <x-pitmetric.metric-card :label="$it ? 'Miglior giro' : 'Best lap'" value="1:02.384" variant="neutral" />
                <x-pitmetric.metric-card :label="$it ? 'Veicoli pronti' : 'Vehicles ready'" value="3/3" variant="success" />
                <x-pitmetric.metric-card :label="$it ? 'Controlli da fare' : 'Checks due'" value="2" variant="warning" />
                <x-pitmetric.metric-card :label="$it ? 'Lavori bloccati' : 'Blocked work'" value="1" variant="danger" />
            </div>
            <div class="pm-panel grid gap-3 p-4 sm:p-5">
                <h3 class="font-semibold">{{ $it ? 'Indicatori di stato' : 'Status badges' }}</h3>
                <div class="flex flex-wrap items-start gap-2">
                    @foreach ($variants as $variant => $label)
                        <x-pitmetric.status-badge :label="$label" :variant="$variant" />
                    @endforeach
                </div>
                <h3 class="font-semibold">{{ $it ? 'Messaggi di riscontro' : 'Feedback notices' }}</h3>
                <div class="grid gap-2 lg:grid-cols-2">
                    @foreach (array_slice($variants, 1, null, true) as $variant => $label)
                        <x-pitmetric.feedback :variant="$variant" :title="$label">{{ $it ? 'Esempio di riscontro operativo.' : 'Sample operational feedback.' }}</x-pitmetric.feedback>
                    @endforeach
                </div>
            </div>
            <div class="grid gap-3 lg:grid-cols-2">
                <x-pitmetric.empty-state :title="$it ? 'Nessun record' : 'No records'" :description="$it ? 'I dati saranno visibili dopo il primo inserimento.' : 'Data will appear after the first entry.'">
                    <x-slot:icon><flux:icon.inbox class="size-8" /></x-slot:icon>
                </x-pitmetric.empty-state>
                <x-pitmetric.loading-card :label="$it ? 'Sessione' : 'Session'" :message="$it ? 'Caricamento in corso…' : 'Loading…'" :detail="true" />
            </div>
        </section>

        <section class="pm-panel grid min-w-0 gap-4 p-4 sm:p-5" aria-labelledby="ds-controls">
            <h2 id="ds-controls" class="text-lg font-semibold">{{ $it ? 'Controlli e modali' : 'Controls and dialogs' }}</h2>
            <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                <div class="grid gap-1">
                    <label class="pm-label" for="ds-name">{{ $it ? 'Nome sessione' : 'Session name' }}</label>
                    <input id="ds-name" class="pm-input" type="text" value="FP1">
                </div>
                <div class="grid gap-1">
                    <label class="pm-label" for="ds-type">{{ $it ? 'Tipo' : 'Type' }}</label>
                    <select id="ds-type" class="pm-input"><option>{{ $it ? 'Prove libere' : 'Practice' }}</option><option>{{ $it ? 'Qualifica' : 'Qualifying' }}</option></select>
                </div>
                <div class="grid gap-1">
                    <label class="pm-label" for="ds-invalid">{{ $it ? 'Pressione (bar)' : 'Pressure (bar)' }}</label>
                    <input id="ds-invalid" class="pm-input" type="text" value="abc" aria-invalid="true" aria-describedby="ds-invalid-error">
                    <p id="ds-invalid-error" class="text-sm text-pm-danger">{{ $it ? 'Inserisci un valore numerico.' : 'Enter a numeric value.' }}</p>
                </div>
                <div class="grid gap-1">
                    <label class="pm-label" for="ds-disabled">{{ $it ? 'Campo disabilitato' : 'Disabled field' }}</label>
                    <input id="ds-disabled" class="pm-input" type="text" value="—" disabled>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <x-crud-modal id="ds-preview-dialog" :title="$it ? 'Anteprima modale' : 'Dialog preview'" :trigger="$it ? 'Apri modale' : 'Open dialog'" permission="manage-updates">
                    <p class="text-sm text-pm-text-secondary">{{ $it ? 'Nessun dato viene salvato: questa è una anteprima del componente reale.' : 'No data is saved: this is a preview of the real component.' }}</p>
                </x-crud-modal>
                <x-crud-modal id="ds-secondary-dialog" :title="$it ? 'Azione secondaria' : 'Secondary action'" :trigger="$it ? 'Secondaria' : 'Secondary'" trigger-class="pm-ghost-button" permission="manage-updates">
                    <p>{{ $it ? 'Esempio di azione secondaria.' : 'Example secondary action.' }}</p>
                </x-crud-modal>
                <x-crud-modal id="ds-danger-dialog" :title="$it ? 'Conferma azione' : 'Confirm action'" :trigger="$it ? 'Elimina (anteprima)' : 'Delete (preview)'" trigger-class="pm-danger-button" permission="manage-updates">
                    <x-pitmetric.feedback variant="warning">{{ $it ? 'Esempio di conferma: non verrà eliminato alcun record.' : 'Confirmation example: no record will be deleted.' }}</x-pitmetric.feedback>
                </x-crud-modal>
                <button type="button" class="pm-race-button" disabled>{{ $it ? 'Disabilitato' : 'Disabled' }}</button>
            </div>
            <div class="overflow-x-auto rounded-md border border-pm-border">
                <table class="pm-data-table w-full text-left text-sm">
                    <caption class="sr-only">{{ $it ? 'Anteprima tabella' : 'Table preview' }}</caption>
                    <thead><tr><th scope="col">{{ $it ? 'Sessione' : 'Session' }}</th><th scope="col">{{ $it ? 'Stato' : 'Status' }}</th></tr></thead>
                    <tbody>
                        <tr><td>FP1</td><td><x-pitmetric.status-badge :label="$variants['success']" variant="success" /></td></tr>
                        <tr><td>FP2</td><td><x-pitmetric.status-badge :label="$variants['info']" variant="info" /></td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts::app>
