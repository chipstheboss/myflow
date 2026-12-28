FROM mlocati/php-extension-installer:2 AS extensions

FROM php:8.4-fpm-alpine AS base
COPY --from=extensions /usr/bin/install-php-extensions /usr/local/bin/
RUN apk upgrade --no-cache && install-php-extensions pdo_pgsql redis pcntl opcache \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-myflow.ini
COPY docker/fpm.conf /usr/local/etc/php-fpm.d/zz-myflow.conf
WORKDIR /srv

FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

FROM node:26-alpine AS assets
WORKDIR /srv
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# Tests and code style. Never published.
FROM vendor AS test
# Measures which lines the tests run. Off unless asked, because it slows them down.
RUN install-php-extensions pcov && echo 'pcov.enabled=0' > /usr/local/etc/php/conf.d/zz-pcov.ini
RUN composer install --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
COPY --from=assets /srv/public/build ./public/build
RUN composer dump-autoload --optimize
# Only runs the tests: never published, never deployed.
# nosemgrep: dockerfile.security.missing-user.missing-user
CMD ["php", "artisan", "test"]

FROM vendor AS code
COPY . .
# Files copied from Windows can arrive read-only.
RUN chmod -R u+w storage bootstrap/cache && composer dump-autoload --no-dev --optimize && php artisan view:cache

# The official Caddy program is built with an older Go that has known flaws, so CI would refuse it.
FROM golang:1-alpine AS caddy
WORKDIR /build
COPY docker/caddy.go main.go
RUN go mod init myflow/caddy && go get github.com/caddyserver/caddy/v2@latest golang.org/x/net@latest github.com/klauspost/compress@latest \
    && go mod tidy && CGO_ENABLED=0 go build -trimpath -ldflags='-s -w' -o /caddy .

# Static files and HTTPS.
FROM caddy:2-alpine AS web
RUN apk upgrade --no-cache
COPY --from=caddy /caddy /usr/bin/caddy
COPY docker/Caddyfile /etc/caddy/Caddyfile
COPY public /srv/public
COPY --from=assets /srv/public/build /srv/public/build
# Its certificates and settings are the only things it writes.
RUN mkdir -p /data/caddy /config/caddy && chown -R 1000:1000 /data /config
USER 1000:1000

# One image for app, worker and scheduler. Last, so it is the default.
FROM base AS app
# To ask PHP a page without a web server.
RUN apk add --no-cache fcgi
COPY --chmod=755 docker/healthy.sh /usr/local/bin/healthy
COPY --from=code --chown=www-data:www-data /srv /srv
COPY --from=assets /srv/public/build ./public/build
USER www-data
