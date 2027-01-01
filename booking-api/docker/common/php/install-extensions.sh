#!/bin/sh
set -eu

apk add --no-cache libpq
apk add --no-cache --virtual .build-deps libpq-dev
docker-php-ext-install pdo_pgsql "$@"
apk del .build-deps
