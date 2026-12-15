# Backend image: PHP 8.4 CLI + extensions + composer.
# Used both as the local toolbox (composer/artisan/pest) and as the dev server.
FROM php:8.4-cli-bookworm

COPY --from=ghcr.io/mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libpq-dev \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions intl zip bcmath gd pcntl opcache pdo_pgsql pgsql

ENV COMPOSER_HOME=/tmp/composer
WORKDIR /app
EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
