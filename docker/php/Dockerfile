FROM php:8.4-fpm-alpine

RUN apk add --no-cache \
        icu-dev \
        libzip-dev \
        oniguruma-dev \
        unzip \
        git \
    && docker-php-ext-install \
        intl \
        pdo_mysql \
        zip \
        mbstring \
        opcache

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Local dev speed: opcache validates file timestamps only every 60 seconds.
COPY opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini
# Upload limits matching nginx/app.upload_max_bytes (10 MB).
COPY uploads.ini /usr/local/etc/php/conf.d/zz-uploads.ini

WORKDIR /app
