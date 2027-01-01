#!/bin/sh
set -eu
umask 077

dir=${EVENTS_SECRETS_DIR:?Use make init}
case "$dir" in
    /*) ;;
    *) echo "EVENTS_SECRETS_DIR must be absolute" >&2; exit 1 ;;
esac

# Существующий набор не меняем. Замена одного файла не поменяла бы пароль в PostgreSQL.
if [ ! -e "$dir" ]; then
    existing=$(docker volume ls -q \
        --filter "label=com.docker.compose.project=$COMPOSE_PROJECT_NAME" \
        --filter "label=com.docker.compose.volume=events_pgdata")
    if [ -n "$existing" ]; then
        echo "Database volume exists. Restore its original secrets in $dir." >&2
        exit 1
    fi
    mkdir -p "$dir"
    for name in postgres migrator app rabbitmq; do
        openssl rand -hex 32 > "$dir/${name}_password"
        # Каталог на диске закрыт (0700). В контейнеры файлы монтируются для разных UID.
        chmod 0444 "$dir/${name}_password"
    done
fi

for name in postgres migrator app rabbitmq; do
    if [ ! -s "$dir/${name}_password" ]; then
        echo "Missing or empty secret: $dir/${name}_password. Restore the original set." >&2
        exit 1
    fi
done
