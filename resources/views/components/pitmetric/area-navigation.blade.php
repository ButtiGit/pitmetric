@php
    $sections = app(\App\Services\WorkspaceNavigation::class)->sections(auth()->user());
    $activeArea = collect($sections)->first(fn ($section) => collect($section['items'])->contains(fn ($item) => $item['contextual'] && request()->routeIs(...$item['patterns'])));
@endphp

@if ($activeArea)
    <div data-pm-area-nav-shell>
        <nav data-pm-area-nav aria-label="{{ $activeArea['label'] }}" class="mx-4 flex min-w-0 flex-col gap-2 rounded-xl border border-pm-border bg-pm-surface p-3 sm:mx-6 lg:mx-8">
            <p class="px-2 text-xs font-semibold text-pm-text-secondary">{{ $activeArea['label'] }}</p>
            <div data-pm-area-links class="flex flex-wrap gap-1">
                @foreach ($activeArea['items'] as $item)
                    @if ($item['contextual'])
                        @php($active = request()->routeIs(...$item['patterns']))
                        <a data-pm-nav-route="{{ $item['route'] }}" href="{{ route($item['route']) }}" @if ($active) aria-current="page" @endif
                            class="inline-flex min-h-11 items-center rounded-lg border px-3 py-2 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pm-accent {{ $active ? 'border-pm-accent/40 bg-pm-accent-subtle text-pm-text' : 'border-transparent text-pm-text-secondary hover:bg-pm-hover hover:text-pm-text' }}">
                            {{ $item['label'] }}
                        </a>
                    @endif
                @endforeach
            </div>
        </nav>
    </div>
@endif
