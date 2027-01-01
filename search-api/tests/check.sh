#!/bin/sh
set -eu

mode=${1:-all}
case "$mode" in
    all|quality|test|http) ;;
    *) echo "Usage: $0 [all|quality|test|http]" >&2; exit 2 ;;
esac

if [ "$mode" = all ] || [ "$mode" = quality ]; then
    vendor/bin/php-cs-fixer fix --config=.cs-fixer.php --no-interaction --dry-run --diff --using-cache=no --sequential --show-progress=none --no-ansi
    vendor/bin/rector process --dry-run --no-progress-bar --no-ansi
    vendor/bin/phpstan analyse --no-progress --memory-limit=512M --no-ansi
fi
if [ "$mode" = all ] || [ "$mode" = test ]; then
    composer test -- --colors=never
fi
if [ "$mode" != quality ]; then
    # Флаг нужен проверке сайта: она загружает его модули в отдельный контекст.
    node --experimental-vm-modules --disable-warning=ExperimentalWarning tests/http.mjs
fi
