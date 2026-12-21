<?php

namespace App\Services;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class StudioBackupExchange
{
    public const MAX_BYTES = 2147483648;

    public function directory(): ?string
    {
        return $this->inspectDirectory()['directory'];
    }

    /** @return array{directory: ?string, issue: ?string} */
    private function inspectDirectory(): array
    {
        $configured = config('pitmetric.backup_exchange');
        if (! is_string($configured) || ! str_starts_with($configured, '/')) {
            return ['directory' => null, 'issue' => 'invalid'];
        }

        clearstatcache(true, $configured);
        if (is_link($configured)) {
            return ['directory' => null, 'issue' => 'unsafe'];
        }
        if (! is_dir($configured)) {
            return ['directory' => null, 'issue' => 'missing'];
        }
        $directory = realpath($configured);
        $permissions = fileperms($configured);
        if ($directory === false || $permissions === false) {
            return ['directory' => null, 'issue' => 'invalid'];
        }
        foreach ([public_path(), storage_path('app/public'), storage_path('app/private')] as $source) {
            $source = realpath($source) ?: $source;
            if ($directory === $source || str_starts_with($directory.'/', $source.'/') || str_starts_with($source.'/', $directory.'/')) {
                return ['directory' => null, 'issue' => 'unsafe'];
            }
        }
        if (($permissions & 0077) !== 0) {
            return ['directory' => null, 'issue' => 'permissions'];
        }
        if (! is_writable($directory)) {
            return ['directory' => null, 'issue' => 'not_writable'];
        }

        return ['directory' => $directory, 'issue' => null];
    }

    /** @return array<string, mixed>|null */
    private function read(string $path): ?array
    {
        if (is_link($path) || ! is_file($path) || filesize($path) > 262144) {
            return null;
        }
        $contents = file_get_contents($path);
        $data = is_string($contents) ? json_decode($contents, true) : null;

        return is_array($data) ? $data : null;
    }

