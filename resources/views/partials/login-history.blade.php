@php($history = $this->loginHistory)

<section class="mt-8 space-y-4 border-t border-pm-border pt-6" aria-labelledby="login-history-heading">
    <div>
        <h2 id="login-history-heading" class="font-medium text-pm-text">{{ __('Login history') }}</h2>
        <flux:text>{{ __('Last 50 successful sign-ins in the past 90 days. The history does not store raw IP addresses or device identifiers.') }}</flux:text>
    </div>

    @if (! $history['available'])
        <flux:text>{{ __('Login history is being activated.') }}</flux:text>
    @else
        @forelse ($history['events'] as $event)
            <div wire:key="login-event-{{ $event['id'] }}" class="flex flex-col gap-1 rounded-lg border border-pm-border bg-pm-surface p-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="font-medium text-pm-text">{{ $event['label'] }}</p>
                    <flux:text>{{ $event['channel'] === 'mobile' ? __('Mobile / PWA') : __('Browser') }}</flux:text>
                </div>
                <flux:text class="tabular-nums">{{ $event['occurred_at'] }}</flux:text>
            </div>
        @empty
            <flux:text>{{ __('No successful sign-ins recorded yet.') }}</flux:text>
        @endforelse
    @endif
</section>
