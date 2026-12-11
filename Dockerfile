FROM php:8.3-cli

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN install-php-extensions pdo_mysql intl zip gd exif bcmath opcache

WORKDIR /app

ENV COMPOSER_ALLOW_SUPERUSER=1
# Kilka procesów, żeby równoległe zapytania Livewire nie czekały na siebie
ENV PHP_CLI_SERVER_WORKERS=4

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload"]
