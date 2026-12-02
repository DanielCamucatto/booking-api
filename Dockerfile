# syntax=docker/dockerfile:1
# FrankenPHP: PHP 8.5 embedded in the Caddy web server, one process, no FPM/nginx pair.
ARG FRANKENPHP_IMAGE=dunglas/frankenphp:1.14-php8.5-alpine

FROM ${FRANKENPHP_IMAGE} AS base
RUN install-php-extensions pdo_pgsql intl pcntl opcache zip
WORKDIR /app

# Development and CI: Composer, coverage driver, the code mounted or copied.
FROM base AS dev
RUN install-php-extensions pcov
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_HOME=/tmp/composer

FROM dev AS vendor
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative

# Production: no Composer, no dev dependencies, non-root, OPcache without timestamp checks.
FROM base AS prod
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr SERVER_NAME=:8080
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf 'opcache.validate_timestamps=0\nopcache.enable_cli=1\nexpose_php=0\n' > "$PHP_INI_DIR/conf.d/zz-app.ini" \
 && apk upgrade --no-cache \
 && adduser -D -H -u 10001 -s /sbin/nologin app \
 && setcap -r /usr/local/bin/frankenphp \
 && chown -R app /config/caddy /data/caddy
COPY --from=vendor --chown=app /app /app
RUN rm -rf tests docs .github && chown -R app storage bootstrap/cache
USER app
EXPOSE 8080
HEALTHCHECK --interval=10s --timeout=3s CMD ["php", "-r", "exit(@file_get_contents('http://127.0.0.1:8080/up') === false ? 1 : 0);"]
CMD ["frankenphp", "php-server", "--root", "public/", "--listen", ":8080"]
