#!/bin/sh
set -e
cd /app

if [ -z "$APP_KEY" ]; then
    echo "[musix] APP_KEY is empty. Run: php artisan key:generate --show, then put it in .env" >&2
    exit 1
fi

mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs

php artisan migrate --force --no-interaction
# Cache config/routes/views from the current environment (.env via compose).
php artisan optimize --no-interaction

exec "$@"
