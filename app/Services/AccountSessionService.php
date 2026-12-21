<?php

namespace App\Services;

use App\Models\MobileAccessToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountSessionService
{
    public function supportsBrowserSessions(): bool
    {
        return config('session.driver') === 'database';
    }

    /**
     * @return list<array{key: string, label: string, ip_address: string|null, last_active_at: CarbonImmutable, current: bool}>
     */
    public function browserSessions(User $user, string $currentSessionId): array
    {
        if (! $this->supportsBrowserSessions()) {
            return [];
        }

        $sessions = [];

        foreach ($this->browserQuery($user)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->timestamp)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']) as $session) {
            $id = (string) $session->id;

            $sessions[] = [
                'key' => $this->browserKey($id),
                'label' => $this->browserLabel((string) $session->user_agent),
                'ip_address' => $session->ip_address === null ? null : (string) $session->ip_address,
                'last_active_at' => CarbonImmutable::createFromTimestamp((int) $session->last_activity),
                'current' => hash_equals($currentSessionId, $id),
            ];
        }

        return $sessions;
    }

    /** @return Collection<int, MobileAccessToken> */
    public function mobileSessions(User $user): Collection
    {
        return $this->mobileQuery($user)
            ->orderByDesc('last_used_at')
            ->orderByDesc('created_at')
            ->get(['id', 'user_id', 'device_name', 'last_used_at', 'created_at']);
    }

    public function revokeBrowserSession(User $user, string $deviceKey, string $currentSessionId): void
    {
        abort_unless($this->supportsBrowserSessions(), 409);

        foreach ($this->browserQuery($user)->pluck('id') as $id) {
            $id = (string) $id;

            if (! hash_equals($this->browserKey($id), $deviceKey)) {
                continue;
            }

            abort_if(hash_equals($currentSessionId, $id), 403);

            $this->invalidateRememberedBrowsers($user);
            $this->browserQuery($user)->where('id', $id)->delete();

            return;
        }

        abort(404);
    }

    public function revokeOtherBrowserSessions(User $user, string $currentSessionId): void
    {
        abort_unless($this->supportsBrowserSessions(), 409);

        $this->invalidateRememberedBrowsers($user);
        $this->browserQuery($user)->where('id', '!=', $currentSessionId)->delete();
    }

    public function revokeMobileSession(User $user, int $tokenId): void
    {
        $revoked = $this->mobileQuery($user)->whereKey($tokenId)->update(['revoked_at' => now()]);

        abort_if($revoked === 0, 404);
    }

    public function revokeAllMobileSessions(User $user): void
    {
        $this->mobileQuery($user)->update(['revoked_at' => now()]);
    }

    private function browserQuery(User $user): Builder
    {
        $connection = config('session.connection');

        return DB::connection(is_string($connection) ? $connection : null)
            ->table((string) config('session.table'))
            ->where('user_id', $user->getKey());
    }

    /** @return EloquentBuilder<MobileAccessToken> */
    private function mobileQuery(User $user): EloquentBuilder
    {
        return MobileAccessToken::query()
            ->where('user_id', $user->getKey())
            ->whereNull('revoked_at')
            ->where('created_at', '>', now()->subDays(MobileAccessToken::LIFETIME_DAYS));
    }

    private function invalidateRememberedBrowsers(User $user): void
    {
        $user->setRememberToken(Str::random(60));
        $user->saveQuietly();
    }

    private function browserKey(string $id): string
    {
        return hash('sha256', $id);
    }

    public function browserLabel(string $userAgent): string
    {
        $browser = match (true) {
            Str::contains($userAgent, ['Edg/', 'EdgiOS/', 'EdgA/']) => 'Edge',
            Str::contains($userAgent, ['OPR/', 'Opera']) => 'Opera',
            Str::contains($userAgent, ['Firefox/', 'FxiOS/']) => 'Firefox',
            Str::contains($userAgent, ['Chrome/', 'CriOS/']) => 'Chrome',
            Str::contains($userAgent, 'Safari/') => 'Safari',
            default => (string) __('Browser'),
        };

        $platform = match (true) {
            Str::contains($userAgent, ['iPhone', 'iPad', 'iPod']) => 'iOS',
            Str::contains($userAgent, 'Android') => 'Android',
            Str::contains($userAgent, 'Windows') => 'Windows',
            Str::contains($userAgent, 'Macintosh') => 'macOS',
            Str::contains($userAgent, 'Linux') => 'Linux',
            default => (string) __('Unknown device'),
        };

        return $browser.' · '.$platform;
    }
}
