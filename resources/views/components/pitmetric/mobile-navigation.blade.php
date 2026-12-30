@php
    $it = app()->getLocale() === 'it';
    $sections = app(\App\Services\WorkspaceNavigation::class)->sections(auth()->user());
@endphp

<nav class="pm-mobile-bottom-nav lg:hidden" aria-label="{{ $it ? 'Navigazione mobile' : 'Mobile navigation' }}" data-pm-mobile-bottom-nav>
    <a href="{{ route('dashboard') }}" wire:navigate class="pm-mobile-nav-item {{ request()->routeIs('dashboard') ? 'is-current' : '' }}">
        <flux:icon.home class="size-5" />
        <span>{{ $it ? 'Home' : 'Home' }}</span>
    </a>
    <a href="{{ route('events.index') }}" wire:navigate class="pm-mobile-nav-item {{ request()->routeIs('events.*') || request()->routeIs('sessions.*') || request()->routeIs('circuits.*') ? 'is-current' : '' }}">
        <flux:icon.calendar-days class="size-5" />
        <span>{{ $it ? 'Weekend' : 'Weekend' }}</span>
    </a>
    <a href="{{ route('pit-mode.index') }}" wire:navigate class="pm-mobile-nav-item pm-mobile-nav-item--pit {{ request()->routeIs('pit-mode.*') ? 'is-current' : '' }}">
        <span class="pm-mobile-nav-pit-icon"><flux:icon.bolt class="size-5" /></span>
        <span>Pit</span>
    </a>
    <a href="{{ route('garage.index') }}" wire:navigate class="pm-mobile-nav-item {{ request()->routeIs('garage.*') || request()->routeIs('components.*') || request()->routeIs('configurations.*') || request()->routeIs('setups.*') || request()->routeIs('maintenance.*') ? 'is-current' : '' }}">
        <flux:icon.truck class="size-5" />
        <span>Garage</span>
    </a>
    <button type="button" class="pm-mobile-nav-item" data-pm-mobile-more-trigger aria-haspopup="dialog" aria-controls="pm-mobile-more-menu">
        <flux:icon.squares-2x2 class="size-5" />
        <span>{{ $it ? 'Altro' : 'More' }}</span>
    </button>
</nav>

<dialog id="pm-mobile-more-menu" class="pm-mobile-more-sheet lg:hidden" data-pm-mobile-more>
    <div class="pm-mobile-sheet-handle"></div>
    <div class="pm-mobile-sheet-header">
        <div>
            <p class="pm-mobile-cockpit-eyebrow">PITMETRIC</p>
            <h2>{{ $it ? 'Vai dove ti serve' : 'Go where you need' }}</h2>
        </div>
        <button type="button" class="pm-mobile-sheet-close" data-pm-mobile-more-close aria-label="{{ $it ? 'Chiudi' : 'Close' }}"><flux:icon.x-mark class="size-5" /></button>
    </div>

    <div class="pm-mobile-more-body">
        <button type="button" data-pm-command-open class="pm-ghost-button w-full justify-start" aria-haspopup="dialog" aria-controls="pm-command-palette">
            <flux:icon.magnifying-glass class="size-5 shrink-0" />{{ __('workspace-search.title') }}
        </button>

        @foreach ($sections as $section)
            <section data-pm-nav-section="{{ $section['key'] }}">
                <p class="pm-mobile-more-heading">{{ $section['label'] }}</p>
                <div class="pm-mobile-more-grid">
                    @foreach ($section['items'] as $item)
                        <a href="{{ route($item['route']) }}" data-pm-nav-route="{{ $item['route'] }}" @if (request()->routeIs(...$item['patterns'])) aria-current="page" @endif wire:navigate>
                            <flux:icon :name="$item['icon']" class="size-5" />
                            <span>{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                    @if ($section['key'] === 'organisation')
                        <a href="{{ route('profile.edit') }}" wire:navigate><flux:icon.cog class="size-5" /><span>{{ __('Settings') }}</span></a>
                    @endif
                </div>
            </section>
        @endforeach

        @can('manage-updates')
            <section>
                <p class="pm-mobile-more-heading">{{ __('pitmetric.studio.eyebrow') }}</p>
                <div class="pm-mobile-more-grid">
                    <a href="{{ route('studio.updates.index') }}" wire:navigate><flux:icon.pencil-square class="size-5" /><span>{{ __('pitmetric.studio.nav') }}</span></a>
                    <a href="{{ route('studio.site.index') }}" wire:navigate><flux:icon.chart-bar-square class="size-5" /><span>{{ $it ? 'Controlli e analisi' : 'Checks and analytics' }}</span></a>
                    <a href="{{ route('studio.design-system') }}" wire:navigate><flux:icon.squares-2x2 class="size-5" /><span>{{ __('pitmetric.design_system.title') }}</span></a>
                    @can('manage-backups')
                        <a href="{{ route('studio.backups.index') }}" wire:navigate><flux:icon.shield-check class="size-5"/><span>{{ __('backups.title') }}</span></a>
                    @endcan
                    @can('viewPulse')
                        <a href="{{ route('pulse') }}"><flux:icon.chart-bar class="size-5"/><span>Performance (Pulse)</span></a>
                    @endcan
                    <a href="{{ route('studio.mail.index') }}" wire:navigate><flux:icon.inbox class="size-5" /><span>Inbox</span></a>
                    <a href="{{ route('studio.outreach.index') }}" wire:navigate><flux:icon.paper-airplane class="size-5" /><span>Outreach</span></a>
                    <a href="{{ route('studio.users.index') }}" wire:navigate><flux:icon.users class="size-5" /><span>{{ __('users.nav') }}</span></a>
                    <a href="{{ route('studio.f1-live.index') }}" wire:navigate><flux:icon.bolt class="size-5" /><span>F1 Live</span></a>
                </div>
            </section>
        @endcan
    </div>
</dialog>
