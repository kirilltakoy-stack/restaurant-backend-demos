# Все четыре файла обязательны: без любого из них Nginx не запустится и не примет перезагрузку.
include /etc/nginx/portfolio/resolver.conf;
include /etc/nginx/portfolio/search.conf;
include /etc/nginx/portfolio/events.conf;
include /etc/nginx/portfolio/site.conf;
