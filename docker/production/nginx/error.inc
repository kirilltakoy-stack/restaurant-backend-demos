# Без пустого types тип ответа определялся бы по расширению в адресе: ошибка для /js/a.js пришла бы как JavaScript.
types { }
default_type application/json;
set $page "";
set $cache_control no-store;
