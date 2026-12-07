#!/bin/sh
# No compilation step: refresh the autoloader and clear stale framework caches.
set -e
cd "$(dirname "$0")"
composer dump-autoload --optimize --quiet
php artisan optimize:clear >/dev/null
