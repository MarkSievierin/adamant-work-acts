# syntax=docker/dockerfile:1

# One image serves both the API (Symfony on FrankenPHP) and the built React app.

FROM node:26-alpine AS frontend
WORKDIR /app
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
RUN npm test && npm run build

FROM dunglas/frankenphp:1-php8.5-alpine AS php-base
WORKDIR /app
RUN install-php-extensions @composer bcmath intl mbstring opcache pdo_pgsql
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY docker/Caddyfile /etc/frankenphp/Caddyfile

# Tests and static analysis: includes dev dependencies.
FROM php-base AS test
ENV APP_ENV=test
COPY backend/composer.json backend/composer.lock backend/symfony.lock ./
RUN composer install --no-scripts --no-autoloader --no-progress
COPY backend/ ./
RUN composer dump-autoload
CMD ["sh", "bin/run-tests.sh"]

FROM php-base AS app
ENV APP_ENV=prod APP_DEBUG=0
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY backend/composer.json backend/composer.lock backend/symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-progress
COPY backend/ ./
RUN composer dump-autoload --no-dev --classmap-authoritative
COPY --from=frontend /app/dist /srv/frontend
COPY docker/entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod +x /usr/local/bin/app-entrypoint
EXPOSE 8080
HEALTHCHECK --interval=5s --timeout=3s --start-period=30s --retries=10 \
    CMD wget -qO- http://127.0.0.1:8080/api/health || exit 1
ENTRYPOINT ["app-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
