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
                $sections = app(\App\Services\WorkspaceNavigation::class)->sections(auth()->user());
                $studioOpen = request()->routeIs('studio.*');
            @endphp

            <flux:sidebar.nav class="min-h-0 flex-1 overflow-y-auto pt-4 pe-1">
                <flux:sidebar.group :heading="__('pitmetric.nav.platform')" class="grid gap-1">
                    <flux:sidebar.item data-pm-command-nav data-pm-nav-route="dashboard" aria-keyshortcuts="Alt+Shift+D" icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>{{ __('Dashboard') }}</flux:sidebar.item>

                    <button type="button" data-pm-command-open class="pm-command-sidebar-trigger" aria-haspopup="dialog" aria-controls="pm-command-palette" aria-keyshortcuts="Control+K Meta+K">
                        <flux:icon.magnifying-glass class="size-5 shrink-0" />
                        <span class="min-w-0 flex-1 text-start">{{ __('workspace-search.title') }}</span>
                        <kbd class="shrink-0 rounded border border-zinc-500 px-1 text-xs">Ctrl K</kbd>
                    </button>

                    @foreach ($sections as $section)
                        @php($active = collect($section['items'])->contains(fn ($item) => request()->routeIs(...$item['patterns'])))
                        <details name="pitmetric-sidebar-section" data-pm-nav-section="{{ $section['key'] }}" class="group/sidebar-section mt-1" @if ($active) open @endif>
                            <summary class="flex cursor-pointer list-none items-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold text-zinc-300 transition hover:bg-white/5 hover:text-zinc-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500 group-open/sidebar-section:bg-white/5 group-open/sidebar-section:text-white [&::-webkit-details-marker]:hidden">
                                <flux:icon :name="$section['icon']" class="size-4 shrink-0" />
                                <span class="min-w-0 flex-1">{{ $section['label'] }}</span>
                                <flux:icon.chevron-right class="size-4 shrink-0 transition-transform duration-200 group-open/sidebar-section:rotate-90" />
                            </summary>
                            <div class="ml-3 mt-1 grid gap-1 border-l border-white/10 pl-2">
                                @foreach ($section['items'] as $item)
                                    @php($current = request()->routeIs(...$item['patterns']))
                                    <flux:sidebar.item :icon="$item['icon']" :href="route($item['route'])" :current="$current" :aria-current="$current ? 'page' : null" data-pm-nav-route="{{ $item['route'] }}" :aria-keyshortcuts="match ($item['route']) { 'garage.index' => 'Alt+Shift+G', 'events.index' => 'Alt+Shift+E', 'sessions.index' => 'Alt+Shift+S', 'maintenance.index' => 'Alt+Shift+M', default => null }">{{ $item['label'] }}</flux:sidebar.item>
                                @endforeach
                                @if ($section['key'] === 'organisation' && (auth()->user()->hasDatabaseAccess() || auth()->user()->can('manage-updates')))
                                    <flux:sidebar.item icon="clipboard-document-check" href="/syspilot/">SysPilot</flux:sidebar.item>
                                @endif
                            </div>
                        </details>
                    @endforeach

                    @can('manage-updates')
                        <details name="pitmetric-sidebar-section" data-pm-nav-section="studio" class="group/sidebar-section mt-1" @if ($studioOpen) open @endif>
                            <summary class="flex cursor-pointer list-none items-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold text-zinc-300 transition hover:bg-white/5 hover:text-zinc-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500 group-open/sidebar-section:bg-white/5 group-open/sidebar-section:text-white [&::-webkit-details-marker]:hidden">
                                <flux:icon.cog-6-tooth class="size-4 shrink-0" />
                                <span class="min-w-0 flex-1">{{ __('pitmetric.studio.eyebrow') }}</span>
                                <flux:icon.chevron-right class="size-4 shrink-0 transition-transform duration-200 group-open/sidebar-section:rotate-90" />
                            </summary>
                            <div class="ml-3 mt-1 grid gap-1 border-l border-white/10 pl-2">
                                <flux:sidebar.item icon="pencil-square" :href="route('studio.updates.index')" :current="request()->routeIs('studio.updates.*')">{{ __('pitmetric.studio.nav') }}</flux:sidebar.item>
                                <flux:sidebar.item icon="chart-bar-square" :href="route('studio.site.index')" :current="request()->routeIs('studio.site.*', 'studio.erp.*')">{{ app()->getLocale() === 'it' ? 'Controlli e analisi' : 'Checks and analytics' }}</flux:sidebar.item>
                                <flux:sidebar.item icon="squares-2x2" :href="route('studio.design-system')" :current="request()->routeIs('studio.design-system')" wire:navigate>{{ __('pitmetric.design_system.title') }}</flux:sidebar.item>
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
            <flux:dropdown position="top" align="end"><flux:profile :initials="auth()->user()->initials()" icon-trailing="chevron-down" /><flux:menu><flux:menu.radio.group><div class="p-0 text-sm font-normal"><div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm"><flux:avatar :name="auth()->user()->name" :initials="auth()->user()->initials()" /><div class="grid min-w-0 flex-1 text-start text-sm leading-tight"><flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading><flux:text class="truncate">{{ auth()->user()->email }}</flux:text></div></div></div></flux:menu.radio.group><flux:menu.separator /><flux:menu.radio.group><flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>{{ __('Settings') }}</flux:menu.item></flux:menu.radio.group><flux:menu.separator /><form data-pm-clear-drafts method="POST" action="{{ route('logout') }}" class="w-full">@csrf<flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full cursor-pointer" data-test="logout-button">{{ __('Log out') }}</flux:menu.item></form></flux:menu></flux:dropdown>
        </flux:header>

        {{ $slot }}
        <x-pitmetric.command-palette />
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
