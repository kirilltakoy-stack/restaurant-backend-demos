#!/bin/sh
set -eu
umask 077

dir=${BOOKING_SECRETS_DIR:?Use make secrets}
case "$dir" in
    /*) ;;
    *) echo "BOOKING_SECRETS_DIR must be absolute" >&2; exit 1 ;;
esac
mkdir -p "$(dirname "$dir")"

# Существующий набор не меняем. Замена одного файла не поменяла бы пароль в PostgreSQL.
if [ ! -e "$dir" ]; then
    existing=$(docker volume ls -q \
        --filter "label=com.docker.compose.project=$COMPOSE_PROJECT_NAME" \
        --filter "label=com.docker.compose.volume=pgdata_secure")
    if [ -n "$existing" ]; then
        echo "Database volume exists. Restore its original secrets in $dir." >&2
        exit 1
    fi
    mkdir "$dir"
    for role in postgres migrator app; do
        file="$dir/${role}_password"
        openssl rand -hex 32 > "$file"
        # Каталог на хосте закрыт (0700). В контейнеры файлы монтируются для разных UID.
        chmod 0444 "$file"
    done
fi

for role in postgres migrator app; do
    file="$dir/${role}_password"
    if [ ! -f "$file" ] || [ ! -s "$file" ]; then
        echo "Missing or empty secret: $file. Restore the original set." >&2
        exit 1
    fi
done