    /** @param array<string, mixed> $data */
    private function write(string $path, array $data): void
    {
        $temporary = tempnam(dirname($path), 'meta-');
        abort_if($temporary === false, 503);
        try {
            $encoded = json_encode($data, JSON_THROW_ON_ERROR);
            abort_unless(file_put_contents($temporary, $encoded) === strlen($encoded) && chmod($temporary, 0600) && rename($temporary, $path), 503);
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    /**
     * @template T
     *
     * @param  Closure(string): T  $action
     * @return T
     */
    private function locked(Closure $action): mixed
    {
        $directory = $this->directory();
        abort_if($directory === null, 503, 'Backup exchange is not configured.');
        $path = $directory.'/exchange.lock';
        abort_if(is_link($path), 503);
        $lock = fopen($path, 'c+b');
        abort_if($lock === false, 503);
        try {
            abort_unless(flock($lock, LOCK_EX | LOCK_NB), 409, 'Another backup operation is running.');
            chmod($path, 0600);

            return $action($directory);
        } finally {
            fclose($lock);
        }
    }

    /** @return array<string, mixed> */
    public function overview(): array
    {
        $inspection = $this->inspectDirectory();
        $directory = $inspection['directory'];
        if ($directory === null) {
            return ['ready' => false, 'storage_issue' => $inspection['issue'], 'catalog' => null, 'request' => null, 'result' => null, 'archives' => []];
        }
        $archives = [];
        foreach (glob($directory.'/archive-*.json') ?: [] as $path) {
            if (preg_match('/\Aarchive-([0-9a-f]{32})\.json\z/', basename($path), $matches) === 1) {
                $metadata = $this->archive($matches[1]);
                if ($metadata !== null) {
                    $archives[] = $metadata;
                }
            }
        }
        usort($archives, fn (array $a, array $b): int => (int) $b['created_at'] <=> (int) $a['created_at']);

        return ['ready' => true, 'storage_issue' => null, 'catalog' => $this->read($directory.'/catalog.json'), 'request' => $this->read($directory.'/request.json'), 'result' => $this->read($directory.'/result.json'), 'archives' => $archives];
    }

    /** @return array{string, string} */
    public function health(): array
    {
        $inspection = $this->inspectDirectory();
        if ($inspection['directory'] === null) {
            return ['error', __('backups.storage.'.($inspection['issue'] ?? 'missing'))];
        }

        // Read only the bounded worker catalog; do not enumerate archives or
        // expose snapshot IDs, paths, requests or backup administration data.
        $catalog = $this->read($inspection['directory'].'/catalog.json');
        $updated = $catalog['updated_at'] ?? null;
        if (! is_int($updated) || $updated > time() + 60 || time() - $updated > 600) {
            return ['warning', 'Volume accessibile, ma stato del servizio backup assente o non aggiornato negli ultimi 10 minuti.'];
        }

        $latest = null;
        $snapshots = $catalog['snapshots'] ?? null;
        foreach (is_array($snapshots) ? $snapshots : [] as $snapshot) {
            if (! is_array($snapshot) || ! is_string($snapshot['id'] ?? null) || preg_match('/\A[0-9a-f]{64}\z/', $snapshot['id']) !== 1 || ! is_string($snapshot['time'] ?? null)) {
                continue;
            }
            $timestamp = strtotime($snapshot['time']);
            if ($timestamp !== false && $timestamp <= time() + 60 && ($latest === null || $timestamp > $latest)) {
                $latest = $timestamp;
            }
        }
        if ($latest === null || time() - $latest > 26 * 3600) {
            return ['warning', 'Servizio backup aggiornato, ma nessuno snapshot completo recente (ultime 26 ore).'];
        }

        return ['ok', 'Volume accessibile, servizio aggiornato e snapshot completo nelle ultime 26 ore. Il ripristino va verificato separatamente.'];
    }

    /** @return array<string, mixed>|null */
    public function archive(string $id): ?array
    {
        $directory = $this->directory();
        if ($directory === null || preg_match('/\A[0-9a-f]{32}\z/', $id) !== 1) {
            return null;
        }
        $path = $directory.'/archive-'.$id.'.tar';
        $metadata = $this->read($directory.'/archive-'.$id.'.json');
        if ($metadata === null || ($metadata['id'] ?? null) !== $id || ! is_int($metadata['size'] ?? null) || ! is_int($metadata['created_at'] ?? null) || ! is_string($metadata['time'] ?? null) || ! is_string($metadata['origin'] ?? null) || is_link($path) || ! is_file($path) || filesize($path) !== $metadata['size']) {
            return null;
        }

        return $metadata;
    }

    public function downloadPath(string $id): string
    {
        abort_if($this->archive($id) === null, 404);

        return $this->directory().'/archive-'.$id.'.tar';
    }

    public function enqueue(int $actor, ?string $snapshot = null): void
    {
        $this->locked(function (string $directory) use ($actor, $snapshot): void {
            abort_if(file_exists($directory.'/request.json') || is_link($directory.'/request.json'), 409, 'Another backup operation is pending.');
            if ($snapshot !== null) {
                abort_if(count(glob($directory.'/archive-*.json') ?: []) >= 4, 409, 'Portable archive slots are full.');
                $inventory = $this->read($directory.'/catalog.json');
                $snapshots = $inventory['snapshots'] ?? [];
                abort_unless(preg_match('/\A[0-9a-f]{64}\z/', $snapshot) === 1 && is_array($snapshots) && collect($snapshots)->contains(fn ($row): bool => is_array($row) && ($row['id'] ?? null) === $snapshot), 404);
            }
            $job = ['id' => str_replace('-', '', (string) Str::uuid()), 'operation' => $snapshot === null ? 'backup' : 'export', 'state' => 'queued', 'actor' => $actor, 'snapshot' => $snapshot, 'updated_at' => time()];
            $this->write($directory.'/request.json', $job);
            Log::notice('Studio backup request queued', ['actor' => $actor, 'operation' => $job['operation'], 'id' => $job['id']]);
        });
    }

    public function startUpload(int $actor, int $total): string
    {
        abort_unless($total > 0 && $total <= self::MAX_BYTES, 422);

        return $this->locked(function (string $directory) use ($actor, $total): string {
            abort_if(file_exists($directory.'/request.json') || is_link($directory.'/request.json'), 409, 'Another backup operation is pending.');
            abort_if(count(glob($directory.'/archive-*.json') ?: []) >= 4, 409, 'Portable archive slots are full.');
            $free = disk_free_space($directory);
            abort_unless($free !== false && $free > $total * 2 + 134217728, 507, 'Insufficient space for archive verification.');
            $id = str_replace('-', '', (string) Str::uuid());
            $path = $directory.'/incoming-'.$id.'.tar';
            $file = fopen($path, 'xb');
            abort_if($file === false, 503);
            fclose($file);
            chmod($path, 0600);
            try {
                $this->write($directory.'/request.json', ['id' => $id, 'operation' => 'import', 'state' => 'uploading', 'actor' => $actor, 'total' => $total, 'offset' => 0, 'updated_at' => time()]);
            } catch (\Throwable $error) {
                unlink($path);
                throw $error;
            }
            Log::notice('Studio backup upload started', ['actor' => $actor, 'id' => $id]);

            return $id;
        });
    }

    /** @return array{offset: int, complete: bool} */
    public function append(int $actor, string $id, int $offset, UploadedFile $chunk): array
    {
        abort_unless(preg_match('/\A[0-9a-f]{32}\z/', $id) === 1, 404);

        return $this->locked(function (string $directory) use ($actor, $id, $offset, $chunk): array {
            $job = $this->read($directory.'/request.json');
            abort_unless($job !== null && ($job['id'] ?? null) === $id && ($job['actor'] ?? null) === $actor && ($job['state'] ?? null) === 'uploading', 404);
            $path = $directory.'/incoming-'.$id.'.tar';
            clearstatcache(true, $path);
            $total = $job['total'] ?? null;
            $size = $chunk->getSize();
            abort_unless(is_int($total) && $total <= self::MAX_BYTES && is_int($size) && $size > 0 && $size <= 8388608 && $offset >= 0 && $offset + $size <= $total, 422);
            abort_unless(! is_link($path) && is_file($path) && filesize($path) === $offset && ($job['offset'] ?? null) === $offset, 409, 'Upload offset does not match.');
            $input = fopen($chunk->getPathname(), 'rb');
            abort_if($input === false, 503);
            $output = fopen($path, 'ab');
            if ($output === false) {
                fclose($input);
                abort(503);
            }
            try {
                abort_unless(stream_copy_to_stream($input, $output, $size) === $size && fflush($output), 507);
                $job['offset'] = $offset + $size;
                $job['state'] = $job['offset'] === $total ? 'queued' : 'uploading';
                $job['updated_at'] = time();
                $this->write($directory.'/request.json', $job);
            } catch (\Throwable $error) {
                ftruncate($output, $offset);
                throw $error;
            } finally {
                fclose($input);
                fclose($output);
            }

            return ['offset' => $offset + $size, 'complete' => $offset + $size === $total];
        });
    }

    public function cancelUpload(int $actor): void
    {
        $this->locked(function (string $directory) use ($actor): void {
            $job = $this->read($directory.'/request.json');
            $id = $job['id'] ?? null;
            abort_unless(is_string($id) && preg_match('/\A[0-9a-f]{32}\z/', $id) === 1 && ($job['actor'] ?? null) === $actor && ($job['state'] ?? null) === 'uploading', 404);
            $path = $directory.'/incoming-'.$id.'.tar';
            if (is_file($path) || is_link($path)) {
                unlink($path);
            }
            unlink($directory.'/request.json');
        });
    }
}
