# Runs the Codeception suite on a given PHP version:
#   docker build -f tests/Dockerfile --build-arg PHP_VERSION=8.5 -t phing-service-tests .
#   docker run --rm phing-service-tests
ARG PHP_VERSION=8.5

FROM composer:2 AS composer

FROM php:${PHP_VERSION}-cli
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /app
COPY . .
RUN composer update --no-interaction --no-progress
CMD ["vendor/bin/codecept", "run", "unit"]
