<?php

namespace App\Services;

use App\Models\Update;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UpdateMediaArchive
{
    public const IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    private const CHUNK_BYTES = 262144;

    private const MAX_BYTES = 52428800;

    public function replace(Update $update, string $source, string $mime): void
    {
        if (! in_array($mime, self::IMAGE_MIME_TYPES, true)) {
            throw new RuntimeException('Unsupported update image type.');
        }

        $stream = fopen($source, 'rb');

        if ($stream === false) {
            throw new RuntimeException('Unable to read update image.');
        }

        try {
            $this->clear($update);
            $position = 0;
            $size = 0;

            while (! feof($stream)) {
                $chunk = fread($stream, self::CHUNK_BYTES);

                if ($chunk === false) {
                    throw new RuntimeException('Unable to read update image.');
                }

                if ($chunk === '') {
                    break;
                }

                $size += strlen($chunk);

                if ($size > self::MAX_BYTES) {
                    throw new RuntimeException('Update image exceeds the archive size limit.');
                }

                DB::table('update_media_chunks')->insert([
                    'update_id' => $update->getKey(),
                    'position' => $position++,
                    'mime_type' => $mime,
                    'content' => base64_encode($chunk),
                ]);
            }

            if ($position === 0) {
                throw new RuntimeException('Cannot archive an empty image.');
            }
        } finally {
            fclose($stream);
        }
    }

    public function clear(Update $update): void
    {
        DB::table('update_media_chunks')->where('update_id', $update->getKey())->delete();
    }

    public function archiveLegacy(Update $update): bool
    {
        return DB::transaction(function () use ($update): bool {
            $locked = Update::query()->whereKey($update->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->media_archived) {
                return true;
            }

            $path = $locked->media_path;

            if ($locked->media_type !== 'image' || ! is_string($path) || ! str_starts_with($path, 'updates/') || ! Storage::disk('public')->exists($path)) {
                return false;
            }

            $mime = Storage::disk('public')->mimeType($path);

            if (! is_string($mime) || ! in_array($mime, self::IMAGE_MIME_TYPES, true)) {
                return false;
            }

            $this->replace($locked, Storage::disk('public')->path($path), $mime);
            $locked->forceFill(['media_archived' => true])->save();

            return true;
        });
    }

    public function response(Update $update, bool $public): StreamedResponse
    {
        $query = DB::table('update_media_chunks')->where('update_id', $update->getKey());
        $mime = (clone $query)->where('position', 0)->value('mime_type');

        abort_unless(is_string($mime) && in_array($mime, self::IMAGE_MIME_TYPES, true), 404);

        return response()->stream(function () use ($query): void {
            foreach ($query->orderBy('position')->lazy(4) as $row) {
                $decoded = base64_decode((string) $row->content, true);

                if ($decoded === false) {
                    throw new RuntimeException('Update image archive is corrupted.');
                }

                echo $decoded;
            }
        }, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => $public ? 'public, max-age=31536000, immutable' : 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
