<?php

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use App\Services\AccountLoginHistoryService;
use App\Services\AccountSessionService;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Security settings')] class extends Component {
    use PasswordValidationRules;

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';



    /**
     * Mount the component.
     */
    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {

    }

    #[Computed]
    public function connectedDevices(): array
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $sessions = app(AccountSessionService::class);

        return [
            'supports_browser' => $sessions->supportsBrowserSessions(),
            'browser' => $sessions->browserSessions($user, session()->getId()),
            'mobile' => $sessions->mobileSessions($user),
        ];
    }

    #[Computed]
    public function loginHistory(): array
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);
        $history = app(AccountLoginHistoryService::class);

        return ['available' => $history->available(), 'events' => $history->recent($user)];
    }

    /**
     * Update the password for the currently authenticated user.
     */
    public function updatePassword(): void
    {
        try {
            $validated = $this->validate([
                'current_password' => $this->currentPasswordRules(),
                'password' => $this->passwordRules(),
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        Auth::user()->update([
            'password' => $validated['password'],
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');

        Flux::toast(variant: 'success', text: __('Password updated.'));
    }


}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading class="sr-only">{{ __('Security settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Update password')" :subheading="__('Ensure your account is using a long, random password to stay secure')">
        @php($securityUser = auth()->user())
        @php($devices = $this->connectedDevices)
        <section class="mt-6 grid gap-3 sm:grid-cols-3" aria-label="{{ __('Account security overview') }}">
            <div class="rounded-xl border border-pm-border bg-pm-surface p-4">
                <flux:text>{{ __('MFA status') }}</flux:text>
                <p class="mt-1 font-bold {{ $securityUser->hasEnabledTwoFactorAuthentication() ? 'text-pm-success' : 'text-pm-text' }}">{{ $securityUser->hasEnabledTwoFactorAuthentication() ? __('Enabled') : __('Not enabled') }}</p>
            </div>
            <div class="rounded-xl border border-pm-border bg-pm-surface p-4">
                <flux:text>{{ __('Browser sessions') }}</flux:text>
                <p class="mt-1 font-bold text-pm-text">{{ $devices['supports_browser'] ? count($devices['browser']) : __('Not available') }}</p>
            </div>
            <div class="rounded-xl border border-pm-border bg-pm-surface p-4">
                <flux:text>{{ __('Mobile devices') }}</flux:text>
                <p class="mt-1 font-bold text-pm-text">{{ $devices['mobile']->count() }}</p>
            </div>
        </section>

        <form method="POST" wire:submit="updatePassword" class="mt-6 space-y-6">
            <flux:input
                wire:model="current_password"
                :label="__('Current password')"
                type="password"
                required
                autocomplete="current-password"
                viewable
            />
            <flux:input
                wire:model="password"
                :label="__('New password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />
            <flux:input
                wire:model="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit" data-test="update-password-button">
                    {{ __('Save') }}
                </flux:button>
            </div>
        </form>


        @include('partials.two-factor-settings')
        @include('partials.connected-devices')
        @include('partials.login-history')
    </x-pages::settings.layout>

</section>
