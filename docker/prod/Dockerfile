# syntax=docker/dockerfile:1
#
# Production images (docs/development/deployment.md). Built from the repository root:
#   docker compose -f compose.prod.yaml build
#
#   build  PHP + Node together: Composer installs without dev packages, then Vite builds
#          the assets (Wayfinder's Vite plugin runs `php artisan wayfinder:generate`).
#   app    PHP-FPM runtime: code, vendor/ and public/build only; opcache never re-checks
#          files; runs as www-data, which can write only storage/ and bootstrap/cache.
#          Also used by the scheduler and for migrations.
#   web    Caddy with the built public/ directory: HTTPS, static files, PHP via FastCGI.

ARG PHP_VERSION=8.5
ARG NODE_VERSION=26
ARG DEBIAN_RELEASE=trixie

FROM node:${NODE_VERSION}-${DEBIAN_RELEASE} AS node
FROM composer:2 AS composer

# ---------------------------------------------------------------------------- build
FROM php:${PHP_VERSION}-cli-${DEBIAN_RELEASE} AS build

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends unzip libicu-dev libpq-dev; \
    docker-php-ext-install -j"$(nproc)" pdo_pgsql intl; \
    rm -rf /var/lib/apt/lists/*

COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm
COPY --from=composer /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev \
 && php artisan package:discover --ansi \
 && npm run build \
 && rm -rf node_modules public/hot

# ---------------------------------------------------------------------------- app
FROM php:${PHP_VERSION}-fpm-${DEBIAN_RELEASE} AS app

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends libicu-dev libpq-dev libfcgi-bin; \
    # opcache is built into PHP 8.5 itself (configured in php.ini).
    docker-php-ext-install -j"$(nproc)" pdo_pgsql intl; \
    rm -rf /var/lib/apt/lists/*

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/prod/php.ini "$PHP_INI_DIR/conf.d/zz-prod.ini"
COPY docker/prod/php-fpm.conf /usr/local/etc/php-fpm.d/zz-prod.conf

WORKDIR /var/www/html
# The code belongs to root (PHP can't rewrite it); only the caches and logs are writable.
COPY --from=build /app /var/www/html
COPY docker/prod/entrypoint.sh /usr/local/bin/vocabia-entrypoint
RUN chmod +x /usr/local/bin/vocabia-entrypoint \
 && chown root:root /var/www/html && chmod 755 /var/www/html \
 && chown -R www-data:www-data storage bootstrap/cache

USER www-data
EXPOSE 9000

HEALTHCHECK --interval=10s --timeout=3s --start-period=20s --retries=3 \
    CMD SCRIPT_NAME=/ping SCRIPT_FILENAME=/ping REQUEST_METHOD=GET \
        cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q pong || exit 1

ENTRYPOINT ["vocabia-entrypoint"]
CMD ["php-fpm", "-F"]

# ---------------------------------------------------------------------------- web
FROM caddy:2.11 AS web

COPY docker/prod/Caddyfile /etc/caddy/Caddyfile
COPY --from=build /app/public /var/www/html/public
