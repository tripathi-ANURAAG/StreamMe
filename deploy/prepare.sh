#!/usr/bin/env bash
# Sourced from the application root, before starting either server.
set -euo pipefail
umask 027
: "${APP_KEY:?Set a persistent Laravel APP_KEY in the service secrets}"
export APP_ENV=production APP_DEBUG=false
export PORT="${PORT:-10000}"
export APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-https://${RAILWAY_PUBLIC_DOMAIN:-localhost}}}"
export LOG_CHANNEL="${LOG_CHANNEL:-stderr}" LOG_LEVEL="${LOG_LEVEL:-warning}"
export SESSION_DRIVER="${SESSION_DRIVER:-file}" SESSION_SECURE_COOKIE=true SESSION_HTTP_ONLY=true SESSION_EXPIRE_ON_CLOSE=true
export CACHE_STORE="${CACHE_STORE:-file}" QUEUE_CONNECTION=sync VIDEO_MAX_MB=200
export MAIL_MAILER=smtp MAIL_SCHEME="${MAIL_SCHEME:-smtp}" MAIL_HOST="${MAIL_HOST:-smtp-relay.brevo.com}" MAIL_PORT="${MAIL_PORT:-587}"
export MAIL_FROM_NAME="${MAIL_FROM_NAME:-StreamMe}" APP_NAME=StreamMe
export PHP_INI_SCAN_DIR="${PHP_INI_SCAN_DIR:-}:$PWD/deploy"
export XDG_CONFIG_HOME=/tmp/caddy-config XDG_DATA_HOME=/tmp/caddy-data

if [[ -n ${RENDER:-} ]]; then
    export EPHEMERAL_STORAGE=true
fi

if [[ ${EPHEMERAL_STORAGE:-false} == true ]]; then
    data_root=/tmp/streamme
    echo "Temporary media storage active. Uploads can disappear on sleep or restart."
else
    data_root=/data
fi
export LARAVEL_STORAGE_PATH="${LARAVEL_STORAGE_PATH:-$data_root/storage}"

# setpriv changes the user but can leave HOME=/root. Give libpq a private,
# accessible home for its optional ~/.postgresql files in both Artisan and FPM.
if [[ -n ${RENDER:-} || ${HOME:-} == /root ]]; then
    export HOME="$LARAVEL_STORAGE_PATH/framework/home"
    (umask 077; mkdir -p "$HOME")
fi

if [[ -n ${RENDER:-} ]]; then
    export DB_CONNECTION="${DB_CONNECTION:-pgsql}"
    db_url="${DB_URL:-${DATABASE_URL:-}}"
    # A Neon URL can replace a stale SQLite setting on an existing Render service.
    if [[ "$DB_CONNECTION" == sqlite && -n "$db_url" ]]; then
        export DB_CONNECTION=pgsql
    fi
    case "$DB_CONNECTION" in
        pgsql)
            export DB_SSLMODE="${DB_SSLMODE:-require}"
            if [[ "$DB_SSLMODE" == verify-* ]]; then
                export DB_SSLROOTCERT="${DB_SSLROOTCERT:-/etc/ssl/certs/ca-certificates.crt}"
            fi
            php deploy/check-postgres.php
            ;;
        mysql)
            : "${MYSQL_ATTR_SSL_CA:?Set MYSQL_ATTR_SSL_CA to the database CA file}"
            : "${DB_HOST:?Missing DB_HOST}" "${DB_DATABASE:?Missing DB_DATABASE}" "${DB_USERNAME:?Missing DB_USERNAME}" "${DB_PASSWORD:?Missing DB_PASSWORD}"
            ;;
        *) echo "On Render set DB_CONNECTION=pgsql and provide the Neon URL in DATABASE_URL, or use external mysql." >&2; exit 1 ;;
    esac
else
    export DB_CONNECTION="${DB_CONNECTION:-sqlite}"
fi

mkdir -p bootstrap/cache "$LARAVEL_STORAGE_PATH"/{app/private,app/public/{static,videos,thumbnails,avatars,banners},framework/{cache/data,sessions,views},logs}
if [[ ! storage/app/public/static/poster.svg -ef "$LARAVEL_STORAGE_PATH/app/public/static/poster.svg" ]]; then
    cp storage/app/public/static/poster.svg "$LARAVEL_STORAGE_PATH/app/public/static/poster.svg"
fi
if [[ "$DB_CONNECTION" == sqlite ]]; then
    export DB_DATABASE="${DB_DATABASE:-$data_root/database.sqlite}"
    mkdir -p "$(dirname "$DB_DATABASE")"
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
php artisan config:cache
php artisan route:cache
php artisan view:cache
