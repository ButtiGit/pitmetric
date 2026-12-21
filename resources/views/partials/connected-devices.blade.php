@php($devices = $this->connectedDevices)

<section class="mt-8 space-y-5 border-t border-pm-border pt-6" aria-labelledby="connected-devices-heading">
    <div>
        <flux:heading id="connected-devices-heading">{{ __('Connected devices') }}</flux:heading>
        <flux:text>{{ __('Review and disconnect devices that can access your account.') }}</flux:text>
    </div>

    @if (session('device_status'))
        <p role="status" class="rounded-lg border border-pm-border bg-pm-surface p-3 text-sm text-pm-text">{{ session('device_status') }}</p>
    @endif

    <div class="space-y-3">
        <flux:heading>{{ __('Browser sessions') }}</flux:heading>
        @if ($devices['supports_browser'])
            <flux:text>{{ __('Disconnecting a browser also invalidates remembered sign-ins. Other active sessions remain connected unless disconnected.') }}</flux:text>

            @forelse ($devices['browser'] as $browser)
                <div wire:key="browser-{{ $browser['key'] }}" class="flex flex-col gap-3 rounded-lg border border-pm-border bg-pm-surface p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 space-y-1">
                        <p class="break-words font-medium text-pm-text">{{ $browser['label'] }}</p>
                        @if ($browser['current'])
                            <flux:badge color="green">{{ __('Current browser') }}</flux:badge>
                        @endif
                        <flux:text>{{ __('Last activity') }}: {{ $browser['last_active_at']->diffForHumans() }}</flux:text>
                        @if ($browser['ip_address'])
                            <flux:text class="break-all">{{ __('IP address') }}: {{ $browser['ip_address'] }}</flux:text>
                        @endif
                    </div>
                    @unless ($browser['current'])
                        <form method="POST" action="{{ route('security.devices.browsers.destroy', $browser['key']) }}" x-data x-on:submit="if (! window.confirm(@js(__('Disconnect this browser session?')))) $event.preventDefault()">
                            @csrf
                            @method('DELETE')
                            <flux:button type="submit" size="sm" variant="danger" class="w-full sm:w-auto">{{ __('Disconnect') }}</flux:button>
                        </form>
                    @endunless
                </div>
            @empty
                <flux:text>{{ __('No active browser sessions to display.') }}</flux:text>
            @endforelse

            <form method="POST" action="{{ route('security.devices.browsers.others') }}" x-data x-on:submit="if (! window.confirm(@js(__('Disconnect every other browser session?')))) $event.preventDefault()">
                @csrf
                @method('DELETE')
                <flux:button type="submit" variant="danger" class="w-full sm:w-auto">{{ __('Disconnect other browsers') }}</flux:button>
            </form>
        @else
            <flux:text>{{ __('Browser session management is unavailable with the current session storage.') }}</flux:text>
        @endif
    </div>

    <div class="space-y-3">
        <flux:heading>{{ __('Mobile devices') }}</flux:heading>
        @forelse ($devices['mobile'] as $device)
            <div wire:key="mobile-device-{{ $device->id }}" class="flex flex-col gap-3 rounded-lg border border-pm-border bg-pm-surface p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0 space-y-1">
                    <p class="break-words font-medium text-pm-text">{{ $device->device_name ?: __('Unknown device') }}</p>
                    <flux:text>{{ __('Last activity') }}: {{ ($device->last_used_at ?? $device->created_at)?->diffForHumans() ?? __('Not available') }}</flux:text>
                    <flux:text>{{ __('Expires') }}: {{ $device->created_at?->copy()->addDays(\App\Models\MobileAccessToken::LIFETIME_DAYS)->diffForHumans() ?? __('Not available') }}</flux:text>
                </div>
                <form method="POST" action="{{ route('security.devices.mobile.destroy', $device->id) }}" x-data x-on:submit="if (! window.confirm(@js(__('Disconnect this mobile device?')))) $event.preventDefault()">
                    @csrf
                    @method('DELETE')
                    <flux:button type="submit" size="sm" variant="danger" class="w-full sm:w-auto">{{ __('Disconnect') }}</flux:button>
                </form>
            </div>
        @empty
            <flux:text>{{ __('No connected mobile devices.') }}</flux:text>
        @endforelse
        @if ($devices['mobile']->isNotEmpty())
            <form method="POST" action="{{ route('security.devices.mobile.all') }}" x-data x-on:submit="if (! window.confirm(@js(__('Disconnect every mobile device?')))) $event.preventDefault()">
                @csrf
                @method('DELETE')
                <flux:button type="submit" variant="danger" class="w-full sm:w-auto">{{ __('Disconnect all mobile devices') }}</flux:button>
            </form>
        @endif
    </div>
</section>
