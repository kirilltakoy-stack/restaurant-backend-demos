ARG PHP_VERSION=8.5
ARG ALPINE_VERSION

FROM composer:2.11.2 AS dependencies
FROM php:${PHP_VERSION}-cli-alpine${ALPINE_VERSION}

RUN --mount=type=bind,source=common/php/install-extensions.sh,target=/tmp/install-extensions.sh \
    sh /tmp/install-extensions.sh pcntl \
    && apk add --no-cache git unzip nodejs \
    && addgroup -S app && adduser -S -G app -h /home/app app

COPY --from=dependencies /usr/bin/composer /usr/local/bin/composer
COPY common/php/conf.d/ /usr/local/etc/php/conf.d/
WORKDIR /app
USER app
