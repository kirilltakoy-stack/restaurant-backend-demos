#!/bin/sh
set -eu

if [ ! -r vendor/autoload.php ]; then
    echo "Missing Composer dependencies. Run make init in search-api." >&2
    exit 1
fi

exec docker-php-entrypoint "$@"
