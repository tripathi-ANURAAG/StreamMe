#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

# The disk is mounted only at runtime. Drop privileges before running Laravel.
if [[ $EUID -eq 0 ]]; then
    mkdir -p /data bootstrap/cache
    chown www-data:www-data /data public bootstrap/cache
    exec setpriv --reuid=www-data --regid=www-data --init-groups bash deploy/start.sh
fi

source deploy/prepare.sh
php-fpm -F -y "$PWD/deploy/php-fpm.conf" &
fpm=$!
caddy run --config "$PWD/deploy/Caddyfile" --adapter caddyfile &
web=$!

shutdown() {
    kill -TERM "$web" 2>/dev/null || true
    kill -QUIT "$fpm" 2>/dev/null || true
    wait "$web" "$fpm" 2>/dev/null || true
}
trap 'shutdown; exit 0' TERM INT
# Let the host restart the service if either process dies.
wait -n "$fpm" "$web" || true
shutdown
exit 1
