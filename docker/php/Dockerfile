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

WORKDIR /app
