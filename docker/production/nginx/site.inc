# Браузер каждый раз сверяет версию файлов: страница ссылается на них по именам без версий.
location = / {
    set $page site;
    set $cache_control no-cache;
    try_files /index.html =404;
}
location = /index.html {
    set $page site;
    set $cache_control no-cache;
    try_files $uri =404;
}
location ~ ^/(?:menu\.json|robots\.txt|sitemap\.xml)$ {
    set $cache_control no-cache;
    try_files $uri =404;
}
location ~ ^/(?:css|js|assets)/[^/]+\.(?:css|js|svg|png)$ {
    set $cache_control no-cache;
    try_files $uri =404;
}

# Файлы Swagger UI одинаковы для всех трёх API.
location = /swagger/swagger-ui.css {
    alias /app/vendor/swagger-api/swagger-ui/dist/swagger-ui.css;
}
location = /swagger/swagger-ui-bundle.js {
    alias /app/vendor/swagger-api/swagger-ui/dist/swagger-ui-bundle.js;
}
