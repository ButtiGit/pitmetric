@props(['variant' => 'info', 'title' => null])

@php
    $feedbackVariant = in_array($variant, ['success', 'warning', 'danger', 'info'], true) ? $variant : 'info';
    $symbols = ['success' => '+', 'warning' => '!', 'danger' => '!', 'info' => 'i'];
@endphp

<div {{ $attributes->class(['pm-notice', 'pm-notice-'.$feedbackVariant])->merge(['role' => $feedbackVariant === 'danger' ? 'alert' : 'status', 'data-pm-feedback' => $feedbackVariant]) }}>
    <span class="pm-notice-symbol" aria-hidden="true">{{ $symbols[$feedbackVariant] }}</span>
    <div class="min-w-0">
        @if (filled($title))
            <p class="font-semibold">{{ $title }}</p>
        @endif
        {{ $slot }}
    </div>
</div>
