#!/bin/sh
set -eu

# sockets требует php-amqplib.
apk add --no-cache libpq
apk add --no-cache --virtual .build-deps libpq-dev linux-headers
docker-php-ext-install -j"$(nproc)" pdo_pgsql sockets "$@"
apk del .build-deps
