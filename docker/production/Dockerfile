# Immagine di produzione: codice incluso, senza strumenti di sviluppo.
# Un solo contenitore con Caddy (HTTPS automatico), PHP-FPM, coda e scheduler.
# Si costruisce con compose.production.yaml. Guida: docs/PRODUZIONE.md

FROM php:8.5-fpm-alpine AS base
RUN apk add --no-cache icu-libs icu-data-full libzip \
    && apk add --no-cache --virtual .build $PHPIZE_DEPS icu-dev libzip-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql intl zip pcntl \
    && apk del .build \
    && rm -rf /usr/src/php* /tmp/*
WORKDIR /app

FROM base AS build
RUN apk add --no-cache git unzip zstd
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY . .
# Dell'SDK di Amazon serve solo S3 (allegati su s3): via le descrizioni degli altri servizi.
RUN find vendor/aws/aws-sdk-php/src/data -mindepth 1 -maxdepth 1 -type d \
        ! -name s3 ! -name sts ! -name sso ! -name sso-oidc ! -name signin -exec rm -rf {} + \
    && mkdir -p bootstrap/cache/views storage/app/private storage/app/public storage/logs \
        storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && composer dump-autoload --no-dev --classmap-authoritative --no-interaction \
    && VIEW_COMPILED_PATH=/app/bootstrap/cache/views php artisan view:cache \
    && find public -type f \( -name '*.css' -o -name '*.js' -o -name '*.svg' \) -size +1k \
        -exec gzip -9 -k {} \; -exec zstd -19 -q -k {} \; \
    && rm -rf docker .dockerignore Dockerfile compose*.yaml AGENTS.md README*.md

FROM base
COPY --from=caddy:2-alpine /usr/bin/caddy /usr/local/bin/caddy
COPY docker/production/php.ini /usr/local/etc/php/conf.d/zz-tracker.ini
COPY docker/production/fpm.conf /usr/local/etc/php-fpm.d/zz-tracker.conf
COPY docker/production/Caddyfile /etc/caddy/Caddyfile
COPY docker/production/start.sh /usr/local/bin/tracker-start
COPY --from=build --chown=www-data:www-data /app /app
RUN chmod +x /usr/local/bin/tracker-start && mkdir -p /data && chown www-data:www-data /data
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr LOG_LEVEL=warning \
    VIEW_COMPILED_PATH=/app/bootstrap/cache/views XDG_DATA_HOME=/data XDG_CONFIG_HOME=/tmp
USER www-data
VOLUME ["/app/storage", "/data"]
EXPOSE 80 443 443/udp
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s CMD wget -qO /dev/null http://127.0.0.1:2080/up || exit 1
# L'immagine di PHP userebbe SIGQUIT, che tracker-start non aspetta.
STOPSIGNAL SIGTERM
CMD ["tracker-start"]
