#!/bin/sh
# Ограничивает срок и размер журналов с адресами посетителей. Образ Nginx выполняет этот файл перед стартом.
# В одном файле записи не больше чем за сутки. Через 6 суток после последней записи файл удаляется,
# поэтому адрес хранится не дольше 7 дней.
dir=/var/log/portfolio

archive() {
    for name in access error; do
        if [ -s "$dir/$name.log" ]; then
            mv "$dir/$name.log" "$dir/$name.$(date +%Y%m%d-%H%M%S).log"
        fi
    done
}
prune() {
    # Запас в 40 минут: проверка идёт раз в минуту.
    find "$dir" -name '*.*.log' -mmin +8600 -delete
    # При всплеске запросов ограничен и размер: остаются 20 последних файлов примерно по 10 МБ.
    ls -t "$dir"/*.*.log 2>/dev/null | tail -n +21 | xargs -r rm --
}

archive
prune
(
    day=$(date +%F)
    while sleep 60; do
        today=$(date +%F)
        if [ "$today" != "$day" ] || [ -n "$(find "$dir/access.log" "$dir/error.log" -size +10240k 2>/dev/null)" ]; then
            archive
            nginx -s reopen 2>/dev/null
            day=$today
        fi
        prune
    done
) < /dev/null &
