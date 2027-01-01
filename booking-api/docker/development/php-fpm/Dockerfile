ARG PHP_VERSION=8.5
ARG ALPINE_VERSION
FROM php:${PHP_VERSION}-fpm-alpine${ALPINE_VERSION}

RUN --mount=type=bind,source=common/php/install-extensions.sh,target=/tmp/install-extensions.sh \
    sh /tmp/install-extensions.sh

COPY common/php/conf.d/ /usr/local/etc/php/conf.d/
COPY development/php-fpm/opcache.ini /usr/local/etc/php/conf.d/zz-development.ini
COPY development/php-fpm/www.conf /usr/local/etc/php-fpm.d/zz-application.conf
COPY development/php-fpm/entrypoint.sh /usr/local/bin/booking-entrypoint
WORKDIR /app
ENTRYPOINT ["sh", "/usr/local/bin/booking-entrypoint"]
CMD ["php-fpm"]
