@props(['compact' => false, 'shell' => false])

<button type="button"
    {{ $attributes->class(['pm-sunlight-toggle', 'pm-sunlight-toggle--compact' => $compact, 'pm-sunlight-toggle--shell' => $shell]) }}
    data-pm-sunlight-toggle
    aria-pressed="false"
    aria-label="{{ __('pitmetric.appearance.sunlight') }}"
    title="{{ __('pitmetric.appearance.sunlight') }}">
    <flux:icon.sun class="size-5 shrink-0" />
    @unless ($compact)
        <span>{{ __('pitmetric.appearance.sunlight') }}</span>
    @endunless
    <flux:icon.check class="pm-sunlight-check size-4 shrink-0" />
</button>
