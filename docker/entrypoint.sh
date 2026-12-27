#!/bin/sh
# Settings come from the environment, so the caches are built when the container starts.
set -e
php artisan config:cache --quiet
php artisan route:cache --quiet
php artisan view:cache --quiet
exec "$@"
