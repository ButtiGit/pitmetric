<x-layouts::app.sidebar_demo :title="$title ?? null" :section="$section ?? 'dashboard'">
    <flux:main data-pm-workspace data-pm-draft-account="{{ auth()->id() }}" class="pitmetric-app pm-mobile-shell-main min-w-0 overflow-x-clip">
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar_demo>
