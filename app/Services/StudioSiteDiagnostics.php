<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class StudioSiteDiagnostics
{
    /** @return list<array{key: string, name: string, status: string, detail: string}> */
    public function run(): array
    {
        return [
            ...$this->infrastructure(),
            $this->tableCheck('accounts', 'Account e team', ['users', 'workspaces', 'workspace_user']),
            $this->tableCheck('operations', 'Garage e attività', ['vehicles', 'components', 'events', 'championships']),
            $this->tableCheck('publishing', 'Pubblicazioni', ['updates']),
            $this->tableCheck('mailbox', 'Archivio email Studio', ['studio_mail_messages', 'studio_mail_reads']),
            $this->tableCheck('calendar', 'Calendario', ['calendar_entries']),
            $this->routeCheck('public_routes', 'Pagine pubbliche', ['localized.home', 'localized.about', 'localized.app', 'localized.updates.index', 'localized.updates.show']),
            $this->routeCheck('management_routes', 'Funzioni gestionali', ['dashboard', 'garage.index', 'components.index', 'events.index', 'sessions.index', 'maintenance.index', 'expenses.index', 'calendar.index', 'team.index', 'studio.users.index', 'studio.updates.index', 'studio.mail.index', 'studio.outreach.index']),
            $this->probe('downloads', 'Pulsanti download', function (): array {
                $ready = Route::has('app.download.android') && Route::has('app.open.pwa')
                    && str_starts_with((string) config('pitmetric.android_apk_url'), 'https://github.com/');

                return $ready ? ['ok', 'Link Android e PWA configurati.'] : ['error', 'Controlla i percorsi di download dell’app.'];
            }),
            $this->probe('pwa', 'Build PWA', function (): array {
                $ready = is_file(public_path('mobile/index.html')) && is_file(public_path('mobile/sw.js'));

                return $ready ? ['ok', 'Pagina e service worker PWA presenti.'] : ['warning', 'Build PWA non disponibile su questo server.'];
            }),
            $this->probe('mail', 'Invio e ricezione email', function (): array {
                $ready = filled(config('services.resend.studio_key')) && filled(config('services.resend.webhook_secret'));

                return $ready ? ['ok', 'Credenziali Resend e firma webhook configurate (invio non eseguito).'] : ['warning', 'Resend o la firma del webhook non sono configurati completamente.'];
            }),
            $this->probe('ci', 'Test completi GitHub CI', fn (): array => $this->ciStatus()),
        ];
    }

    /**
     * Live, local read-only checks, without calling external APIs or exposing
     * secrets, backup archive metadata or customer information.
     *
     * @return list<array{key: string, name: string, status: string, detail: string}>
     */
    public function infrastructure(): array
    {
        return [
            $this->probe('database', 'Database', function (): array {
                DB::select('SELECT 1');

                return ['ok', 'Connessione al database riuscita.'];
            }),
            $this->probe('cache', 'Cache applicativa', function (): array {
                Cache::get('pitmetric:operations:scheduler-heartbeat');

                return ['ok', 'Lettura della cache applicativa riuscita.'];
            }),
            $this->probe('storage', 'Cartelle applicative', function (): array {
                $ready = is_writable(storage_path('logs')) && is_writable(storage_path('framework/cache'));

                return $ready ? ['ok', 'Directory log e cache scrivibili.'] : ['error', 'Verifica i permessi delle directory log e cache.'];
            }),
            $this->probe('scheduler', 'Laravel Scheduler', function (): array {
                $heartbeat = Cache::get('pitmetric:operations:scheduler-heartbeat');

                return is_int($heartbeat) && time() - $heartbeat <= 180
                    ? ['ok', 'Ultima esecuzione dello scheduler negli ultimi tre minuti.']
                    : ['warning', 'Nessuna esecuzione recente dello scheduler: controlla le attività programmate.'];
            }),
            $this->probe('queue', 'Laravel Queue Worker', function (): array {
                if (config('queue.default') !== 'database') {
                    return ['warning', 'La coda database non è attiva. Le attività possono usare altre connessioni.'];
                }
                $heartbeat = Cache::get('pitmetric:operations:queue-heartbeat');

                return is_int($heartbeat) && time() - $heartbeat <= 900
                    ? ['ok', 'Il worker ha elaborato un controllo della coda negli ultimi 15 minuti.']
                    : ['warning', 'Nessun controllo recente elaborato dalla coda: verifica il worker.'];
            }),
            $this->probe('queue_pressure', 'Carico coda database', fn (): array => $this->queuePressure()),
            $this->probe('sentry', 'Configurazione Sentry', function (): array {
                return filled(config('sentry.dsn'))
                    ? ['ok', 'DSN configurato: verifica la ricezione di un evento di prova su Sentry.']
                    : ['warning', 'Sentry disattivato (DSN assente). I log Laravel restano disponibili.'];
            }),
            $this->probe('backups', 'Backup locali', fn (): array => app(StudioBackupExchange::class)->health()),
            $this->probe('uptime', 'Endpoint monitoraggio disponibilità', function (): array {
                return Route::has('health.ready')
                    ? ['ok', 'Endpoint registrato; verifica il monitor esterno e la ricezione degli avvisi in Uptime Kuma.']
                    : ['error', 'Endpoint di disponibilità non registrato.'];
            }),
        ];
    }

    /** @return array{string, string} */
    private function queuePressure(): array
    {
        if (config('queue.default') !== 'database') {
            return ['warning', 'Metriche della coda database non applicabili alla connessione attiva.'];
        }

        $connection = config('queue.connections.database.connection');
        $table = (string) config('queue.connections.database.table', 'jobs');
        $queue = (string) config('queue.connections.database.queue', 'default');
        $now = now();
        $timestamp = (int) $now->timestamp;
        $expiredBefore = $timestamp - max(1, (int) config('queue.connections.database.retry_after', 90));

        // Match DatabaseQueue's eligibility rules without reading any payloads.
        $metrics = DB::connection(is_string($connection) ? $connection : null)->table($table)->where('queue', $queue)
            ->selectRaw(
                'COUNT(CASE WHEN reserved_at IS NULL AND available_at <= ? THEN 1 END) AS ready_jobs,
                 COUNT(CASE WHEN reserved_at IS NULL AND available_at > ? THEN 1 END) AS delayed_jobs,
                 COUNT(CASE WHEN reserved_at > ? THEN 1 END) AS active_jobs,
                 COUNT(CASE WHEN reserved_at <= ? THEN 1 END) AS expired_jobs,
                 MIN(CASE WHEN (reserved_at IS NULL AND available_at <= ?) OR reserved_at <= ? THEN available_at END) AS oldest_ready',
                [$timestamp, $timestamp, $expiredBefore, $expiredBefore, $timestamp, $expiredBefore],
            )->first();

        $ready = (int) ($metrics->ready_jobs ?? 0);
        $delayed = (int) ($metrics->delayed_jobs ?? 0);
        $active = (int) ($metrics->active_jobs ?? 0);
        $expired = (int) ($metrics->expired_jobs ?? 0);
        $oldest = $metrics->oldest_ready ?? null;
        $wait = $oldest === null ? 0 : max(0, $timestamp - (int) $oldest);

        $failed = null;
        if (in_array(config('queue.failed.driver'), ['database', 'database-uuids'], true)) {
            $failedDatabase = config('queue.failed.database');
            $failed = DB::connection(is_string($failedDatabase) ? $failedDatabase : null)
                ->table((string) config('queue.failed.table', 'failed_jobs'))
                ->where('connection', 'database')->where('queue', $queue)
                ->where('failed_at', '>=', $now->copy()->subDay())
                ->count();
        }

        $detail = "Pronti: {$ready} · Programmati: {$delayed} · In lavorazione: {$active} · Prenotazioni scadute: {$expired} · Attesa massima: {$wait}s · Falliti 24h: ".($failed ?? 'non disponibile').'.';

        if ($queue !== 'default') {
            return ['warning', $detail.' Verifica che il worker e il controllo periodico usino la coda configurata.'];
        }

        // The current worker is scheduled once per minute. A single spike is
        // not proof that a different queue transport would improve throughput.
        if ($ready >= 50 || $wait >= 120 || $expired > 0 || ($failed ?? 0) > 0) {
            return ['warning', $detail.' Controlla worker, errori e durata dei job in Pulse; valuta Redis e Horizon solo se l’arretrato persiste.'];
        }

        return ['ok', $detail.' Nessun segnale attuale di saturazione; confronta i picchi con Pulse.'];
    }

    /**
     * @param  list<string>  $tables
     * @return array{key: string, name: string, status: string, detail: string}
     */
    private function tableCheck(string $key, string $name, array $tables): array
    {
        return $this->probe($key, $name, function () use ($tables): array {
            $missing = array_values(array_filter($tables, fn (string $table): bool => Schema::hasTable($table) === false));

            return $missing === []
                ? ['ok', count($tables).' tabelle presenti.']
                : ['error', 'Tabelle mancanti: '.implode(', ', $missing).'.'];
        });
    }

    /**
     * @param  list<string>  $routes
     * @return array{key: string, name: string, status: string, detail: string}
     */
    private function routeCheck(string $key, string $name, array $routes): array
    {
        return $this->probe($key, $name, function () use ($routes): array {
            $missing = array_values(array_filter($routes, fn (string $route): bool => Route::has($route) === false));

            return $missing === []
                ? ['ok', count($routes).' percorsi applicativi registrati.']
                : ['error', 'Percorsi mancanti: '.implode(', ', $missing).'.'];
        });
    }

    /**
     * @param  callable(): array{string, string}  $resolve
     * @return array{key: string, name: string, status: string, detail: string}
     */
    private function probe(string $key, string $name, callable $resolve): array
    {
        try {
            [$status, $detail] = $resolve();

            return ['key' => $key, 'name' => $name, 'status' => $status, 'detail' => $detail];
        } catch (Throwable $exception) {
            report($exception);

            return ['key' => $key, 'name' => $name, 'status' => 'error', 'detail' => 'Verifica non riuscita. Consulta i log Laravel.'];
        }
    }

    /** @return array{string, string} */
    private function ciStatus(): array
    {
        $response = Http::acceptJson()->timeout(5)->get(
            'https://api.github.com/repos/ButtiGit/pitmetric/actions/workflows/tests.yml/runs',
            ['branch' => 'main', 'per_page' => 1],
        );

        if ($response->successful() === false) {
            return ['warning', 'GitHub Actions non risponde: consulta la CI direttamente su GitHub.'];
        }

        $run = $response->json('workflow_runs.0');
        if (is_array($run) === false) {
            return ['warning', 'Nessuna esecuzione della CI disponibile.'];
        }

        $number = (int) ($run['run_number'] ?? 0);
        if (($run['status'] ?? null) !== 'completed') {
            return ['warning', 'Esecuzione CI #'.$number.' ancora in corso.'];
        }

        return ($run['conclusion'] ?? null) === 'success'
            ? ['ok', 'Suite automatica CI #'.$number.' completata con successo.']
            : ['error', 'Suite automatica CI #'.$number.' non riuscita: controlla GitHub Actions.'];
    }
}
