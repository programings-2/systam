# syntax=docker/dockerfile:1

FROM node:22-alpine AS assets
WORKDIR /build
COPY frontend/package.json frontend/package-lock.json ./frontend/
RUN cd frontend && npm ci
COPY frontend ./frontend
COPY backend ./backend
RUN cd frontend && npm run build

FROM composer:2 AS vendor
WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY backend .
RUN composer dump-autoload --optimize --no-scripts

FROM php:8.4-fpm-alpine AS runtime
RUN apk add --no-cache icu-dev libpq-dev libzip-dev oniguruma-dev freetype-dev libjpeg-turbo-dev libpng-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) pdo_pgsql pgsql bcmath pcntl zip intl gd opcache \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps

WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html
COPY --from=assets /build/backend/public/app /var/www/html/public/app
COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint
COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-squrtx.ini
RUN chmod +x /usr/local/bin/entrypoint \
    && mkdir -p storage/logs storage/framework/{cache,sessions,views} bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]
