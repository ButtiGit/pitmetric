<?php

namespace App\Console\Commands;

use App\Models\GalleryAsset;
use App\Models\Update;
use App\Services\GalleryMediaStorage;
use App\Services\UpdateMediaArchive;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SecureUploadsCommand extends Command
{
    protected $signature = 'pitmetric:secure-uploads';

    protected $description = 'Archive existing post images in the database and move legacy gallery media to private storage';

    public function handle(UpdateMediaArchive $archive, GalleryMediaStorage $gallery): int
    {
        if (! Schema::hasTable('update_media_chunks') || ! Schema::hasColumn('updates', 'media_archived')) {
            $this->error('Run the database migrations before securing uploads.');

            return self::FAILURE;
        }

        $archived = 0;
        $secured = 0;
        $unavailable = 0;

        foreach (Update::query()->where('media_type', 'image')->whereNotNull('media_path')->where('media_archived', false)->lazyById() as $update) {
            try {
                if ($archive->archiveLegacy($update)) {
                    $archived++;
                } else {
                    $unavailable++;
                    $this->warn('Post image unavailable or unsupported: update #'.$update->getKey());
                }
            } catch (Throwable $exception) {
                report($exception);
                $unavailable++;
                $this->warn('Could not archive update #'.$update->getKey());
            }
        }

        foreach (GalleryAsset::query()->whereNotNull('path')->lazyById() as $asset) {
            try {
                $moved = DB::transaction(function () use ($gallery, $asset): bool {
                    $locked = GalleryAsset::query()->whereKey($asset->id)->lockForUpdate()->first();

                    return $locked instanceof GalleryAsset && $gallery->migrateLegacy($locked);
                });

                if ($moved) {
                    $secured++;
                } else {
                    $unavailable++;
                    $this->warn('Gallery file unavailable or not secured: asset #'.$asset->id);
                }
            } catch (Throwable $exception) {
                report($exception);
                $unavailable++;
                $this->warn('Could not secure gallery asset #'.$asset->id);
            }
        }

        $this->info("Archived post images: {$archived}; private gallery files verified: {$secured}; unavailable: {$unavailable}");

        return $unavailable === 0 ? self::SUCCESS : self::FAILURE;
    }
}
