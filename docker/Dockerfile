# syntax=docker/dockerfile:1

ARG PHP_IMAGE=dunglas/frankenphp:1-php8.4-alpine
ARG NODE_IMAGE=node:22-alpine

# ---- PHP base: FrankenPHP (Caddy + PHP in one binary) ----
FROM ${PHP_IMAGE} AS php-base
RUN install-php-extensions pdo_mysql pdo_pgsql opcache intl zip pcntl \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    # We listen on 8080, so drop the bind-low-ports file capability: it would
    # block exec under cap_drop: ALL + no-new-privileges.
    && apk add --no-cache --virtual .cap libcap && setcap -r /usr/local/bin/frankenphp && apk del .cap
COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-musix.ini
WORKDIR /app

# ---- Composer dependencies (no dev) ----
FROM php-base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# ---- Frontend build (Vite + Tailwind) ----
FROM ${NODE_IMAGE} AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
# Livewire's ESM bundle and pagination views are referenced by the build.
COPY --from=vendor /app/vendor/livewire ./vendor/livewire
COPY --from=vendor /app/vendor/laravel/framework/src/Illuminate/Pagination/resources/views ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views
RUN npm run build

# ---- Runtime ----
FROM php-base AS runtime
ENV SERVER_NAME=:8080 \
    XDG_CONFIG_HOME=/config \
    XDG_DATA_HOME=/data

COPY --from=vendor /app /app
COPY --from=assets /app/public/build /app/public/build
COPY docker/Caddyfile /etc/caddy/Caddyfile
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/musix-entrypoint

RUN rm -rf tests node_modules bootstrap/cache/*.php storage/logs/* storage/framework/cache/data/* storage/framework/sessions/* storage/framework/views/* \
    && mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache /data /config

USER www-data
EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD ["php", "/app/docker/healthcheck.php"]

ENTRYPOINT ["musix-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
