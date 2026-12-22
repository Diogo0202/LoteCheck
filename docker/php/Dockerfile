FROM php:8.3-fpm-alpine

RUN apk add --no-cache postgresql-dev libzip-dev icu-dev oniguruma-dev libpng-dev freetype-dev libjpeg-turbo-dev $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_pgsql pgsql zip intl bcmath opcache pcntl gd \
    && apk del $PHPIZE_DEPS

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV TZ=America/Sao_Paulo
RUN echo "date.timezone=America/Sao_Paulo" > /usr/local/etc/php/conf.d/tz.ini
COPY conf.d/limites.ini /usr/local/etc/php/conf.d/limites.ini

WORKDIR /var/www/api
