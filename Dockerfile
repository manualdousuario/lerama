# syntax=docker/dockerfile:1

# O Tailwind procura as classes usadas nos templates e no JavaScript.
FROM node:22-alpine AS assets
WORKDIR /build

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY assets ./assets
COPY templates ./templates
COPY src ./src
COPY public/js ./public/js
RUN npm run build

FROM serversideup/php:8.4-fpm-nginx AS base
USER root
RUN install-php-extensions gd intl

FROM base AS vendor
WORKDIR /var/www/html
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist \
    --no-scripts --no-autoloader

# Stage 4: application
FROM base
WORKDIR /var/www/html

# AUTORUN_ENABLED liga as automações de Laravel da imagem base, que derrubam o
# container quando não há artisan. As do Lerama estão em docker/entrypoint.d.
ENV APP_ENV=prod \
    APP_DEBUG=0 \
    PHP_OPCACHE_ENABLE=1 \
    HEALTHCHECK_PATH=/up \
    AUTORUN_ENABLED=false

COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /var/www/html/vendor ./vendor
COPY --from=assets --chown=www-data:www-data /build/public/assets ./public/assets
COPY --chmod=755 docker/entrypoint.d/ /etc/entrypoint.d/
COPY --chmod=755 docker/s6-rc.d/ /etc/s6-overlay/s6-rc.d/
COPY --chmod=755 docker/user-bundles.d/ /etc/s6-overlay/user-bundles.d/
COPY docker/php/zz-lerama-cli.ini /usr/local/etc/php/conf.d/zz-lerama-cli.ini

RUN composer dump-autoload --no-dev --optimize --classmap-authoritative && \
    php bin/console importmap:install && \
    php bin/console assets:install && \
    php bin/console asset-map:compile && \
    php bin/console cache:warmup && \
    ln -s ../storage/app/public public/storage && \
    chown -R www-data:www-data /var/www/html && \
    install -d -o www-data -g www-data /tmp/opcache

USER www-data

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
    CMD curl --insecure --silent --location --show-error --fail http://localhost:${NGINX_HTTP_PORT}${HEALTHCHECK_PATH} || exit 1
