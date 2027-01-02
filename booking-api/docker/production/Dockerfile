FROM composer:2.11.2 AS composer

FROM php:8.5.14-fpm-alpine3.25 AS php
# fcgi нужен проверке готовности PHP-FPM.
RUN --mount=type=bind,source=docker/common/php/install-extensions.sh,target=/tmp/install-extensions.sh \
    sh /tmp/install-extensions.sh \
    && apk add --no-cache fcgi
COPY docker/common/php/conf.d/ /usr/local/etc/php/conf.d/
COPY docker/production/php/opcache.ini /usr/local/etc/php/conf.d/zz-production.ini
COPY docker/production/php/www.conf /usr/local/etc/php-fpm.d/zz-application.conf
WORKDIR /app

FROM php AS build
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN apk add --no-cache unzip
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-autoloader --no-interaction --no-progress --prefer-dist
COPY src/ src/
# Файлы Swagger UI отдаёт Nginx, в образе PHP они не нужны.
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && mkdir /swagger \
    && mv vendor/swagger-api/swagger-ui/dist/swagger-ui.css vendor/swagger-api/swagger-ui/dist/swagger-ui-bundle.js /swagger/ \
    && rm -r vendor/swagger-api/swagger-ui

# Один образ для PHP-FPM и миграций, чтобы их код всегда совпадал.
FROM php AS app
COPY bin/ bin/
COPY config/ config/
COPY public/ public/
COPY src/ src/
COPY templates/ templates/
COPY --from=build /app/vendor/ vendor/
# Кеш разметки Doctrine живёт вместе с контейнером, поэтому у нового выпуска он всегда новый.
ENV APP_ENV=production APP_CACHE_DIR=/var/cache/booking
RUN install -d -o www-data -g www-data "$APP_CACHE_DIR"
USER www-data

FROM node:24-alpine AS web-build
WORKDIR /app
COPY --from=site package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY --from=site index.html menu.json robots.txt sitemap.xml tsconfig.json vite.config.ts build.mjs ./
COPY --from=site src/ src/
COPY --from=site assets/ assets/
COPY --from=site css/ css/
RUN npm run build

FROM nginx:1.30.9-alpine3.24 AS nginx
COPY --from=build /swagger/ /app/vendor/swagger-api/swagger-ui/dist/
# Контексты public-nginx и site задаёт compose.production.yaml.
COPY --from=public-nginx default.conf /etc/nginx/conf.d/default.conf
COPY --from=public-nginx site.inc booking.inc booking-fpm.inc search.inc events.inc proxy.inc errors.inc error.inc /etc/nginx/portfolio/
COPY --from=public-nginx trusted-proxy.conf.template /etc/nginx/templates/trusted-proxy.conf.template
ENV TRUSTED_PROXY=unix:
COPY --from=public-nginx --chmod=0755 rotate-logs.sh /docker-entrypoint.d/40-rotate-logs.sh
RUN mkdir /var/log/portfolio
COPY --from=web-build /app/dist/ /web/

FROM postgres:17.12-alpine AS database
COPY docker/production/postgres/pg_hba.conf /etc/postgresql/pg_hba.conf
COPY docker/development/postgres/init.sql /docker-entrypoint-initdb.d/10-booking.sql
COPY docker/production/postgres/cleaner.sql /docker-entrypoint-initdb.d/20-cleaner.sql
# Выполняет сервис booking-cleanup.
COPY docker/production/postgres/cleanup.sql /cleanup.sql
