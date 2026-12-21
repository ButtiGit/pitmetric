<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class AccountLoginHistoryService
{
    public const RETENTION_DAYS = 90;

    public const MAX_EVENTS = 50;

    public function available(): bool
    {
        return Schema::hasTable('account_login_events');
    }

    public function record(User $user, Request $request, bool $mobile = false, ?string $deviceName = null): void
    {
        try {
            if (! $this->available()) {
                return;
            }

            $label = $mobile ? match (strtolower(trim((string) $deviceName))) {
                'android' => 'Android',
                'ios' => 'iOS',
                'pwa' => 'PWA',
                'web' => 'Web',
                default => 'Mobile',
            } : app(AccountSessionService::class)->browserLabel((string) $request->userAgent());

            DB::transaction(function () use ($user, $mobile, $label): void {
                User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

                DB::table('account_login_events')->insert([
                    'user_id' => $user->getKey(),
                    'channel' => $mobile ? 'mobile' : 'browser',
                    'device_label' => $label,
                    'created_at' => now(),
                ]);

                DB::table('account_login_events')->where('user_id', $user->getKey())
                    ->where('created_at', '<', now()->subDays(self::RETENTION_DAYS))->delete();

                $keep = DB::table('account_login_events')->where('user_id', $user->getKey())
                    ->orderByDesc('created_at')->orderByDesc('id')->limit(self::MAX_EVENTS)->pluck('id');

                DB::table('account_login_events')->where('user_id', $user->getKey())
                    ->whereNotIn('id', $keep)->delete();
            }, 3);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** @return list<array{id: int, channel: string, label: string, occurred_at: string}> */
    public function recent(User $user): array
    {
        if (! $this->available()) {
            return [];
        }

        return array_values(DB::table('account_login_events')
            ->where('user_id', $user->getKey())
            ->where('created_at', '>=', now()->subDays(self::RETENTION_DAYS))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::MAX_EVENTS)->get(['id', 'channel', 'device_label', 'created_at'])
            ->map(static fn (\stdClass $event): array => [
                'id' => (int) $event->id,
                'channel' => (string) $event->channel,
                'label' => (string) $event->device_label,
                'occurred_at' => Carbon::parse((string) $event->created_at, 'UTC')
                    ->setTimezone((string) config('pitmetric.calendar_timezone', 'Europe/Rome'))->format('d/m/Y H:i'),
            ])->all());
    }

    public function pruneExpired(): int
    {
        if (! $this->available()) {
            return 0;
        }

        return DB::table('account_login_events')->where('created_at', '<', now()->subDays(self::RETENTION_DAYS))->delete();
    }
}
