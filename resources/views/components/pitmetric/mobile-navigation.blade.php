@php
    $it = app()->getLocale() === 'it';
    $navigation = app(\App\Services\WorkspaceNavigation::class);
    $sections = $navigation->sections(auth()->user());
    $quickActions = $navigation->mobileActions(auth()->user());
    $canPit = collect($sections)->flatMap(fn ($section) => $section['items'])->contains('route', 'pit-mode.index');
    $trackCurrent = request()->routeIs('events.*', 'sessions.*', 'circuits.*', 'championships.*', 'tasks.*');
    $garageCurrent = request()->routeIs('garage.*', 'components.*', 'configurations.*', 'setups.*', 'maintenance.*');
@endphp

<nav class="pm-mobile-bottom-nav lg:hidden" aria-label="{{ $it ? 'Navigazione mobile' : 'Mobile navigation' }}" data-pm-mobile-bottom-nav>
    <a href="{{ route('dashboard') }}" wire:navigate class="pm-mobile-nav-item {{ request()->routeIs('dashboard') ? 'is-current' : '' }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif>
        <flux:icon.home class="size-5" />
        <span>{{ $it ? 'Home' : 'Home' }}</span>
    </a>
    <a href="{{ route('events.index') }}" wire:navigate class="pm-mobile-nav-item {{ $trackCurrent ? 'is-current' : '' }}" @if ($trackCurrent) aria-current="page" @endif>
        <flux:icon.calendar-days class="size-5" />
        <span>{{ $it ? 'Weekend' : 'Weekend' }}</span>
    </a>
    @if ($canPit)
        <a href="{{ route('pit-mode.index') }}" wire:navigate class="pm-mobile-nav-item pm-mobile-nav-item--pit {{ request()->routeIs('pit-mode.*') ? 'is-current' : '' }}" @if (request()->routeIs('pit-mode.*')) aria-current="page" @endif>
            <span class="pm-mobile-nav-pit-icon"><flux:icon.bolt class="size-5" /></span>
            <span>Pit</span>
        </a>
    @else
        <button type="button" class="pm-mobile-nav-item" data-pm-command-open data-pm-mobile-search-trigger aria-haspopup="dialog" aria-controls="pm-command-palette">
            <flux:icon.magnifying-glass class="size-5" />
            <span>{{ __('mobile-actions.search') }}</span>
        </button>
    @endif
    <a href="{{ route('garage.index') }}" wire:navigate class="pm-mobile-nav-item {{ $garageCurrent ? 'is-current' : '' }}" @if ($garageCurrent) aria-current="page" @endif>
        <flux:icon.truck class="size-5" />
        <span>Garage</span>
    </a>
    <button type="button" class="pm-mobile-nav-item" data-pm-mobile-more-trigger aria-haspopup="dialog" aria-controls="pm-mobile-more-menu" aria-expanded="false">
        <flux:icon.squares-2x2 class="size-5" />
        <span>{{ $it ? 'Altro' : 'More' }}</span>
    </button>
</nav>

<dialog id="pm-mobile-more-menu" class="pm-mobile-more-sheet lg:hidden" data-pm-mobile-more aria-labelledby="pm-mobile-more-title">
    <div class="pm-mobile-sheet-handle"></div>
    <div class="pm-mobile-sheet-header">
        <div>
            <p class="pm-mobile-cockpit-eyebrow">PITMETRIC</p>
            <h2 id="pm-mobile-more-title">{{ $it ? 'Vai dove ti serve' : 'Go where you need' }}</h2>
        </div>
        <button type="button" class="pm-mobile-sheet-close" data-pm-mobile-more-close aria-label="{{ $it ? 'Chiudi' : 'Close' }}"><flux:icon.x-mark class="size-5" /></button>
    </div>

    <div class="pm-mobile-more-body">
        <button type="button" data-pm-command-open class="pm-ghost-button w-full justify-start" aria-haspopup="dialog" aria-controls="pm-command-palette">
            <flux:icon.magnifying-glass class="size-5 shrink-0" />{{ __('workspace-search.title') }}
        </button>

        @if ($quickActions !== [])
            <section aria-labelledby="pm-mobile-actions-title" data-pm-mobile-quick-actions>
                <h3 id="pm-mobile-actions-title" class="pm-mobile-more-heading">{{ __('mobile-actions.title') }}</h3>
                <div class="pm-mobile-more-grid">
                    @foreach ($quickActions as $action)
                        <a href="{{ route($action['route']) }}#{{ $action['dialog'] }}" data-pm-mobile-quick-action="{{ $action['dialog'] }}">
                            <flux:icon :name="$action['icon']" class="size-5 shrink-0" />
                            <span>{{ $action['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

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
