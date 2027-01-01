@php
    $technicalSetup = $setup ?? null;
    $setupDialog = $technicalSetup ? 'edit-technical-setup-'.$technicalSetup->id : 'create-technical-setup';
    $setupOld = static fn (string $key, mixed $default = null): mixed => old('_pm_dialog') === $setupDialog ? old($key, $default) : $default;
    $setupValues = $technicalSetup?->values ?? [];
    $fieldValue = static fn (string $key): mixed => $setupOld($key, $setupValues[$key] ?? '');
    $initialVehicle = $technicalSetup?->vehicle ?? $vehicles->firstWhere('id', $setupOld('vehicle_id'));
    $initialIsKart = $initialVehicle?->category === 'kart';
    $legacyGearParts = [];
    preg_match('/^\s*(\d+)\s*\/\s*(\d+)\s*$/', (string) ($setupValues['final_drive'] ?? ''), $legacyGearParts);
    $pinionValue = $setupOld('pinion_teeth', $setupValues['pinion_teeth'] ?? ($legacyGearParts[1] ?? ''));
    $crownValue = $setupOld('crown_teeth', $setupValues['crown_teeth'] ?? ($legacyGearParts[2] ?? ''));
@endphp

<div class="grid gap-5" x-data="{ isKart: @js($initialIsKart), advanced: false, camberMode: @js((string) ($fieldValue('camber_mode') ?: 'degrees')), casterMode: @js((string) ($fieldValue('caster_mode') ?: 'degrees')), geometrySides: @js((string) ($fieldValue('geometry_side_mode') ?: 'combined')), rearWidthMode: @js((string) ($fieldValue('rear_width_mode') ?: 'track')) }">
    <div class="grid gap-4 md:grid-cols-2">
        @if (! $technicalSetup)
            <label class="grid gap-2">
                <span class="pm-label">{{ $it ? 'Mezzo' : 'Vehicle' }}</span>
                <select class="pm-input" name="vehicle_id" required x-on:change="isKart = $event.target.selectedOptions[0]?.dataset.category === 'kart'">
                    <option value="">{{ $it ? 'Seleziona mezzo' : 'Select vehicle' }}</option>
                    @foreach ($vehicles as $vehicle)
                        <option value="{{ $vehicle->id }}" data-category="{{ $vehicle->category }}" @selected((string) $setupOld('vehicle_id') === (string) $vehicle->id)>{{ $vehicle->name }}</option>
                    @endforeach
                </select>
            </label>
        @else
            <div class="rounded-xl border border-pm-border bg-pm-subtle p-4">
                <p class="pm-label">{{ $it ? 'Mezzo' : 'Vehicle' }}</p>
                <p class="mt-2 font-bold text-pm-text">{{ $technicalSetup->vehicle->name }}</p>
            </div>
        @endif

        <label class="grid gap-2">
            <span class="pm-label">{{ $it ? 'Nome setup' : 'Setup name' }}</span>
            <input class="pm-input" name="name" maxlength="120" required value="{{ $setupOld('name', $technicalSetup?->name) }}" placeholder="Dry baseline">
        </label>
    </div>

    <label class="grid gap-2">
        <span class="pm-label">{{ $it ? 'Descrizione / condizioni' : 'Description / conditions' }}</span>
        <textarea class="pm-input min-h-20" name="description" maxlength="2000" placeholder="{{ $it ? 'Asciutto, pista gommata, temperatura media...' : 'Dry, rubbered track, medium temperature...' }}">{{ $setupOld('description', $technicalSetup?->description) }}</textarea>
    </label>

    <section class="rounded-xl border border-pm-border bg-pm-subtle p-4">
        <p class="text-[11px] font-black uppercase tracking-[0.12em] text-pm-accent"><span x-show="isKart">{{ $it ? 'Pressioni a freddo · prima della sessione' : 'Cold tyre pressures · before the session' }}</span><span x-show="!isKart">{{ $it ? 'Gomme' : 'Tyres' }}</span></p>
        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach (['tyre_pressure_fl' => 'FL', 'tyre_pressure_fr' => 'FR', 'tyre_pressure_rl' => 'RL', 'tyre_pressure_rr' => 'RR'] as $key => $label)
                <label class="grid gap-2"><span class="pm-label">{{ $label }} · bar</span><input class="pm-input" name="{{ $key }}" type="number" inputmode="decimal" min="0" max="10" step="0.01" value="{{ $fieldValue($key) }}"></label>
            @endforeach
        </div>
        <p x-show="isKart" class="mt-3 text-xs text-pm-muted">{{ $it ? 'Questi valori vengono fissati nello snapshot quando registri la sessione. Le pressioni a caldo si aggiungono dopo, nello storico sessioni.' : 'These values are captured when the session is recorded. Hot pressures are added afterwards in session history.' }}</p>
    </section>

    <section class="rounded-xl border border-pm-border bg-pm-subtle p-4">
        <p class="text-[11px] font-black uppercase tracking-[0.12em] text-pm-accent">{{ $it ? 'Telaio e geometria' : 'Chassis & geometry' }}</p>
        <p x-show="isKart" class="mt-2 text-xs text-pm-muted">{{ $it ? 'Scegli come misuri ogni regolazione. Gradi, tacche, fori e riferimenti non vengono convertiti tra loro; lo snapshot conserva il valore originale.' : 'Choose how you measure each adjustment. Degrees, notches, holes and references are never automatically converted; the snapshot preserves the original reading.' }}</p>
        <div x-show="isKart" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Misura camber' : 'Camber measurement' }}</span>
                <select class="pm-input" name="camber_mode" x-model="camberMode" x-bind:disabled="!isKart">
                    <option value="degrees">{{ $it ? 'Gradi (°)' : 'Degrees (°)' }}</option><option value="notches">{{ $it ? 'Tacche' : 'Notches' }}</option><option value="holes">{{ $it ? 'Fori' : 'Holes' }}</option><option value="position">{{ $it ? 'Posizione / riferimento' : 'Position / reference' }}</option>
                </select>
            </label>
            <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Misura caster' : 'Caster measurement' }}</span>
                <select class="pm-input" name="caster_mode" x-model="casterMode" x-bind:disabled="!isKart">
                    <option value="degrees">{{ $it ? 'Gradi (°)' : 'Degrees (°)' }}</option><option value="notches">{{ $it ? 'Tacche' : 'Notches' }}</option><option value="holes">{{ $it ? 'Fori' : 'Holes' }}</option><option value="position">{{ $it ? 'Posizione / riferimento' : 'Position / reference' }}</option>
                </select>
            </label>
            <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Lati anteriori' : 'Front sides' }}</span>
                <select class="pm-input" name="geometry_side_mode" x-model="geometrySides" x-bind:disabled="!isKart">
                    <option value="combined">{{ $it ? 'Valore unico' : 'Combined value' }}</option><option value="separate">{{ $it ? 'Sinistra e destra' : 'Left and right' }}</option>
                </select>
            </label>
            <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Misura posteriore' : 'Rear measurement' }}</span>
                <select class="pm-input" name="rear_width_mode" x-model="rearWidthMode" x-bind:disabled="!isKart">
                    <option value="track">{{ $it ? 'Carreggiata' : 'Track width' }}</option><option value="axle">{{ $it ? 'Lunghezza assale' : 'Axle length' }}</option><option value="both">{{ $it ? 'Entrambe' : 'Both' }}</option>
                </select>
            </label>
        </div>
        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach (['camber' => ['Camber', '-15', '15', 'camberMode'], 'caster' => ['Caster', '-15', '30', 'casterMode']] as $kind => [$label, $min, $max, $modeVar])
                <label class="grid gap-2" x-show="!isKart || (geometrySides === 'combined' && {{ $modeVar }} === 'degrees')"><span class="pm-label">{{ $label }} {{ $it ? 'ant. (°)' : 'front (°)' }}</span><input class="pm-input" name="{{ $kind }}_front_deg" type="number" inputmode="decimal" min="{{ $min }}" max="{{ $max }}" step="0.01" value="{{ $fieldValue($kind.'_front_deg') }}" x-bind:disabled="isKart && (geometrySides !== 'combined' || {{ $modeVar }} !== 'degrees')"></label>
                <label class="grid gap-2" x-show="isKart && geometrySides === 'combined' && {{ $modeVar }} !== 'degrees'" x-cloak><span class="pm-label">{{ $label }} · {{ $it ? 'riferimento' : 'reference' }}</span><input class="pm-input" name="{{ $kind }}_front_position" maxlength="40" value="{{ $fieldValue($kind.'_front_position') }}" placeholder="{{ $it ? 'Es. tacca 2, foro A' : 'E.g. notch 2, hole A' }}" x-bind:disabled="!isKart || geometrySides !== 'combined' || {{ $modeVar }} === 'degrees'"></label>
                @foreach (['left' => ($it ? 'SX' : 'Left'), 'right' => ($it ? 'DX' : 'Right')] as $side => $sideLabel)
                    <label class="grid gap-2" x-show="isKart && geometrySides === 'separate' && {{ $modeVar }} === 'degrees'" x-cloak><span class="pm-label">{{ $label }} {{ $sideLabel }} (°)</span><input class="pm-input" name="{{ $kind }}_front_{{ $side }}_deg" type="number" inputmode="decimal" min="{{ $min }}" max="{{ $max }}" step="0.01" value="{{ $fieldValue($kind.'_front_'.$side.'_deg') }}" x-bind:disabled="!isKart || geometrySides !== 'separate' || {{ $modeVar }} !== 'degrees'"></label>
                    <label class="grid gap-2" x-show="isKart && geometrySides === 'separate' && {{ $modeVar }} !== 'degrees'" x-cloak><span class="pm-label">{{ $label }} {{ $sideLabel }} · {{ $it ? 'riferimento' : 'reference' }}</span><input class="pm-input" name="{{ $kind }}_front_{{ $side }}_position" maxlength="40" value="{{ $fieldValue($kind.'_front_'.$side.'_position') }}" placeholder="A / 2" x-bind:disabled="!isKart || geometrySides !== 'separate' || {{ $modeVar }} === 'degrees'"></label>
                @endforeach
            @endforeach
            <label class="grid gap-2" x-show="isKart"><span class="pm-label">{{ $it ? 'Carreggiata ant. (mm)' : 'Front track width (mm)' }}</span><input class="pm-input" name="track_width_front_mm" type="number" inputmode="numeric" min="500" max="3000" step="1" value="{{ $fieldValue('track_width_front_mm') }}"></label>
            <label class="grid gap-2" x-show="isKart && rearWidthMode !== 'axle'"><span class="pm-label">{{ $it ? 'Carreggiata post. (mm)' : 'Rear track width (mm)' }}</span><input class="pm-input" name="track_width_rear_mm" type="number" inputmode="numeric" min="500" max="3000" step="1" value="{{ $fieldValue('track_width_rear_mm') }}" x-bind:disabled="!isKart || rearWidthMode === 'axle'"></label>
            <label class="grid gap-2" x-show="isKart && rearWidthMode !== 'track'" x-cloak><span class="pm-label">{{ $it ? 'Lunghezza assale post. (mm)' : 'Rear axle length (mm)' }}</span><input class="pm-input" name="rear_axle_length_mm" type="number" inputmode="numeric" min="300" max="2000" step="1" value="{{ $fieldValue('rear_axle_length_mm') }}" x-bind:disabled="!isKart || rearWidthMode === 'track'"></label>
            <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Altezza ant. (mm)' : 'Front ride height (mm)' }}</span><input class="pm-input" name="ride_height_front_mm" type="number" min="0" max="500" step="0.1" value="{{ $fieldValue('ride_height_front_mm') }}"></label>
            <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Altezza post. (mm)' : 'Rear ride height (mm)' }}</span><input class="pm-input" name="ride_height_rear_mm" type="number" min="0" max="500" step="0.1" value="{{ $fieldValue('ride_height_rear_mm') }}"></label>
            <label class="grid gap-2" x-show="!isKart || advanced"><span class="pm-label">{{ $it ? 'Camber post. (°)' : 'Rear camber (°)' }}</span><input class="pm-input" name="camber_rear_deg" type="number" min="-15" max="15" step="0.01" value="{{ $fieldValue('camber_rear_deg') }}"></label>
            <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Toe ant. (mm)' : 'Front toe (mm)' }}</span><input class="pm-input" name="toe_front_mm" type="number" min="-20" max="20" step="0.01" value="{{ $fieldValue('toe_front_mm') }}"></label>
            <label class="grid gap-2" x-show="!isKart || advanced"><span class="pm-label">{{ $it ? 'Toe post. (mm)' : 'Rear toe (mm)' }}</span><input class="pm-input" name="toe_rear_mm" type="number" min="-20" max="20" step="0.01" value="{{ $fieldValue('toe_rear_mm') }}"></label>
            <label class="grid gap-2" x-show="!isKart || advanced"><span class="pm-label">{{ $it ? 'Barra ant.' : 'Front anti-roll' }}</span><input class="pm-input" name="anti_roll_front" type="number" min="0" max="100" step="0.1" value="{{ $fieldValue('anti_roll_front') }}"></label>
            <label class="grid gap-2" x-show="!isKart || advanced"><span class="pm-label">{{ $it ? 'Barra post.' : 'Rear anti-roll' }}</span><input class="pm-input" name="anti_roll_rear" type="number" min="0" max="100" step="0.1" value="{{ $fieldValue('anti_roll_rear') }}"></label>
        </div>
        <p x-show="isKart" class="mt-3 text-xs text-pm-muted">{{ $it ? 'La carreggiata è la larghezza del kart; la lunghezza dell’assale è una misura diversa. Salvale entrambe solo se le rilevi entrambe.' : 'Track width is the vehicle width; axle length is a different measurement. Save both only if you measure both.' }}</p>
    </section>

    <section class="rounded-xl border border-pm-border bg-pm-subtle p-4">
        <p class="text-[11px] font-black uppercase tracking-[0.12em] text-pm-accent">{{ $it ? 'Trasmissione' : 'Drivetrain' }}</p>
        <div x-show="isKart" x-data="{ pinion: @js((string) $pinionValue), crown: @js((string) $crownValue) }" class="mt-3 grid gap-3 sm:grid-cols-2">
            <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Denti pignone' : 'Pinion teeth' }}</span><input class="pm-input" name="pinion_teeth" type="number" inputmode="numeric" min="1" max="200" step="1" x-model="pinion" value="{{ $pinionValue }}" placeholder="11"></label>
            <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Denti corona' : 'Crown teeth' }}</span><input class="pm-input" name="crown_teeth" type="number" inputmode="numeric" min="1" max="200" step="1" x-model="crown" value="{{ $crownValue }}" placeholder="43"></label>
            <div class="rounded-lg border border-pm-border bg-pm-panel p-3 sm:col-span-2" aria-live="polite">
                <span class="pm-label">{{ $it ? 'Rapporto calcolato · corona ÷ pignone' : 'Calculated ratio · crown ÷ pinion' }}</span>
                <strong class="mt-1 block font-mono text-lg text-pm-text" x-text="Number(pinion) > 0 && Number(crown) > 0 ? (Number(crown) / Number(pinion)).toFixed(3) + ':1' : '—'"></strong>
            </div>
        </div>
        <label class="mt-3 grid gap-2" x-show="!isKart || advanced"><span class="pm-label">{{ $it ? 'Rapporto finale manuale / precedente' : 'Manual / legacy final drive' }}</span><input class="pm-input" name="final_drive" maxlength="30" value="{{ $fieldValue('final_drive') }}" placeholder="11/43"><span x-show="isKart" class="text-xs text-pm-muted">{{ $it ? 'Usato soltanto quando non specifichi pignone e corona.' : 'Used only when pinion and crown are not specified.' }}</span></label>
        <p x-show="isKart" class="mt-3 text-xs text-pm-muted">{{ $it ? 'Inserisci entrambi i numeri: PitMetric salva anche il formato pignone/corona. I vecchi rapporti restano disponibili nei parametri avanzati.' : 'Enter both values: PitMetric also saves pinion/crown notation. Older ratios remain available under advanced parameters.' }}</p>
    </section>

    <button class="pm-ghost-button justify-center" type="button" x-show="isKart" x-on:click="advanced = !advanced" x-text="advanced ? @js($it ? 'Nascondi parametri avanzati' : 'Hide advanced parameters') : @js($it ? 'Mostra parametri avanzati' : 'Show advanced parameters')"></button>

    <section class="rounded-xl border border-pm-border bg-pm-subtle p-4" x-show="!isKart || advanced">
        <p class="text-[11px] font-black uppercase tracking-[0.12em] text-pm-accent">{{ $it ? 'Controlli, aero e altri parametri' : 'Controls, aero & other parameters' }}</p>
        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <label class="grid gap-2"><span class="pm-label">Brake bias (%)</span><input class="pm-input" name="brake_bias_pct" type="number" min="0" max="100" step="0.1" value="{{ $fieldValue('brake_bias_pct') }}"></label>
            <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Differenziale ingresso (%)' : 'Differential entry (%)' }}</span><input class="pm-input" name="differential_entry_pct" type="number" min="0" max="100" step="0.1" value="{{ $fieldValue('differential_entry_pct') }}"></label>
            <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Differenziale uscita (%)' : 'Differential exit (%)' }}</span><input class="pm-input" name="differential_exit_pct" type="number" min="0" max="100" step="0.1" value="{{ $fieldValue('differential_exit_pct') }}"></label>
            <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Aero anteriore' : 'Front aero' }}</span><input class="pm-input" name="aero_front" type="number" min="0" max="100" step="0.1" value="{{ $fieldValue('aero_front') }}"></label>
            <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Aero posteriore' : 'Rear aero' }}</span><input class="pm-input" name="aero_rear" type="number" min="0" max="100" step="0.1" value="{{ $fieldValue('aero_rear') }}"></label>
            <label class="grid gap-2"><span class="pm-label">{{ $it ? 'Carburante target (L)' : 'Fuel target (L)' }}</span><input class="pm-input" name="fuel_target_l" type="number" min="0" max="500" step="0.1" value="{{ $fieldValue('fuel_target_l') }}"></label>
        </div>
    </section>

    <label class="grid gap-2">
        <span class="pm-label">{{ $it ? 'Costo lavoro (€)' : 'Work cost (€)' }}</span>
        <input class="pm-input" name="operation_cost" type="number" min="0" max="1000000" step="0.01">
        <span class="text-xs text-pm-muted">{{ $it ? 'Opzionale · viene registrato automaticamente nei Costi.' : 'Optional · automatically recorded in Expenses.' }}</span>
    </label>
</div>
