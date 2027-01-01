# Повтор с Idempotency-Key тоже расходует предел: ключ задаёт клиент, исключение позволило бы его обойти.
location ~ ^/v1/reservations(?:/[^/]+/cancel)?$ {
    limit_req zone=booking_write_ip burst=15 nodelay;
    limit_req zone=booking_write_all burst=40 nodelay;
    include /etc/nginx/portfolio/booking-fpm.inc;
}
location ~ ^/v1/(?:reservations/[^/]+|tables/availability)$ {
    limit_req zone=booking_read_ip burst=20 nodelay;
    limit_req zone=booking_read_all burst=40 nodelay;
    include /etc/nginx/portfolio/booking-fpm.inc;
}
location = /doc {
    set $page booking-docs;
    limit_req zone=docs_ip burst=20 nodelay;
    limit_req zone=docs_all burst=40 nodelay;
    include /etc/nginx/portfolio/booking-fpm.inc;
}
