# Update Studio production setup

The public /updates page remains readable during a rolling deploy. Update Studio requires the latest database migrations before publishing or editing uploaded media.

Back up MySQL and any existing files before deploying. In Coolify, mount persistent storage at /app/storage/app/public (legacy images and videos) and /app/storage/app/private (gallery, documents and telemetry). Copy existing files out of the old container before adding a new mount or redeploying, and restore them into the corresponding volume.

After deploying, run in the Coolify application terminal:

```sh
php artisan migrate --force --no-interaction
php artisan pitmetric:secure-uploads
php artisan storage:link
php artisan optimize:clear --except=cache
php artisan optimize
```

New post images are archived directly in the database; previously uploaded images are archived if their original file is still available. The secure-uploads command reports missing media and preserves existing post image files. Restore missing originals from backup and rerun it. Published video files still require the public volume, and external media URLs remain database references.

Set the runtime variable PITMETRIC_EDITOR_EMAILS in Coolify to a comma-separated list of trusted account email addresses. Do not commit real editor email addresses to the public repository.
