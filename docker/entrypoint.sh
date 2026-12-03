#!/usr/bin/env bash
set -e

cd /var/www/html

mkdir -p /var/www/html/storage/app/public \
         /var/www/html/storage/framework/cache/data \
         /var/www/html/storage/framework/sessions \
         /var/www/html/storage/framework/views \
         /var/www/html/storage/logs \
         /var/www/html/bootstrap/cache

ln -sfn /var/www/html/storage/app/public /var/www/html/public/storage

if [ -n "${DB_HOST:-}" ] && [ "${SKIP_MIGRATIONS:-false}" != "true" ]; then
    for i in 1 2 3 4 5; do
        if php artisan migrate --force; then
            break
        fi
        echo "Waiting for database before retrying migrations ($i/5)..."
        sleep 3
    done
fi

if [ "$#" -gt 0 ]; then
    exec "$@"
fi

exec php artisan serve --host=0.0.0.0 --port="${PORT:-8080}"
