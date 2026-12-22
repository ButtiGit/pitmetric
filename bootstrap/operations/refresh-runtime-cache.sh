#!/bin/sh
# Run only in the deployed Laravel container (or a local/CI checkout).
# Do not precompile Blade/Livewire views or flush the application cache.
set -eu
cd "$(dirname "$0")/../.."

repair_cache_permissions() {
    if [ "$(id -u)" -eq 0 ]; then
        # The Coolify PHP-FPM pool runs as nobody. Restrict changes to generated caches.
        chown -R "$(id -u nobody):$(id -g nobody)" bootstrap/cache storage/framework/views
    fi
    chmod -R u+rwX,g+rwX bootstrap/cache storage/framework/views
}

mkdir -p bootstrap/cache storage/framework/views
repair_cache_permissions
# Artisan may recreate a subdirectory under the invoking user's ownership.
trap 'repair_cache_permissions' EXIT
php artisan optimize:clear --except=cache --no-interaction
php artisan config:cache --no-interaction
php artisan event:cache --no-interaction
php artisan route:cache --no-interaction
