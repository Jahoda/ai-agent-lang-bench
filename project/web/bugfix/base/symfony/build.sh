#!/bin/sh
# Warms up the production cache so that the server starts quickly.
set -e
cd "$(dirname "$0")"
APP_ENV=prod APP_DEBUG=0 php bin/console cache:clear --no-interaction
