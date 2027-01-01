#!/bin/sh
set -eu
composer install --no-interaction --prefer-dist --no-progress
php bin/console.php menu:index
