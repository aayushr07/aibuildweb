#!/usr/bin/env bash
set -e

cd /var/www/html

if [ -f .env ]; then
    php artisan storage:link --quiet || true
fi

exec "$@"
