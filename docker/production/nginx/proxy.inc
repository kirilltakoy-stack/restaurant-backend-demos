# Имя в переменной Nginx ищет при запросе через DNS Docker. Без одного сервиса сайт и остальные API продолжают работать.
resolver 127.0.0.11 valid=10s;
proxy_connect_timeout 2s;
proxy_read_timeout 8s;
# Этот заголовок добавляет и внутренний Nginx, иначе он пришёл бы дважды.
proxy_hide_header X-Content-Type-Options;
# Внутренний Nginx записал бы этот адрес в журнал без ограничения срока.
proxy_set_header X-Forwarded-For "";
