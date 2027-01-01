#!/bin/sh
set -eu
umask 077
dir=${SEARCH_SECRETS_DIR:?Use make init}
case "$dir" in
    /*) ;;
    *) echo 'SEARCH_SECRETS_DIR must be absolute' >&2; exit 1 ;;
esac
if [ ! -d "$dir" ]; then
    existing=$(docker volume ls -q --filter "label=com.docker.compose.project=$COMPOSE_PROJECT_NAME" --filter "label=com.docker.compose.volume=search_data")
    if [ -n "$existing" ]; then
        echo 'Restore the original search master key.' >&2
        exit 1
    fi
    mkdir -p "$dir"
    openssl rand -hex 32 > "$dir/master"
    # Доступ на хосте ограничен каталогом, в контейнере файл читает пользователь app.
    chmod 0444 "$dir/master"
fi
test -s "$dir/master"
