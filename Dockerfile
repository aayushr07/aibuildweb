FROM composer:2

RUN apk add --no-cache \
    bash \
    poppler-utils \
    mysql-client \
    php85 \
    php85-cli \
    php85-pdo \
    php85-pdo_mysql \
    php85-pdo_sqlite \
    php85-sqlite3 \
    php85-gd \
    php85-intl \
    php85-bcmath \
    php85-mbstring \
    php85-xml \
    php85-dom \
    php85-simplexml \
    php85-xmlreader \
    php85-xmlwriter \
    php85-curl \
    php85-zip \
    php85-tokenizer \
    php85-openssl \
    php85-fileinfo \
    php85-session \
    php85-ctype \
    php85-phar \
    php85-iconv \
    && ln -sf /usr/bin/php85 /usr/local/bin/php \
    && ln -sf /usr/bin/php85 /usr/bin/php

COPY docker/php.ini /etc/php85/conf.d/99-app.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh && chmod +x /usr/local/bin/entrypoint.sh

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --optimize-autoloader

COPY . /var/www/html

RUN composer dump-autoload --no-dev --optimize \
    && php artisan package:discover --ansi \
    && chmod -R 775 storage bootstrap/cache

ENV PHP_CLI_SERVER_WORKERS=4

EXPOSE 8080

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
