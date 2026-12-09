# syntax=docker/dockerfile:1
#
# Sitenin imajları ("./run up", Kubernetes). İki hedef:
#   app    PHP-FPM. Aynı imaj site (FPM), Reverb, kuyruk, dönüştürme olayları ve zamanlanmış
#          görevler için ayrı konteynerlerde çalışır (bkz. docker-compose.yml).
#   nginx  Önündeki web sunucusu: derlenmiş dosyaları kendisi verir, PHP isteklerini FPM'e iletir.

FROM php:8.4-fpm AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql intl zip pcntl bcmath gd exif opcache sockets
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
# php.ini okur; "./run up:dev" 1 verir (bkz. docker-compose.yml)
ENV PHP_OPCACHE_VALIDATE_TIMESTAMPS=0
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf

WORKDIR /var/www/html

# ---- PHP bağımlılıkları (yalnızca composer dosyaları değişince yeniden kurulur) ----
FROM base AS vendor
# up:dev 1 verir: Debugbar gibi geliştirme paketleri de kurulur
ARG COMPOSER_DEV=0
COPY composer.json composer.lock ./
RUN composer install $([ "$COMPOSER_DEV" = 1 ] || echo --no-dev) --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

# ---- Arayüz derlemesi ----
FROM node:24-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
COPY --from=vendor /var/www/html/vendor ./vendor
# VITE_* değerleri (Reverb anahtarı vb.) derlemeye gömülür; .env imaja girmez, yalnızca bu adımda okunur.
# Secret'ın içeriği Docker'ın önbellek anahtarına girmez: .env'in özeti verilir ki .env değişince
# derleme önbellekten gelmesin (run.sh hesaplar)
ARG WEB_ENV_HASH=
RUN --mount=type=secret,id=web_env,target=/app/.env npm run build

# ---- Uygulama (PHP-FPM) ----
FROM base AS app
ARG COMPOSER_DEV=0
COPY --from=vendor /var/www/html/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build
RUN mkdir -p storage/app/private storage/app/public storage/logs \
        storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache \
    && composer dump-autoload --optimize $([ "$COMPOSER_DEV" = 1 ] || echo --no-dev) --no-interaction \
    && php artisan storage:link \
    && chown -R www-data:www-data storage bootstrap/cache

# FPM ve artisan komutları root olmadan çalışır; loglar ve önbellek dosyaları hep aynı kullanıcıya ait olur
USER www-data

EXPOSE 9000 8080

# FPM 9000'de bağlantı kabul ediyor mu (HTTP kontrolü nginx konteynerinde)
HEALTHCHECK --interval=10s --timeout=5s --start-period=20s \
    CMD php -r "exit(@fsockopen('127.0.0.1', 9000) ? 0 : 1);"

CMD ["php-fpm"]

# ---- Web sunucusu (nginx) ----
FROM nginx:1.28-alpine AS nginx
# public/ (derlenmiş dosyalar ve storage bağlantısı dahil) uygulama imajıyla aynı
COPY --from=app /var/www/html/public /var/www/html/public
# Başlarken PHP_FPM_ADDR değeri yerleştirilir (nginx imajının şablon desteği)
COPY docker/nginx.conf.template /etc/nginx/templates/default.conf.template
ENV PHP_FPM_ADDR=127.0.0.1:9000

HEALTHCHECK --interval=10s --timeout=5s --start-period=20s \
    CMD wget -qO /dev/null http://127.0.0.1/up || exit 1
