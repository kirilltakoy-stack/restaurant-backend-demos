# Ответы в том же формате, что у приложений. Коды и тексты 404 и 405 совпадают с ответами Slim.
location @not_found {
    include /etc/nginx/portfolio/error.inc;
    return 404 '{"error":"404 Not Found","code":"route_not_found"}';
}
# Методы API проверяет Slim, здесь остаются только статические файлы.
location @method_not_allowed {
    include /etc/nginx/portfolio/error.inc;
    set $allow "GET, HEAD";
    return 405 '{"error":"405 Method Not Allowed","code":"method_not_allowed"}';
}
location @body_too_large {
    include /etc/nginx/portfolio/error.inc;
    return 413 '{"error":"Тело запроса больше 16 КБ.","code":"body_too_large"}';
}
location @too_many_requests {
    include /etc/nginx/portfolio/error.inc;
    set $retry_after $limit_pause;
    return 429 '{"error":"Слишком много запросов. Повторите через несколько секунд.","code":"too_many_requests"}';
}
location @bad_gateway {
    include /etc/nginx/portfolio/error.inc;
    return 502 '{"error":"Не удалось получить ответ от приложения.","code":"bad_gateway"}';
}
location @gateway_timeout {
    include /etc/nginx/portfolio/error.inc;
    return 504 '{"error":"Время ожидания ответа приложения истекло.","code":"gateway_timeout"}';
}
