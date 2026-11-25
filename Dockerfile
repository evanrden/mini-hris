# Mini HRIS as one container: Node builds the CSS and JS, Composer installs PHP, FrankenPHP
# serves it. Works on any Docker host (Render, Fly, Railway, a VPS).
#
#   docker build -t mini-hris .
#   docker run -p 8080:8080 --env-file .env mini-hris

# ---- 1. CSS and JS -----------------------------------------------------------------------
FROM node:24-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
# Tailwind scans the Blade files, so the whole project is needed, not only resources/.
COPY . .
RUN npm run build

# ---- 2. PHP ------------------------------------------------------------------------------
FROM dunglas/frankenphp:php8.4 AS app

# pdo_pgsql: PostgreSQL. zip + xmlwriter: the Excel and Coretax files. gd: images in the PDF.
RUN install-php-extensions pdo_pgsql zip intl gd opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Dependencies first, so a code change doesn't reinstall them.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
COPY --from=assets /app/public/build public/build
RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi \
    && chmod -R ug+w storage bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

# The default Caddyfile of this image serves /app/public with php_server; SERVER_NAME tells it
# which address to listen on (set from $PORT in the entrypoint).
ENV PORT=8080 SERVER_NAME=:8080
EXPOSE 8080
ENTRYPOINT ["entrypoint"]
