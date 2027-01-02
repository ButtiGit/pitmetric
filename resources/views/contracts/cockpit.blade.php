<x-layouts::app :title="__('driver-cockpit.title')">
    <div class="pitmetric-app pm-mobile-page-with-dock min-h-full bg-pm-page p-3 sm:p-6" data-pm-driver-cockpit>
        <div class="mx-auto grid max-w-7xl min-w-0 gap-4 [overflow-wrap:anywhere] sm:gap-6">
            <div class="flex min-w-0 flex-wrap items-end justify-between gap-3">
                <x-pitmetric.page-header :title="__('driver-cockpit.title')" :description="__('driver-cockpit.subtitle')" />
                <a class="pm-ghost-button min-h-11 whitespace-nowrap" href="{{ route('contracts.index') }}" wire:navigate>{{ __('driver-cockpit.open_legacy') }}</a>
            </div>
            <x-contracts.feedback />
            @unless(auth()->user()?->can('team-write'))
                <p class="text-sm font-semibold text-pm-text-secondary">{{ __('driver-cockpit.read_only') }}</p>
            @endunless

            @if ($driver === null)
                <section class="pm-panel grid min-w-0 gap-4 p-4 sm:p-6">
                    <div class="flex min-w-0 flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="text-xl font-bold text-pm-text">{{ __('driver-cockpit.choose_driver') }}</h2>
                            <p class="mt-1 text-sm leading-6 text-pm-text-secondary">{{ __('driver-cockpit.actions.select_driver') }}</p>
                        </div>
                        @can('create', \App\Models\Driver::class)
                            <x-crud-modal id="cockpit-create-driver" :title="__('driver-cockpit.new_driver')" :trigger="__('driver-cockpit.new_driver')" size="max-w-lg">
                                @php
                                    $field = static fn (string $key): mixed => old('_pm_dialog') === 'cockpit-create-driver' ? old($key) : null;
                                @endphp
                                <form action="{{ route('drivers.store') }}" method="POST" class="grid min-w-0 gap-4">
                                    @csrf
                                    <input type="hidden" name="from_cockpit" value="1">
                                    <input type="hidden" name="_pm_dialog" value="cockpit-create-driver">
                                    <label class="grid gap-2"><span class="pm-label">{{ __('driver-cockpit.name') }}</span><input class="pm-input" name="display_name" maxlength="120" value="{{ $field('display_name') ?? $search }}" required></label>
                                    <label class="grid gap-2"><span class="pm-label">{{ __('driver-cockpit.number') }}</span><input class="pm-input" name="racing_number" maxlength="20" value="{{ $field('racing_number') }}"></label>
                                    <label class="grid gap-2"><span class="pm-label">{{ __('driver-cockpit.licence') }}</span><input class="pm-input" name="licence_reference" maxlength="80" value="{{ $field('licence_reference') }}"></label>
                                    <label class="grid gap-2"><span class="pm-label">{{ __('prints.notes') }}</span><textarea class="pm-input" name="notes" maxlength="2000">{{ $field('notes') }}</textarea></label>
                                    <button class="pm-race-button min-h-11" type="submit">{{ __('Save') }}</button>
                                </form>
                            </x-crud-modal>
                        @endcan
                    </div>
                    <form action="{{ route('drivers.cockpit') }}" method="GET" class="grid min-w-0 gap-2 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end" role="search">
                        <label class="grid min-w-0 gap-2">
                            <span class="pm-label">{{ __('driver-cockpit.search') }}</span>
                            <input class="pm-input min-w-0" type="search" name="q" value="{{ $search }}" maxlength="120" autocomplete="off">
                        </label>
                        <button class="pm-ghost-button min-h-11 whitespace-nowrap" type="submit">{{ __('driver-cockpit.search_action') }}</button>
                    </form>
                    <div class="grid min-w-0 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @forelse ($drivers as $candidate)
                            <a class="grid min-h-20 min-w-0 grid-cols-[auto_minmax(0,1fr)] items-center gap-3 rounded-xl border border-pm-border bg-pm-subtle p-3 text-pm-text transition-colors hover:border-pm-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pm-accent motion-reduce:transition-none" href="{{ route('drivers.cockpit', ['driver_id' => $candidate->id]) }}" data-pm-cockpit-driver="{{ $candidate->id }}" wire:navigate>
                                <span class="grid size-12 shrink-0 place-items-center rounded-lg border border-pm-border-strong bg-pm-surface font-mono text-lg font-bold [font-variant-numeric:slashed-zero_tabular-nums]">{{ filled($candidate->racing_number) ? \Illuminate\Support\Str::limit($candidate->racing_number, 4) : '—' }}</span>
                                <span class="grid min-w-0 gap-1">
                                    <span class="font-bold leading-5">{{ $candidate->display_name }}</span>
                                    <span class="text-sm text-pm-text-secondary">{{ $candidate->trashed() ? __('driver-cockpit.archived') : ($candidate->status === 'active' ? __('contracts.states.active') : __('driver-cockpit.inactive')) }}</span>
                                </span>
                            </a>
                        @empty
                            <p class="text-sm leading-6 text-pm-text-secondary sm:col-span-2 lg:col-span-3">{{ __('driver-cockpit.search_empty') }}</p>
                        @endforelse
                    </div>
                    {{ $drivers->links() }}
                </section>
            @else
                <section class="pm-panel min-w-0 overflow-hidden p-4 sm:p-6" data-pm-cockpit-dossier>
                    <div class="flex min-w-0 flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-pm-text-secondary">{{ __('driver-cockpit.driver') }} @if(filled($driver->racing_number)) · #{{ $driver->racing_number }}@endif</p>
                            <h2 class="mt-1 text-2xl font-black leading-tight text-pm-text" data-pm-cockpit-selected-driver>{{ $driver->display_name }}</h2>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <x-pitmetric.status-badge :label="$driver->trashed() ? __('driver-cockpit.archived') : ($driver->status === 'active' ? __('contracts.states.active') : __('driver-cockpit.inactive'))" :variant="! $driver->trashed() && $driver->status === 'active' ? 'success' : 'warning'" />
                                @if ($driver->licence_reference)<span class="text-sm text-pm-text-secondary">{{ __('driver-cockpit.licence') }}: {{ $driver->licence_reference }}</span>@endif
                            </div>
                        </div>
                        <a class="pm-ghost-button min-h-11 whitespace-nowrap" href="{{ route('drivers.cockpit') }}" wire:navigate>{{ __('driver-cockpit.change_driver') }}</a>
                    </div>
                    <div class="mt-4 flex min-w-0 flex-wrap items-center justify-between gap-3 rounded-xl border border-pm-border-strong bg-pm-subtle p-4">
                        <div class="min-w-0" data-pm-cockpit-next="{{ $next }}">
                            <p class="text-sm font-semibold text-pm-text-secondary">{{ __('driver-cockpit.next') }}</p>
                            <p class="mt-1 font-bold leading-6 text-pm-text">{{ __('driver-cockpit.actions.'.$next) }}</p>
                        </div>
                        @if ($next === 'new_contract' && $canCreateContract && $vehicles->isNotEmpty())
                            <x-crud-modal id="cockpit-create-contract" :title="__('contracts.new')" :description="__('driver-cockpit.new_contract_help')" :trigger="__('contracts.new')">
                                <x-contracts.create-form :$driver :$vehicles :$championships dialog="cockpit-create-contract" />
                            </x-crud-modal>
                        @elseif (in_array($next, ['review_contract', 'review_kart', 'review_parts', 'review_configuration', 'linked'], true))
                            @php
                                $destination = match ($next) {
                                'review_contract' => route('contracts.show', $contract),
                                'review_kart' => route('garage.index'),
                                'review_parts' => route('components.index'),
                                'review_configuration' => route('configurations.index', ['vehicle_id' => $vehicle?->id]),
                                default => route('maintenance.index', ['vehicle_id' => $vehicle?->id]),
                                };
                            @endphp
                            <a class="pm-ghost-button min-h-11 whitespace-nowrap" href="{{ $destination }}" wire:navigate>{{ __('driver-cockpit.next_action.'.$next) }}</a>
                        @endif
                    </div>
                </section>

                <div class="grid min-w-0 gap-3 sm:grid-cols-2 xl:grid-cols-4" data-pm-cockpit-chain>
                    <section class="pm-panel grid min-w-0 content-start gap-3 p-4" data-pm-cockpit-step="driver">
                        <div class="flex items-center gap-2 text-sm font-bold text-pm-text-secondary"><flux:icon.users class="size-5 shrink-0 text-pm-accent" />{{ __('driver-cockpit.driver') }}</div>
                        <h3 class="text-lg font-bold text-pm-text">{{ $driver->display_name }}</h3>
                        <p class="text-sm text-pm-text-secondary">{{ __('driver-cockpit.number') }}: {{ $driver->racing_number ?? '—' }}</p>
                        @if ($driver->notes)<details class="text-sm leading-6 text-pm-text-secondary"><summary class="cursor-pointer font-semibold text-pm-text">{{ __('prints.notes') }}</summary><p class="mt-2 whitespace-pre-wrap [hanging-punctuation:first_last]">{{ $driver->notes }}</p></details>@endif
                    </section>
                    <section class="pm-panel grid min-w-0 content-start gap-3 p-4" data-pm-cockpit-step="contract">
                        <div class="flex items-center gap-2 text-sm font-bold text-pm-text-secondary"><flux:icon.document-text class="size-5 shrink-0 text-pm-accent" />{{ __('driver-cockpit.contract') }}</div>
                        @if ($contract)
                            @php
                                $total = $contract->initial_races + (int) $contract->extra_races;
                                $remaining = max(0, $total - (int) $contract->consumed);
                            @endphp
                            <h3 class="text-lg font-bold text-pm-text">{{ $contract->season }}</h3>
                            <div class="flex flex-wrap gap-2">
                                <x-pitmetric.status-badge :label="__('contracts.states.'.$contract->status)" :variant="$contract->status === 'active' ? 'success' : 'neutral'" />
                                <x-pitmetric.status-badge :label="__('driver-cockpit.period.'.$period)" :variant="$period === 'current' ? 'neutral' : 'warning'" />
                            </div>
                            <p class="text-sm text-pm-text-secondary tabular-nums">{{ $contract->starts_on->format('d/m/Y') }} – {{ $contract->ends_on->format('d/m/Y') }}</p>
                            <div class="rounded-lg border border-pm-border bg-pm-subtle p-3">
                                <p class="text-sm font-semibold text-pm-text-secondary">{{ __('contracts.remaining') }}</p>
                                <p class="mt-1 text-3xl font-black text-pm-text [font-variant-numeric:slashed-zero_tabular-nums]" data-pm-cockpit-remaining>{{ $remaining }}<span class="text-base text-pm-text-secondary"> / {{ $total }}</span></p>
                                <p class="text-sm text-pm-text-secondary">{{ __('contracts.consumed') }}: {{ (int) $contract->consumed }}</p>
                            </div>
                            <x-contracts.contract-actions :$contract />
                            <a class="pm-ghost-button min-h-11 whitespace-nowrap" href="{{ route('contracts.show', $contract) }}" wire:navigate>{{ __('contracts.open') }}</a>
                        @else
                            <p class="text-sm leading-6 text-pm-text-secondary">{{ __('driver-cockpit.no_contract') }}</p>
                        @endif
                        @if ($canCreateContract)
                            @if ($vehicles->isNotEmpty() && $next !== 'new_contract')
                                <x-crud-modal id="cockpit-create-contract" :title="__('contracts.new')" :description="__('driver-cockpit.new_contract_help')" :trigger="$contract ? __('contracts.new') : null" trigger-class="pm-ghost-button">
                                    <x-contracts.create-form :$driver :$vehicles :$championships dialog="cockpit-create-contract" />
                                </x-crud-modal>
                            @elseif ($vehicles->isEmpty())
                                <p class="text-sm leading-5 text-pm-warning">{{ __('driver-cockpit.no_vehicles') }}</p>
                                <a class="pm-ghost-button min-h-11" href="{{ route('garage.index') }}" wire:navigate>{{ __('driver-cockpit.next_action.review_kart') }}</a>
                            @endif
                        @endif
                    </section>
                    <section class="pm-panel grid min-w-0 content-start gap-3 p-4" data-pm-cockpit-step="kart">
                        <div class="flex items-center gap-2 text-sm font-bold text-pm-text-secondary"><flux:icon.truck class="size-5 shrink-0 text-pm-accent" />{{ __('driver-cockpit.kart') }}</div>
                        @if ($vehicle)
                            <h3 class="text-lg font-bold text-pm-text">{{ $vehicle->name }}</h3>
                            <p class="text-sm text-pm-text-secondary">{{ __('driver-cockpit.contract_kart') }} @if($vehicle->identifier) · {{ $vehicle->identifier }}@endif</p>
                            <x-pitmetric.status-badge :label="$vehicle->trashed() ? __('driver-cockpit.archived') : ($vehicle->status === 'active' ? __('contracts.states.active') : __('driver-cockpit.inactive'))" :variant="! $vehicle->trashed() && $vehicle->status === 'active' ? 'success' : 'warning'" />
                            <a class="pm-ghost-button min-h-11 whitespace-nowrap" href="{{ route('garage.index', ['record' => $vehicle->id]).'#vehicle-'.$vehicle->id }}" wire:navigate>{{ __('driver-cockpit.next_action.review_kart') }}</a>
                        @else
                            <p class="text-sm leading-6 text-pm-text-secondary">{{ __($contract ? 'driver-cockpit.vehicle_missing' : 'driver-cockpit.no_kart') }}</p>
                        @endif
                    </section>
                    <section class="pm-panel grid min-w-0 content-start gap-3 p-4" data-pm-cockpit-step="parts">
                        <div class="flex items-center gap-2 text-sm font-bold text-pm-text-secondary"><flux:icon.wrench-screwdriver class="size-5 shrink-0 text-pm-accent" />{{ __('driver-cockpit.parts') }}</div>
                        @if ($vehicle)
                            <p class="text-3xl font-black text-pm-text [font-variant-numeric:slashed-zero_tabular-nums]" data-pm-cockpit-parts-count>{{ $installations?->total() ?? 0 }}</p>
                            <p class="text-sm text-pm-text-secondary">{{ __('driver-cockpit.current_parts') }}</p>
                            @if ($partsHaveIssues)<p class="text-sm leading-5 text-pm-warning">{{ __('driver-cockpit.parts_issue') }}</p>@endif
                            @if ($configuration)
                                <x-pitmetric.status-badge :label="__('driver-cockpit.configuration_match')" variant="success" />
                                <p class="text-sm leading-5 text-pm-text-secondary">{{ $configuration->configuration->name }} · v{{ $configuration->version_number }}</p>
                            @else
                                <p class="text-sm leading-5 text-pm-warning">{{ __('driver-cockpit.configuration_missing') }}</p>
                            @endif
                            <a class="pm-ghost-button min-h-11 whitespace-nowrap" href="#cockpit-parts">{{ __('driver-cockpit.parts') }}</a>
                        @else
                            <p class="text-sm leading-6 text-pm-text-secondary">{{ __('driver-cockpit.not_assigned') }}</p>
                        @endif
                    </section>
                </div>

                <div class="grid min-w-0 gap-4 lg:grid-cols-2">
                    <section class="pm-panel grid min-w-0 content-start gap-3 p-4 sm:p-5" data-pm-cockpit-contracts>
                        <h2 class="text-lg font-bold text-pm-text">{{ __('driver-cockpit.other_contracts') }}</h2>
                        @forelse ($contracts as $option)
                            <a class="flex min-w-0 flex-wrap items-center justify-between gap-2 rounded-lg border p-3 text-pm-text focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pm-accent {{ $contract?->id === $option->id ? 'border-pm-accent bg-pm-subtle' : 'border-pm-border hover:border-pm-accent' }}" href="{{ route('drivers.cockpit', ['driver_id' => $driver->id, 'contract_id' => $option->id]) }}" @if($contract?->id === $option->id) aria-current="true" @endif data-pm-cockpit-contract="{{ $option->id }}" wire:navigate>
                                <span class="min-w-0"><span class="block font-bold">{{ $option->season }} · {{ $option->vehicle?->name ?? '—' }}</span><span class="block text-sm text-pm-text-secondary">{{ $option->starts_on->format('d/m/Y') }} – {{ $option->ends_on->format('d/m/Y') }} · {{ __('contracts.states.'.$option->status) }}</span></span>
                                @if ($contract?->id === $option->id)<span class="text-sm font-bold text-pm-text">{{ __('driver-cockpit.selected') }}</span>@endif
                            </a>
                        @empty
                            <p class="text-sm leading-6 text-pm-text-secondary">{{ __('driver-cockpit.no_contract') }}</p>
                        @endforelse
                        {{ $contracts->links() }}
                    </section>
                    <section class="pm-panel grid min-w-0 content-start gap-3 p-4 sm:p-5" data-pm-cockpit-participations>
                        <h2 class="text-lg font-bold text-pm-text">{{ __('driver-cockpit.recent_participations') }}</h2>
                        @forelse ($participations as $participation)
                            <div class="grid min-w-0 gap-1 rounded-lg border border-pm-border p-3 text-sm text-pm-text-secondary">
                                <span class="font-semibold text-pm-text">{{ $participation->raceEvent?->name ?? '—' }}</span>
                                <span>{{ __('contracts.states.'.$participation->status) }} · {{ $participation->vehicle?->name ?? '—' }}</span>
                                @if ($participation->status === 'confirmed' && $participation->raceEvent?->status === 'cancelled')
                                    <p class="font-semibold text-pm-warning">{{ __('contracts.event_cancelled') }}</p>
                                @endif
                                <x-contracts.participation-edit :$participation />
                            </div>
                        @empty
                            <p class="text-sm leading-6 text-pm-text-secondary">{{ __('driver-cockpit.no_participations') }}</p>
                        @endforelse
                        @if ($contract)<a class="pm-ghost-button min-h-11" href="{{ route('contracts.show', $contract) }}" wire:navigate>{{ __('driver-cockpit.all_participations') }}</a>@endif
                    </section>
                </div>

                @if ($contract)
                    <section class="pm-panel grid min-w-0 gap-3 p-4 sm:p-5" data-pm-cockpit-history>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h2 class="text-lg font-bold text-pm-text">{{ __('contracts.history') }}</h2>
                            <span class="text-sm text-pm-text-secondary">{{ __('driver-cockpit.revision') }} {{ $contract->revision }}</span>
                        </div>
                        @forelse ($changes as $change)
                            <article class="grid min-w-0 gap-1 rounded-lg border border-pm-border p-3 text-sm text-pm-text-secondary">
                                <p class="font-bold text-pm-text">{{ __('contracts.kinds.'.$change->kind) }} · {{ $change->created_at->copy()->timezone('Europe/Rome')->format('d/m/Y H:i') }}</p>
                                <p>{{ $change->actor_name }} · {{ __('contracts.delta') }}: {{ $change->delta > 0 ? '+' : '' }}{{ $change->delta }}</p>
                                <p class="whitespace-pre-wrap">{{ $change->reason }}</p>
                            </article>
                        @empty
                            <p class="text-sm text-pm-text-secondary">{{ __('contracts.empty_history') }}</p>
                        @endforelse
                        <a class="pm-ghost-button min-h-11" href="{{ route('contracts.show', $contract) }}" wire:navigate>{{ __('driver-cockpit.full_history') }}</a>
                    </section>
                @endif

                @if ($vehicle)
                    <section id="cockpit-parts" class="pm-panel grid min-w-0 scroll-mt-24 gap-3 p-4 sm:p-5" data-pm-cockpit-installations>
                        <div class="flex min-w-0 flex-wrap justify-between gap-3">
                            <div class="min-w-0">
                                <h2 class="text-lg font-bold text-pm-text">{{ __('driver-cockpit.current_parts') }} · {{ $vehicle->name }}</h2>
                                <p class="mt-1 text-sm leading-6 text-pm-text-secondary">{{ __('driver-cockpit.current_state') }}</p>
                            </div>
                            <a class="pm-ghost-button min-h-11 whitespace-nowrap" href="{{ route('components.index') }}" wire:navigate>{{ __('driver-cockpit.next_action.review_parts') }}</a>
                        </div>
                        <div class="grid min-w-0 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            @forelse ($installations as $installation)
                                <article class="grid min-w-0 gap-2 rounded-xl border border-pm-border bg-pm-subtle p-3" data-pm-cockpit-installation>
                                    <p class="text-sm text-pm-text-secondary">{{ $installation->component?->type?->name ?? __('driver-cockpit.parts') }} @if($installation->position_or_role) · {{ $installation->position_or_role }}@endif</p>
                                    <h3 class="font-bold text-pm-text">{{ $installation->component?->name ?? __('driver-cockpit.not_assigned') }}</h3>
                                    @if ($installation->component?->serial_number)<p class="font-mono text-sm text-pm-text-secondary">{{ $installation->component->serial_number }}</p>@endif
                                    <p class="text-sm text-pm-text-secondary">{{ $installation->installed_at->format('d/m/Y') }}</p>
                                    <x-pitmetric.status-badge :label="$installation->component && ! $installation->component->trashed() && $installation->component->status === 'active' ? __('contracts.states.active') : __('driver-cockpit.no_status')" :variant="$installation->component && ! $installation->component->trashed() && $installation->component->status === 'active' ? 'success' : 'warning'" />
                                </article>
                            @empty
                                <p class="text-sm leading-6 text-pm-text-secondary sm:col-span-2 lg:col-span-3">{{ __('driver-cockpit.no_parts') }}</p>
                            @endforelse
                        </div>
                        {{ $installations?->links() }}
                    </section>
                @endif
            @endif
        </div>
    </div>
</x-layouts::app>
