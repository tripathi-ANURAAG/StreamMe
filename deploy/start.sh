#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

# Render Free needs no mount. Keep /data available for existing self-hosted installs.
if [[ $EUID -eq 0 ]]; then
    mkdir -p bootstrap/cache
    chown www-data:www-data public bootstrap/cache
    if [[ ${EPHEMERAL_STORAGE:-false} != true && -z ${RENDER:-} ]]; then
        mkdir -p /data
        chown www-data:www-data /data
    fi
    exec setpriv --reuid=www-data --regid=www-data --init-groups bash deploy/start.sh
fi

source deploy/prepare.sh
# Keep writing to the inherited log stream after dropping privileges.
php-fpm --nodaemonize --force-stderr -y "$PWD/deploy/php-fpm.conf" &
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
