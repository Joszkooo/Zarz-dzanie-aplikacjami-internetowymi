FROM php:8.3-fpm

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# redis instalujemy już teraz (użyje go wersja v6), żeby nie kompilować obrazu na Pi drugi raz
RUN install-php-extensions pdo_mysql intl zip gd exif bcmath opcache redis

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-foodhall.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/www.conf

WORKDIR /app

ENV COMPOSER_ALLOW_SUPERUSER=1
# Kontener działa jako zwykły użytkownik (compose.yaml), więc composer potrzebuje zapisywalnego katalogu
ENV COMPOSER_HOME=/tmp/composer
# Domyślne wartości; nadpisuje je compose.yaml (z .env)
ENV FPM_MAX_CHILDREN=8
ENV PHP_OPCACHE_VALIDATE_TIMESTAMPS=1

# CMD z obrazu bazowego: php-fpm
