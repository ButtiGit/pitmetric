<?php

namespace App\Services;

use App\Mail\InfrastructureAlertMail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use stdClass;
use Throwable;

final class StudioInfrastructureAlerts
{
    private const STATES = 'studio_infrastructure_alert_states';

    private const EVENTS = 'studio_infrastructure_alert_events';

    private const CHECKS = [
        'database' => 'Database',
        'cache' => 'Cache applicativa',
        'storage' => 'Cartelle applicative',
        'scheduler' => 'Laravel Scheduler',
        'queue' => 'Laravel Queue Worker',
        'backups' => 'Backup locali',
        'uptime' => 'Endpoint disponibilità',
    ];

    public function ready(): bool
    {
        return Schema::hasTable(self::STATES) && Schema::hasTable(self::EVENTS);
    }

    public function recipient(): ?string
    {
        $email = strtolower(trim((string) config('pitmetric.infrastructure_alert_email')));
        $mailer = (string) config('mail.default');
        $transport = config('mail.mailers.'.$mailer.'.transport');

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            && in_array($email, (array) config('pitmetric.update_editor_emails'), true)
            && in_array($transport, ['resend', 'smtp'], true)
            ? $email
            : null;
    }

    /**
     * Confirm a transition only after two observations at least four minutes
     * apart, no more than fifteen minutes apart. Persist only allowlisted keys
     * and status, never diagnostic details, addresses or credentials.
     *
     * @param  list<array{key: string, name: string, status: string, detail: string}>  $checks
     */
    public function record(array $checks, int $observedAt): int
    {
        $delivery = $this->recipient() === null ? 'disabled' : 'pending';

        return DB::transaction(function () use ($checks, $observedAt, $delivery): int {
            $created = 0;
            foreach (array_keys(self::CHECKS) as $key) {
                foreach ($checks as $check) {
                    if ($check['key'] !== $key || ! in_array($check['status'], ['ok', 'warning', 'error'], true)) {
                        continue;
                    }
                    $created += $this->observe($key, $check['status'], $observedAt, $delivery);
                    break;
                }
            }

            return $created;
        }, 3);
    }

    private function observe(string $key, string $severity, int $observedAt, string $delivery): int
    {
        DB::table(self::STATES)->insertOrIgnore(['check_key' => $key]);
        $state = DB::table(self::STATES)->where('check_key', $key)->lockForUpdate()->first();
        if ($state === null) {
            return 0;
        }
        $last = (int) $state->last_observed_at;
        if ($last > 0 && $observedAt - $last < 240) {
            return 0;
        }

        $candidate = $severity === 'ok' ? 'ok' : 'problem';
        $streak = $candidate === $state->candidate_status && $observedAt - $last <= 900
            ? min(2, (int) $state->streak + 1)
            : 1;
        $changed = $streak >= 2 && $candidate !== $state->confirmed_status;

        DB::table(self::STATES)->where('check_key', $key)->update([
            'candidate_status' => $candidate,
            'streak' => $streak,
            'confirmed_status' => $changed ? $candidate : $state->confirmed_status,
            'last_observed_at' => $observedAt,
        ]);

        if ($changed) {
            DB::table(self::EVENTS)->insert([
                'check_key' => $key,
                'severity' => $severity,
                'observed_at' => $observedAt,
                'delivery' => $delivery,
                'next_attempt_at' => $observedAt,
            ]);
        }

        return $changed ? 1 : 0;
    }

    /**
     * Claim a bounded digest before I/O, independently of the queue and cache.
     * Retry transport failures at most three times. An interrupted attempt is
     * marked uncertain rather than re-sent blindly.
     */
    public function deliver(int $now): bool
    {
        DB::table(self::EVENTS)->where('delivery', 'sending')->where('attempted_at', '<=', $now - 600)->update(['delivery' => 'uncertain']);
        $recipient = $this->recipient();
        if ($recipient === null) {
            DB::table(self::EVENTS)->where('delivery', 'pending')->update(['delivery' => 'disabled']);

            return true;
        }

        /** @var Collection<int, stdClass> $events */
        $events = DB::transaction(function () use ($now): Collection {
            $events = DB::table(self::EVENTS)->where('delivery', 'pending')->where('next_attempt_at', '<=', $now)
                ->orderBy('id')->limit(20)->lockForUpdate()->get();
            if ($events->isNotEmpty()) {
                DB::table(self::EVENTS)->whereIn('id', $events->pluck('id'))->increment('attempts', 1, [
                    'delivery' => 'sending',
                    'attempted_at' => $now,
                ]);
            }

            return $events;
        }, 3);

        if ($events->isEmpty()) {
            return true;
        }

        $lines = array_values($events->map(fn (stdClass $event): string => (self::CHECKS[$event->check_key] ?? 'Controllo')
            .' — '.match ($event->severity) {
                'ok' => 'Ripristinato',
                'error' => 'Errore',
                default => 'Da verificare',
            }.' · '.now('Europe/Rome')->setTimestamp((int) $event->observed_at)->format('d/m/Y H:i'))->all());

        try {
            Mail::to($recipient)->send(new InfrastructureAlertMail($lines));
        } catch (Throwable) {
            foreach ($events as $event) {
                DB::table(self::EVENTS)->where('id', $event->id)->where('delivery', 'sending')->update([
                    'delivery' => (int) $event->attempts + 1 >= 3 ? 'failed' : 'pending',
                    'next_attempt_at' => $now + 900,
                ]);
            }
            Log::warning('PitMetric infrastructure alert mail transport failed.');

            return false;
        }

        DB::table(self::EVENTS)->whereIn('id', $events->pluck('id'))->where('delivery', 'sending')->update(['delivery' => 'submitted']);

        return true;
    }

    public function prune(int $now): void
    {
        DB::table(self::EVENTS)->where('observed_at', '<', $now - 90 * 86400)->delete();
    }

    /** @return array{ready: bool, email_enabled: bool, last_checked_at: int|null, active: list<string>, events: list<array{name: string, severity: string, time: int, delivery: string}>} */
    public function overview(): array
    {
        $overview = [
            'ready' => $this->ready(),
            'email_enabled' => $this->recipient() !== null,
            'last_checked_at' => null,
            'active' => [],
            'events' => [],
        ];
        if (! $overview['ready']) {
            return $overview;
        }

        $states = DB::table(self::STATES)->get();
        $overview['last_checked_at'] = $states->isEmpty() ? null : (int) $states->max('last_observed_at');
        $overview['active'] = array_values($states->where('confirmed_status', 'problem')
            ->map(fn (stdClass $state): string => self::CHECKS[$state->check_key] ?? 'Controllo')->values()->all());
        $overview['events'] = array_values(DB::table(self::EVENTS)->orderByDesc('id')->limit(20)->get()
            ->map(fn (stdClass $event): array => [
                'name' => self::CHECKS[$event->check_key] ?? 'Controllo',
                'severity' => (string) $event->severity,
                'time' => (int) $event->observed_at,
                'delivery' => (string) $event->delivery,
            ])->all());

        return $overview;
    }
}
