<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\UnrecognizedLoginNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class LoginSecurityService
{
    public function notifyIfUnrecognized(User $user, Request $request, bool $mobile = false, ?string $deviceName = null): void
    {
        if (! $user->hasVerifiedEmail()) {
            return;
        }

        $ipAddress = $request->ip();
        $fingerprint = hash_hmac('sha256', implode("\0", [
            $mobile ? 'mobile' : 'browser',
            $ipAddress ?? '',
            substr((string) $request->userAgent(), 0, 512),
            $deviceName ?? '',
        ]), (string) config('app.key'));

        $contextKey = 'security.login-context:'.$user->getKey().':'.$fingerprint;
        $deliveryKey = 'security.login-alerts:'.$user->getKey();

        try {
            if (Cache::has($contextKey) || RateLimiter::tooManyAttempts($deliveryKey, 3)) {
                return;
            }

            if (! Cache::add($contextKey, true, now()->addDays(30))) {
                return;
            }

            RateLimiter::hit($deliveryKey, 3600);

            $user->notify((new UnrecognizedLoginNotification(
                $mobile,
                filter_var($ipAddress, FILTER_VALIDATE_IP) !== false ? $ipAddress : null,
                now()->utc()->format('Y-m-d H:i:s').' UTC',
            ))->locale(app()->getLocale()));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
