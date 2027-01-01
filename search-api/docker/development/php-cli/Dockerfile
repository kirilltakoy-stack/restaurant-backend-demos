ARG PHP_VERSION=8.5
ARG ALPINE_VERSION

FROM composer:2.11.2 AS dependencies
FROM php:${PHP_VERSION}-cli-alpine${ALPINE_VERSION}

RUN docker-php-ext-install pcntl \
    && apk add --no-cache git unzip nodejs \
    && addgroup -S app && adduser -S -G app -h /home/app app \
    && mkdir /keys && chown app:app /keys

COPY --from=dependencies /usr/bin/composer /usr/local/bin/composer
COPY common/php/conf.d/ /usr/local/etc/php/conf.d/
WORKDIR /app
USER app
