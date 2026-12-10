# AvCo on Render. Vite runs `php artisan wayfinder:generate`, so the build
# stage has PHP and Node together. The final stage is FrankenPHP and has neither Node nor Composer.

FROM php:8.4-cli-bookworm AS build

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/install-php-extensions

RUN install-php-extensions \
        pgsql \
        pdo_pgsql \
        mbstring \
        xml \
        curl \
        zip \
        gd \
        intl \
        bcmath

# Bookworm's nodejs package is too old for this Vite build.
RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl gnupg \
    && curl -fsSL https://deb.nodesource.com/setup_24.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# Throwaway key so Artisan can boot while Wayfinder generates routes.
# This ENV stays in the build stage. Render injects the real APP_KEY.
ENV APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=

COPY . .

# .dockerignore drops the storage cache folders; Laravel needs them to boot (wayfinder runs artisan during the Vite build).
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

RUN composer install \
        --no-dev \
        --optimize-autoloader \
        --no-interaction \
        --no-scripts \
    && php artisan package:discover --ansi \
    && npm ci \
    && npm run build \
    && rm -rf node_modules

FROM dunglas/frankenphp:1-php8.4

RUN install-php-extensions pdo_pgsql pgsql gd intl zip bcmath \
    && apt-get update \
    && apt-get install -y --no-install-recommends poppler-utils \
    && rm -rf /var/lib/apt/lists/* \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php-avco.ini /usr/local/etc/php/conf.d/avco.ini

# Render Free is 512 MB. FrankenPHP opens two PHP threads per CPU it can
# see, and the container often sees the host's CPUs. Pin this to two threads.
ENV GOMAXPROCS=1

WORKDIR /app

COPY --from=build /app /app

# Port 10000 is unprivileged, so the process does not need root or the
# bind-port capability the base image puts on the FrankenPHP binary.
RUN useradd --uid 1000 --create-home --shell /usr/sbin/nologin app \
    && setcap -r /usr/local/bin/frankenphp \
    && mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R app:app storage bootstrap/cache /config/caddy /data/caddy /home/app \
    && chmod 755 docker/start.sh

USER app

EXPOSE 10000

# The base image probes Caddy's admin port. php-server does not open it.
# Render calls /up itself.
HEALTHCHECK NONE

ENTRYPOINT ["/app/docker/start.sh"]
