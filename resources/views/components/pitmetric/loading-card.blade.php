@props(['label', 'message', 'detail' => false])

<article {{ $attributes->class(['pm-panel min-h-48 min-w-0 p-5 sm:p-6'])->merge(['aria-busy' => 'true', 'data-pm-loading-card' => '']) }}>
    <p class="text-sm font-semibold text-pm-text-secondary">{{ $label }}</p>
    <div class="mt-4 grid gap-2" aria-hidden="true">
        <div class="pm-skeleton {{ $detail ? 'h-6 w-40' : 'h-9 w-36' }} max-w-full"></div>
        @if ($detail)
            <div class="pm-skeleton h-4 w-28 max-w-full"></div>
        @endif
    </div>
    <p class="mt-3 text-sm text-pm-text-secondary" role="status">{{ $message }}</p>
    {{ $slot }}
</article>
