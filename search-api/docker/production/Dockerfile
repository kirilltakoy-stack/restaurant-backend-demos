FROM composer:2.11.2 AS composer

FROM php:8.5.14-fpm-alpine3.25 AS php
# fcgi нужен проверке готовности PHP-FPM.
RUN apk add --no-cache fcgi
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

# Один образ для PHP-FPM и индексации меню.
FROM php AS app
COPY bin/ bin/
COPY config/ config/
COPY public/ public/
COPY src/ src/
COPY templates/ templates/
COPY --from=build /app/vendor/ vendor/
# Контекст site задаёт compose.production.yaml.
COPY --from=site menu.json /data/menu.json
# Новый том ключей получает владельца этого каталога.
RUN install -d -o www-data -g www-data /keys
USER www-data

FROM nginx:1.30.9-alpine3.24 AS nginx
COPY docker/common/nginx/conf.d/default.conf /etc/nginx/conf.d/default.conf
COPY --from=build /swagger/ /app/vendor/swagger-api/swagger-ui/dist/
