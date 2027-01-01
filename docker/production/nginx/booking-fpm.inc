# Единственная точка входа. Исходный путь приложение получает в REQUEST_URI.
rewrite ^ /index.php break;
gzip off;
include fastcgi_params;
fastcgi_param SCRIPT_FILENAME /app/public/index.php;
fastcgi_pass php-fpm:9000;
fastcgi_read_timeout 7s;
