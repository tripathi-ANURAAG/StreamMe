FROM php:8.4-fpm-bookworm

WORKDIR /app
RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates libpq-dev ffmpeg unzip util-linux \
    && docker-php-ext-install pdo_mysql pdo_pgsql \
    && php -r 'exit(extension_loaded("pdo_pgsql") ? 0 : 1);' \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && rm -rf /var/lib/apt/lists/*

COPY --from=caddy:2 /usr/bin/caddy /usr/local/bin/caddy
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --prefer-dist --no-interaction --no-progress --no-scripts

COPY artisan ./
COPY app/ app/
COPY bootstrap/ bootstrap/
COPY config/ config/
COPY database/migrations/ database/migrations/
COPY database/seeders/ database/seeders/
COPY deploy/ deploy/
COPY public/assets/ public/assets/
COPY public/index.php public/streamme-sw.js public/
COPY resources/ resources/
COPY routes/ routes/
COPY storage/app/public/static/poster.svg storage/app/public/static/
RUN composer dump-autoload --no-dev --optimize --no-interaction \
    && composer check-platform-reqs --no-dev \
    && setpriv --reuid=www-data --regid=www-data --init-groups \
        php-fpm --nodaemonize --force-stderr -t -y /app/deploy/php-fpm.conf \
    && caddy validate --config /app/deploy/Caddyfile --adapter caddyfile

# Render supplies PORT at runtime. Caddy listens on all interfaces on that port.
ENV PORT=10000
EXPOSE 10000
CMD ["bash", "deploy/start.sh"]
