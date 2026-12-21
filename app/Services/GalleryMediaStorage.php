<?php

namespace App\Services;

use App\Models\GalleryAsset;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class GalleryMediaStorage
{
    /** @var list<string> */
    private const SAFE_MIME_TYPES = [
        'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/bmp', 'image/heic', 'image/heif',
        'video/mp4', 'video/quicktime', 'video/webm',
    ];

    public function validPath(GalleryAsset $asset): bool
    {
        return $asset->path !== null
            && preg_match('~^gallery/'.$asset->user_id.'/(?:image|video)/[a-zA-Z0-9_-]+\.[a-zA-Z0-9]+$~D', $asset->path) === 1;
    }

    public function response(GalleryAsset $asset): BinaryFileResponse
    {
        $path = $asset->path;

        abort_unless($path !== null && $this->validPath($asset), 404);

        $disk = Storage::disk('local')->exists($path) ? 'local' : 'public';

        abort_unless(Storage::disk($disk)->exists($path), 404);

        $mime = Storage::disk($disk)->mimeType($path);

        abort_unless(is_string($mime) && in_array($mime, self::SAFE_MIME_TYPES, true), 404);

        return response()->file(Storage::disk($disk)->path($path), [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function migrateLegacy(GalleryAsset $asset): bool
    {
        $path = $asset->path;

        if ($path === null || ! $this->validPath($asset)) {
            return false;
        }

        $public = Storage::disk('public');
        $private = Storage::disk('local');

        if (! $public->exists($path)) {
            return $private->exists($path);
        }

        if (! $private->exists($path)) {
            $stream = $public->readStream($path);

            if (! is_resource($stream)) {
                throw new RuntimeException('Unable to read legacy gallery file.');
            }

            try {
                if (! $private->put($path, $stream)) {
                    throw new RuntimeException('Unable to copy legacy gallery file.');
                }
            } finally {
                fclose($stream);
            }
        }

        $source = hash_file('sha256', $public->path($path));
        $destination = hash_file('sha256', $private->path($path));

        if ($source === false || $destination === false || ! hash_equals($source, $destination)) {
            throw new RuntimeException('Gallery file verification failed; the original has been retained.');
        }

        return $public->delete($path);
    }
}
