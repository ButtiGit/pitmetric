@props(['title' => null, 'showQuickCapture' => false])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
        @include('partials.sunlight-preference')
        <meta name="robots" content="noindex, nofollow">
    </head>
    <body class="pm-document-scroll min-h-screen overflow-x-clip bg-[#0b0d10] text-zinc-100">
        <flux:sidebar sticky collapsible="mobile" class="pm-mobile-sidebar border-e border-[#242932] bg-[#111317]">
            <flux:sidebar.header class="border-b border-white/5 pb-4"><a href="{{ route('dashboard') }}" wire:navigate aria-label="PitMetric"><img src="{{ asset('brand/pitmetric-primary-dark.svg') }}" alt="PitMetric" class="h-8 w-auto max-w-44"></a><flux:sidebar.collapse class="lg:hidden" /></flux:sidebar.header>

            @php
                $activityOpen = request()->routeIs('tasks.*') || request()->routeIs('championships.*') || request()->routeIs('events.*') || request()->routeIs('sessions.*') || request()->routeIs('circuits.*');
                $vehicleOpen = request()->routeIs('garage.*') || request()->routeIs('components.*') || request()->routeIs('component-installations.*') || request()->routeIs('configurations.*') || request()->routeIs('setups.*') || request()->routeIs('maintenance.*');
                $performanceOpen = request()->routeIs('timing.*') || request()->routeIs('telemetry.*') || request()->routeIs('insights.*');
                $managementOpen = request()->routeIs('calendar.*') || request()->routeIs('contracts.*') || request()->routeIs('expenses.*') || request()->routeIs('team.*') || request()->routeIs('control-center.*');
                $studioOpen = request()->routeIs('studio.*');
            @endphp

            <flux:sidebar.nav class="min-h-0 flex-1 overflow-y-auto pt-4 pe-1">
                <flux:sidebar.group :heading="__('pitmetric.nav.platform')" class="grid gap-1">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>{{ __('Dashboard') }}</flux:sidebar.item>

                    <details name="pitmetric-sidebar-section" class="group/sidebar-section mt-1" @if ($activityOpen) open @endif>
                        <summary class="flex cursor-pointer list-none items-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold text-zinc-300 transition hover:bg-white/5 hover:text-zinc-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500 group-open/sidebar-section:bg-white/5 group-open/sidebar-section:text-white [&::-webkit-details-marker]:hidden">
                            <flux:icon.calendar-days class="size-4 shrink-0" />
                            <span class="min-w-0 flex-1">{{ app()->getLocale() === 'it' ? 'Pista e gare' : 'Track & races' }}</span>
                            <flux:icon.chevron-right class="size-4 shrink-0 transition-transform duration-200 group-open/sidebar-section:rotate-90" />
                        </summary>
                        <div class="ml-3 mt-1 grid gap-1 border-l border-white/10 pl-2">
                            @if (auth()->user()->hasDatabaseAccess() || auth()->user()->can('manage-updates'))
                                <flux:sidebar.item icon="clipboard-document-check" :href="route('tasks.index')" :current="request()->routeIs('tasks.*')">{{ __('tasks.title') }}</flux:sidebar.item>
                            @endif
                            @if (auth()->user()->hasDatabaseAccess() || auth()->user()->can('manage-updates'))
                                <flux:sidebar.item icon="flag" :href="route('championships.index')" :current="request()->routeIs('championships.*')">{{ __('championship.title') }}</flux:sidebar.item>
                            @endif
                            <flux:sidebar.item icon="calendar-days" :href="route('events.index')" :current="request()->routeIs('events.*')">{{ __('demo.nav.events') }}</flux:sidebar.item>
                            <flux:sidebar.item icon="flag" :href="route('sessions.index')" :current="request()->routeIs('sessions.*')">{{ __('demo.nav.sessions') }}</flux:sidebar.item>
                            <flux:sidebar.item icon="map" :href="route('circuits.index')" :current="request()->routeIs('circuits.*')">{{ __('demo.nav.circuits') }}</flux:sidebar.item>
                        </div>
                    </details>

                    <details name="pitmetric-sidebar-section" class="group/sidebar-section mt-1" @if ($vehicleOpen) open @endif>
                        <summary class="flex cursor-pointer list-none items-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold text-zinc-300 transition hover:bg-white/5 hover:text-zinc-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500 group-open/sidebar-section:bg-white/5 group-open/sidebar-section:text-white [&::-webkit-details-marker]:hidden">
                            <flux:icon.truck class="size-4 shrink-0" />
                            <span class="min-w-0 flex-1">{{ app()->getLocale() === 'it' ? 'Garage e tecnica' : 'Garage & technical' }}</span>
                            <flux:icon.chevron-right class="size-4 shrink-0 transition-transform duration-200 group-open/sidebar-section:rotate-90" />
                        </summary>
                        <div class="ml-3 mt-1 grid gap-1 border-l border-white/10 pl-2">
                            <flux:sidebar.item icon="truck" :href="route('garage.index')" :current="request()->routeIs('garage.*')">{{ __('demo.nav.garage') }}</flux:sidebar.item>
                            <flux:sidebar.item icon="wrench-screwdriver" :href="route('components.index')" :current="request()->routeIs('components.*') || request()->routeIs('component-installations.*')">{{ __('demo.nav.components') }}</flux:sidebar.item>
                            <flux:sidebar.item icon="squares-2x2" :href="route('configurations.index')" :current="request()->routeIs('configurations.*')">{{ __('demo.nav.configurations') }}</flux:sidebar.item>
                            <flux:sidebar.item icon="adjustments-horizontal" :href="route('setups.index')" :current="request()->routeIs('setups.*')">{{ app()->getLocale() === 'it' ? 'Setup tecnici' : 'Technical setups' }}</flux:sidebar.item>
                            <flux:sidebar.item icon="clipboard-document-check" :href="route('maintenance.index')" :current="request()->routeIs('maintenance.*')">{{ __('demo.nav.maintenance') }}</flux:sidebar.item>
                        </div>
                    </details>

                    <details name="pitmetric-sidebar-section" class="group/sidebar-section mt-1" @if ($performanceOpen) open @endif>
                        <summary class="flex cursor-pointer list-none items-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold text-zinc-300 transition hover:bg-white/5 hover:text-zinc-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500 group-open/sidebar-section:bg-white/5 group-open/sidebar-section:text-white [&::-webkit-details-marker]:hidden">
                            <flux:icon.chart-bar class="size-4 shrink-0" />
                            <span class="min-w-0 flex-1">{{ app()->getLocale() === 'it' ? 'Analisi e dati' : 'Data & analysis' }}</span>
                            <flux:icon.chevron-right class="size-4 shrink-0 transition-transform duration-200 group-open/sidebar-section:rotate-90" />
                        </summary>
                        <div class="ml-3 mt-1 grid gap-1 border-l border-white/10 pl-2">
                            <flux:sidebar.item icon="clock" :href="route('timing.index')" :current="request()->routeIs('timing.*')">{{ app()->getLocale() === 'it' ? 'Tempi' : 'Timing' }}</flux:sidebar.item>
                            <flux:sidebar.item icon="signal" :href="route('telemetry.index')" :current="request()->routeIs('telemetry.*')">{{ app()->getLocale() === 'it' ? 'Telemetria' : 'Telemetry' }}</flux:sidebar.item>
                            @if (auth()->user()->hasManagerAccess() || auth()->user()->can('manage-updates'))
                                <flux:sidebar.item icon="chart-bar" :href="route('insights.index')" :current="request()->routeIs('insights.*')">Intelligence</flux:sidebar.item>
                            @endif
                        </div>
                    </details>

                    <details name="pitmetric-sidebar-section" class="group/sidebar-section mt-1" @if ($managementOpen) open @endif>
                        <summary class="flex cursor-pointer list-none items-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold text-zinc-300 transition hover:bg-white/5 hover:text-zinc-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500 group-open/sidebar-section:bg-white/5 group-open/sidebar-section:text-white [&::-webkit-details-marker]:hidden">
                            <flux:icon.folder class="size-4 shrink-0" />
                            <span class="min-w-0 flex-1">{{ app()->getLocale() === 'it' ? 'Organizzazione' : 'Organisation' }}</span>
                            <flux:icon.chevron-right class="size-4 shrink-0 transition-transform duration-200 group-open/sidebar-section:rotate-90" />
                        </summary>
                        <div class="ml-3 mt-1 grid gap-1 border-l border-white/10 pl-2">
                            @if (auth()->user()->hasDatabaseAccess() || auth()->user()->can('manage-updates'))
                                <flux:sidebar.item icon="calendar-days" :href="route('calendar.index')" :current="request()->routeIs('calendar.*')">{{ app()->getLocale() === 'it' ? 'Calendario' : 'Calendar' }}</flux:sidebar.item>
                            @endif
                            @if (app(\App\Services\WorkspaceContext::class)->isContractsReady())
                                <flux:sidebar.item icon="document-text" :href="route('contracts.index')" :current="request()->routeIs('contracts.*')" wire:navigate>{{ __('contracts.title') }}</flux:sidebar.item>
                            @endif
                            <flux:sidebar.item icon="banknotes" :href="route('expenses.index')" :current="request()->routeIs('expenses.*')">{{ __('demo.nav.expenses') }}</flux:sidebar.item>
                            @if (auth()->user()->hasDatabaseAccess() || auth()->user()->can('manage-updates'))
                                <flux:sidebar.item icon="clipboard-document-check" href="/syspilot/">SysPilot</flux:sidebar.item>
                            @endif
                            @if (auth()->user()->hasManagerAccess() || auth()->user()->can('manage-updates'))
                                <flux:sidebar.item icon="users" :href="route('team.index')" :current="request()->routeIs('team.*')">Team</flux:sidebar.item>
                                @can('team-manage')
                                    <flux:sidebar.item icon="shield-check" :href="route('control-center.index')" :current="request()->routeIs('control-center.*')">Control Center</flux:sidebar.item>
                                @endcan
                            @endif
                        </div>
                    </details>

                    @can('manage-updates')
                        <details name="pitmetric-sidebar-section" class="group/sidebar-section mt-1" @if ($studioOpen) open @endif>
                            <summary class="flex cursor-pointer list-none items-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold text-zinc-300 transition hover:bg-white/5 hover:text-zinc-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500 group-open/sidebar-section:bg-white/5 group-open/sidebar-section:text-white [&::-webkit-details-marker]:hidden">
                                <flux:icon.cog-6-tooth class="size-4 shrink-0" />
                                <span class="min-w-0 flex-1">{{ __('pitmetric.studio.eyebrow') }}</span>
                                <flux:icon.chevron-right class="size-4 shrink-0 transition-transform duration-200 group-open/sidebar-section:rotate-90" />
                            </summary>
                            <div class="ml-3 mt-1 grid gap-1 border-l border-white/10 pl-2">
                                <flux:sidebar.item icon="pencil-square" :href="route('studio.updates.index')" :current="request()->routeIs('studio.updates.*')">{{ __('pitmetric.studio.nav') }}</flux:sidebar.item>
                                <flux:sidebar.item icon="chart-bar-square" :href="route('studio.site.index')" :current="request()->routeIs('studio.site.*', 'studio.erp.*')">{{ app()->getLocale() === 'it' ? 'Controlli e analisi' : 'Checks and analytics' }}</flux:sidebar.item>
                                @can('manage-backups')
                                    <flux:sidebar.item icon="shield-check" :href="route('studio.backups.index')" :current="request()->routeIs('studio.backups.*')">{{ __('backups.title') }}</flux:sidebar.item>
                                @endcan
                                @can('viewPulse')
                                    <flux:sidebar.item icon="chart-bar" :href="route('pulse')">Performance (Pulse)</flux:sidebar.item>
                                @endcan
                                <flux:sidebar.item icon="inbox" :href="route('studio.mail.index')" :current="request()->routeIs('studio.mail.*')">Inbox</flux:sidebar.item>
                                <flux:sidebar.item icon="bolt" :href="route('studio.f1-live.index')" :current="request()->routeIs('studio.f1-live.*')" wire:navigate>F1 Live</flux:sidebar.item>
                                <flux:sidebar.item icon="paper-airplane" :href="route('studio.outreach.index')" :current="request()->routeIs('studio.outreach.*')">Outreach</flux:sidebar.item>
                                <flux:sidebar.item icon="users" :href="route('studio.users.index')" :current="request()->routeIs('studio.users.*')">{{ __('users.nav') }}</flux:sidebar.item>
                            </div>
                        </details>
                    @endcan
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <flux:sidebar.nav data-pm-sidebar-footer class="mt-auto mb-3 shrink-0 border-t border-white/5 pt-3">
                <details name="pitmetric-sidebar-section" data-pm-sidebar-info class="group/sidebar-section" @if (request()->routeIs('newsletter.*')) open @endif>
                    <summary class="flex cursor-pointer list-none items-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold text-zinc-300 transition hover:bg-white/5 hover:text-zinc-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500 group-open/sidebar-section:bg-white/5 group-open/sidebar-section:text-white [&::-webkit-details-marker]:hidden">
                        <flux:icon.globe-alt class="size-4 shrink-0" />
                        <span class="min-w-0 flex-1">PitMetric</span>
                        <flux:icon.chevron-right class="size-4 shrink-0 transition-transform duration-200 group-open/sidebar-section:rotate-90" />
                    </summary>
                    <div class="ml-3 mt-1 grid max-h-[min(20rem,40dvh)] gap-1 overflow-y-auto border-l border-white/10 pl-2 pr-1">
                        <flux:sidebar.item icon="globe-alt" :href="route('localized.home', ['locale' => app()->getLocale()])">{{ __('pitmetric.nav.home') }}</flux:sidebar.item>
                        <flux:sidebar.item icon="user" :href="route('localized.about', ['locale' => app()->getLocale()])">{{ __('pitmetric.nav.about') }}</flux:sidebar.item>
                        <flux:sidebar.item icon="newspaper" :href="route('localized.updates.index', ['locale' => app()->getLocale()])">{{ __('pitmetric.nav.updates') }}</flux:sidebar.item>
                        <flux:sidebar.item icon="envelope" :href="route('newsletter.edit')" :current="request()->routeIs('newsletter.edit')">{{ __('demo.nav.newsletter') }}</flux:sidebar.item>

                        <div role="group" aria-labelledby="pm-sidebar-language-label" class="mt-2 border-t border-white/5 px-2 pt-3 pb-1">
                            <p id="pm-sidebar-language-label" class="mb-2 text-xs font-medium text-zinc-400">{{ app()->getLocale() === 'it' ? 'Lingua' : 'Language' }}</p>
                            <div class="grid grid-cols-2 gap-1.5">
                                @foreach (['en' => 'EN', 'it' => 'IT'] as $locale => $label)
                                    <form method="POST" action="{{ route('locale.update') }}">
                                        @csrf
                                        <input type="hidden" name="locale" value="{{ $locale }}">
                                        <button type="submit" aria-label="{{ $locale === 'it' ? __('pitmetric.language.italian') : __('pitmetric.language.english') }}" aria-pressed="{{ app()->getLocale() === $locale ? 'true' : 'false' }}" class="w-full rounded-lg px-2 py-2 font-mono text-xs font-semibold tracking-[0.08em] transition {{ app()->getLocale() === $locale ? 'bg-[#E10600] text-white shadow-sm' : 'text-zinc-500 hover:bg-white/5 hover:text-zinc-200' }}">{{ $label }}</button>
                                    </form>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </details>
            </flux:sidebar.nav>

            <x-pitmetric.sunlight-toggle shell class="mx-2 mb-2 shrink-0" />
            <x-desktop-user-menu class="hidden shrink-0 border-t border-white/5 pt-3 lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <flux:header data-pm-mobile-header class="pm-mobile-header sticky top-0 z-40 border-b border-white/5 bg-[#111317]/95 backdrop-blur-xl lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />
            <a href="{{ route('dashboard') }}" class="ml-1 inline-flex min-w-0 max-w-[8.5rem] items-center" wire:navigate aria-label="PitMetric">
                <img src="{{ asset('brand/pitmetric-primary-dark.svg') }}" alt="PitMetric" class="h-7 min-w-0 max-w-full w-auto object-contain">
            </a>
            <flux:spacer />
            <x-pitmetric.sunlight-toggle compact shell />
            <flux:dropdown position="top" align="end"><flux:profile :initials="auth()->user()->initials()" icon-trailing="chevron-down" /><flux:menu><flux:menu.radio.group><div class="p-0 text-sm font-normal"><div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm"><flux:avatar :name="auth()->user()->name" :initials="auth()->user()->initials()" /><div class="grid min-w-0 flex-1 text-start text-sm leading-tight"><flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading><flux:text class="truncate">{{ auth()->user()->email }}</flux:text></div></div></div></flux:menu.radio.group><flux:menu.separator /><flux:menu.radio.group><flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>{{ __('Settings') }}</flux:menu.item></flux:menu.radio.group><flux:menu.separator /><form method="POST" action="{{ route('logout') }}" class="w-full">@csrf<flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full cursor-pointer" data-test="logout-button">{{ __('Log out') }}</flux:menu.item></form></flux:menu></flux:dropdown>
        </flux:header>

        {{ $slot }}
        <div class="pitmetric-app pm-floating-actions bg-transparent" data-pm-floating-actions>
            <x-pitmetric.context-help />
            @if ($showQuickCapture)
                <x-pitmetric.quick-capture />
            @endif
        </div>
        @persist('toast')<flux:toast.group><flux:toast /></flux:toast.group>@endpersist
        @fluxScripts
    </body>
</html>
