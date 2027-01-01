# Приём уведомлений кассы /v1/events и /health наружу не открываем.
set $events_upstream http://events-nginx;

location = /v1/runs {
    # Одно место освобождается за 4 секунды.
    set $limit_pause 4;
    limit_req zone=run_start_ip burst=5 nodelay;
    limit_req zone=run_start_all burst=10 nodelay;
    include /etc/nginx/portfolio/proxy.inc;
    proxy_pass $events_upstream;
}
location ~ ^/v1/runs/[^/]+$ {
    limit_req zone=run_history_ip burst=40 nodelay;
    limit_req zone=run_history_all burst=60 nodelay;
    include /etc/nginx/portfolio/proxy.inc;
    proxy_pass $events_upstream;
}
location = /events/doc {
    set $page docs;
    limit_req zone=docs_ip burst=20 nodelay;
    limit_req zone=docs_all burst=40 nodelay;
    rewrite ^ /doc break;
    include /etc/nginx/portfolio/proxy.inc;
    proxy_pass $events_upstream;
}
