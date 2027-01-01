FROM composer:2.11.2 AS composer

FROM php:8.5.14-fpm-alpine3.25 AS php
# fcgi нужен проверке готовности PHP-FPM, pcntl — корректной остановке обработчиков.
RUN --mount=type=bind,source=docker/common/php/install-extensions.sh,target=/tmp/install-extensions.sh \
    sh /tmp/install-extensions.sh pcntl \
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

# Один образ для PHP-FPM, миграций и обработчиков очередей, чтобы их код всегда совпадал.
FROM php AS app
COPY bin/ bin/
COPY config/ config/
COPY public/ public/
COPY src/ src/
COPY templates/ templates/
COPY --from=build /app/vendor/ vendor/
USER www-data

FROM nginx:1.30.9-alpine3.24 AS nginx
COPY docker/common/nginx/conf.d/default.conf /etc/nginx/conf.d/default.conf
COPY --from=build /swagger/ /app/vendor/swagger-api/swagger-ui/dist/

FROM postgres:17.12-alpine AS database
COPY docker/production/postgres/init.sql /docker-entrypoint-initdb.d/10-events.sql
COPY docker/production/postgres/cleaner.sql /docker-entrypoint-initdb.d/20-cleaner.sql
# Выполняет сервис events-cleanup.
COPY docker/production/postgres/cleanup.sql /cleanup.sql

FROM rabbitmq:4.4.2-alpine AS broker
COPY docker/development/rabbitmq/start.sh /usr/local/bin/start-events-broker
COPY docker/development/rabbitmq/rabbitmq.conf /etc/rabbitmq/conf.d/20-events.conf
COPY docker/production/rabbitmq/definitions.json /etc/rabbitmq/definitions.template.json
# Проверка готовности от root могла бы создать cookie Erlang раньше сервера и сорвать запуск.
USER rabbitmq
CMD ["sh", "/usr/local/bin/start-events-broker"]
