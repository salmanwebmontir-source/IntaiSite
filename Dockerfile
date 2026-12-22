# Used by both the `app` (Apache) and `monitor` (php CLI) services.
FROM php:8.2-apache

# curl, mbstring, openssl and pdo are already compiled into the base image.
RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# Pages load ../app/..., so app/ must sit beside the web root, not inside it.
COPY app/ /var/www/app/
COPY public/ /var/www/html/

WORKDIR /var/www/html
EXPOSE 80
