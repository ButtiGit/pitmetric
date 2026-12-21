<?php

namespace App\Services;

use Illuminate\Database\Events\QueryExecuted;
use Laravel\Pulse\Pulse;
use Laravel\Pulse\Recorders\SlowQueries;

final class PulseSlowQueries
{
    /** @var class-string */
    public string $listen = QueryExecuted::class;

    public function __construct(private Pulse $pulse) {}

    public function record(QueryExecuted $event): void
    {
        $duration = (int) $event->time;
        if ($duration < (int) config('pulse.recorders.'.SlowQueries::class.'.threshold')
            || stripos($event->sql, 'pulse_') !== false) {
            return;
        }

        $key = config('app.key');
        if (! is_string($key) || $key === '') {
            return;
        }

        $operation = preg_match('/^\s*(SELECT|INSERT|UPDATE|DELETE|WITH|REPLACE)\b/i', $event->sql, $matches)
            ? strtoupper($matches[1])
            : 'OTHER';

        // Stable grouping without persisting SQL literals, identifiers or bindings.
        $fingerprint = substr(hash_hmac('sha256', $event->sql, $key), 0, 20);

        $this->pulse->record(
            type: 'slow_query',
            key: json_encode([$operation.' #'.$fingerprint, $this->applicationLocation()], JSON_THROW_ON_ERROR),
            value: $duration,
        )->max()->count();
    }

    private function applicationLocation(): ?string
    {
        $prefix = app_path().DIRECTORY_SEPARATOR;

        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 40) as $frame) {
            $file = $frame['file'] ?? '';
            if ($file !== __FILE__ && str_starts_with($file, $prefix)) {
                return 'app/'.substr($file, strlen($prefix)).':'.($frame['line'] ?? 0);
            }
        }

        return null;
    }
}
