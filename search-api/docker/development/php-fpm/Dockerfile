ARG PHP_VERSION=8.5
ARG ALPINE_VERSION
FROM php:${PHP_VERSION}-fpm-alpine${ALPINE_VERSION}

COPY common/php/conf.d/ /usr/local/etc/php/conf.d/
COPY development/php-fpm/opcache.ini /usr/local/etc/php/conf.d/zz-development.ini
COPY development/php-fpm/www.conf /usr/local/etc/php-fpm.d/zz-application.conf
COPY development/php-fpm/entrypoint.sh /usr/local/bin/search-entrypoint
WORKDIR /app
ENTRYPOINT ["sh", "/usr/local/bin/search-entrypoint"]
CMD ["php-fpm"]
