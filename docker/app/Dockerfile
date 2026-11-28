# syntax=docker/dockerfile:1
#
# Development image for the `app` service: PHP-FPM + Composer + Node/npm in ONE image,
# because Wayfinder's Vite plugin runs `php artisan wayfinder:generate` (PRD §2).
# Versions verified compatible in M0 Phase B (see docs/development/docker.md).

ARG PHP_VERSION=8.5
ARG NODE_VERSION=26
# PHP and Node images must share a Debian release (same glibc) so the copied
# Node binary runs.
ARG DEBIAN_RELEASE=trixie

FROM node:${NODE_VERSION}-${DEBIAN_RELEASE} AS node
FROM composer:2 AS composer

FROM php:${PHP_VERSION}-fpm-${DEBIAN_RELEASE}

ARG DEBIAN_RELEASE
# Must match the `db` service major version: `pg_dump` (used by
# `artisan schema:dump`) refuses to dump a newer server.
ARG PG_MAJOR=18
ARG UID=1000
ARG GID=1000

# System packages, the PostgreSQL client from the official PGDG repository, and the PHP
# extensions Laravel needs that the base image lacks:
#   pdo_pgsql (database), intl (localised formatting), zip (Composer), pcntl (Pail).
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        ca-certificates curl git unzip libfcgi-bin libicu-dev libzip-dev; \
    install -d /usr/share/postgresql-common/pgdg; \
    curl -fsSL https://www.postgresql.org/media/keys/ACCC4CF8.asc \
        -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc; \
    echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt ${DEBIAN_RELEASE}-pgdg main" \
        > /etc/apt/sources.list.d/pgdg.list; \
    apt-get update; \
    apt-get install -y --no-install-recommends libpq-dev "postgresql-client-${PG_MAJOR}"; \
    docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip pcntl; \
    rm -rf /var/lib/apt/lists/*

# Node + npm from the official Node image (same Debian release => same glibc).
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
 && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

COPY --from=composer /usr/bin/composer /usr/bin/composer

# PHP development settings and FPM pool overrides.
RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
COPY php.ini "$PHP_INI_DIR/conf.d/zz-dev.ini"
COPY php-fpm.conf /usr/local/etc/php-fpm.d/zz-dev.conf

# The container runs as the host user (compose `user:`), so files created through the
# bind mount (vendor/, node_modules/, storage/logs) belong to you, not root. FPM's
# `user`/`group` directives only apply when started as root, so we comment them out to
# avoid a warning on every start.
RUN groupadd -o -g "${GID}" dev \
 && useradd -o -m -u "${UID}" -g "${GID}" -s /bin/bash dev \
 && sed -i -E 's/^(user|group) = /;&/' /usr/local/etc/php-fpm.d/www.conf

USER dev
WORKDIR /var/www/html

EXPOSE 9000 5173

# Liveness: ask FPM's ping endpoint (configured in php-fpm.conf) for "pong".
HEALTHCHECK --interval=10s --timeout=3s --start-period=5s --retries=3 \
    CMD SCRIPT_NAME=/ping SCRIPT_FILENAME=/ping REQUEST_METHOD=GET \
        cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q pong || exit 1

CMD ["php-fpm", "-F"]
