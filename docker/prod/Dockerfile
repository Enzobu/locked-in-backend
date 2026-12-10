# syntax=docker/dockerfile:1
#
# Production image (#80). One image for every process of the stack
# (compose.prod.yml): Apache + mod_php for the API (default command), and
# the same code for the migrations, the Messenger worker, the locker WebSocket
# server, the scheduler and cron (other commands). See docs/deployment.md.
#
# Build from the repository root:
#   docker build -f docker/prod/Dockerfile -t locked-in-backend .
#
# The development image is ./Dockerfile; this file does not change it.

ARG PHP_IMAGE=php:8.3.37-apache-bookworm

FROM mlocati/php-extension-installer:2.13.2 AS php-extension-installer
FROM composer:2.11.3 AS composer

# --- Runtime base: PHP extensions and settings shared by build and app -------
FROM ${PHP_IMAGE} AS base

WORKDIR /var/www

COPY --from=php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions intl opcache pcntl pdo_mysql redis-6.3.0 \
    && rm /usr/local/bin/install-php-extensions

# Cron for containers (cron service): runs as an unprivileged user and
# logs to stdout. Checksums from the release notes of v0.2.51.
ARG SUPERCRONIC_VERSION=v0.2.51
RUN set -eux; \
    arch="$(dpkg --print-architecture)"; \
    case "${arch}" in \
        amd64) sha1=1692066e350a88ff4d7d6474fe3c7a6c41ec5e89 ;; \
        arm64) sha1=9d4c2000493215a1898502b2fc2dada3e8ea8c7a ;; \
        *) echo "unsupported architecture ${arch}" >&2; exit 1 ;; \
    esac; \
    curl -fsSL -o /usr/local/bin/supercronic \
        "https://github.com/aptible/supercronic/releases/download/${SUPERCRONIC_VERSION}/supercronic-linux-${arch}"; \
    echo "${sha1}  /usr/local/bin/supercronic" | sha1sum -c -; \
    chmod +x /usr/local/bin/supercronic

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/prod/php.ini $PHP_INI_DIR/conf.d/zz-app.ini

# --- Build: dependencies without dev packages, warmed cache ------------------
FROM base AS build

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/*

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1

# Dependencies first, so that a code change does not reinstall them.
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress

# Application code. .dockerignore keeps out dependencies, caches, tests, tools
# and local secrets; any new application directory (templates/...) is included.
COPY . .
# Build files are in the context but not needed at runtime.
RUN rm -rf docker Dockerfile .dockerignore html

# Authoritative class map, compiled .env (.env.local.php, defaults only: real
# environment variables win), then the prod cache and the bundle assets
# (Swagger UI). No secret is needed at build time; the cache warmer only
# needs a well-formed DATABASE_URL (no connection is opened).
# The class map comes from a second `composer install` (nothing to install,
# autoloader only), not from `composer dump-autoload`: with Composer 2.11,
# dump-autoload drops psr/http-factory, only reached through the virtual
# package psr/http-factory-implementation, and the WebSocket server fails.
RUN composer install --no-dev --no-scripts --classmap-authoritative --no-progress \
    && composer dump-env prod \
    && DATABASE_URL='mysql://build:build@127.0.0.1:3306/build' php bin/console cache:warmup \
    && php bin/console assets:install public --no-interaction \
    && rm -rf var/log/* \
    && chown -R www-data:www-data var

# --- Final image --------------------------------------------------------------
FROM base AS app

# Git commit of the build (make prod-build), reported to Sentry as the release.
ARG APP_RELEASE=unknown
ENV APP_ENV=prod \
    APP_DEBUG=0 \
    SENTRY_RELEASE=${APP_RELEASE}

# Apache runs as www-data, so it cannot bind port 80: it listens on 8080.
# Logs already go to stdout/stderr (symlinks of the base image).
COPY docker/prod/apache.conf /etc/apache2/sites-available/000-default.conf
RUN a2enmod headers \
    && sed -ri 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
    && sed -ri 's/^(ServerTokens|ServerSignature) .*$//' /etc/apache2/conf-available/security.conf \
    && printf 'ServerTokens Prod\nServerSignature Off\n' >> /etc/apache2/conf-available/security.conf

COPY docker/prod/crontab /etc/supercronic/crontab

# Code owned by root and read-only for the app; only var/ (cache, logs)
# belongs to www-data, as set in the build stage.
RUN rm -rf /var/www/html
COPY --from=build /var/www /var/www

USER www-data

EXPOSE 8080

HEALTHCHECK --interval=15s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS -o /dev/null http://127.0.0.1:8080/health || exit 1

CMD ["apache2-foreground"]
