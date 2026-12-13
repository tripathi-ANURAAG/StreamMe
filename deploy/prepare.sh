#!/usr/bin/env bash
# Sourced from the application root, before starting either server.
set -euo pipefail
umask 027
: "${APP_KEY:?Set a persistent Laravel APP_KEY in the service secrets}"
export APP_ENV=production APP_DEBUG=false
export PORT="${PORT:-8080}"
export APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-https://${RAILWAY_PUBLIC_DOMAIN:-localhost}}}"
export LOG_CHANNEL="${LOG_CHANNEL:-stderr}" LOG_LEVEL="${LOG_LEVEL:-warning}"
export SESSION_DRIVER=file SESSION_SECURE_COOKIE=true SESSION_HTTP_ONLY=true SESSION_EXPIRE_ON_CLOSE=true
export CACHE_STORE=file QUEUE_CONNECTION=sync VIDEO_MAX_MB=200
export MAIL_MAILER=smtp MAIL_SCHEME="${MAIL_SCHEME:-smtp}" MAIL_HOST="${MAIL_HOST:-smtp-relay.brevo.com}" MAIL_PORT="${MAIL_PORT:-587}"
export MAIL_FROM_NAME="${MAIL_FROM_NAME:-StreamMe}" APP_NAME=StreamMe
export PHP_INI_SCAN_DIR="${PHP_INI_SCAN_DIR:-}:$PWD/deploy"
export LARAVEL_STORAGE_PATH="${LARAVEL_STORAGE_PATH:-/data/storage}"
export DB_CONNECTION="${DB_CONNECTION:-sqlite}"
export XDG_CONFIG_HOME=/tmp/caddy-config XDG_DATA_HOME=/tmp/caddy-data

mkdir -p bootstrap/cache "$LARAVEL_STORAGE_PATH"/{app/private,app/public/{static,videos,thumbnails,avatars,banners},framework/{cache/data,sessions,views},logs}
cp storage/app/public/static/poster.svg "$LARAVEL_STORAGE_PATH/app/public/static/poster.svg"
if [[ "$DB_CONNECTION" == sqlite ]]; then
    export DB_DATABASE="${DB_DATABASE:-/data/database.sqlite}"
    if [[ ! -f "$DB_DATABASE" ]]; then
        touch "$DB_DATABASE"
    fi
fi

php artisan config:clear
php artisan migrate --force
if [[ ! -e public/storage ]]; then
    php artisan storage:link
fi
# Never serve a stale link to the entire media disk.
php -r '
    $target = realpath(getenv("LARAVEL_STORAGE_PATH")."/app/public/static");
    if (!$target || realpath("public/storage") !== $target) {
        fwrite(STDERR, "Invalid public/storage link. Expected the static poster directory.\n");
        exit(1);
    }
'
# Idempotent reference data only. New accounts need countries and upload categories.
php artisan db:seed --force
php artisan optimize
