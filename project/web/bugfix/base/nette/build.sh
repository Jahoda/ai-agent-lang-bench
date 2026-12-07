#!/bin/sh
# Regenerates the autoloader and warms up the DI container cache.
set -e
cd "$(dirname "$0")"
composer dump-autoload --optimize --quiet 2>/dev/null || true
rm -rf temp/cache
php bin/console list > /dev/null
