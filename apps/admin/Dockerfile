# syntax=docker/dockerfile:1
#
# Panelin (Filament) imajları ("./run up", Kubernetes). Filament'in CSS/JS dosyaları public/ içinde
# hazır gelir; ayrıca arayüz derlemesi gerekmez. İki hedef:
#   app    PHP-FPM
#   nginx  Önündeki web sunucusu: dosyaları kendisi verir, PHP isteklerini FPM'e iletir

FROM php:8.4-fpm AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql intl zip bcmath gd exif opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
# php.ini okur; "./run up:dev" 1 verir (bkz. docker-compose.yml)
ENV PHP_OPCACHE_VALIDATE_TIMESTAMPS=0
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf

WORKDIR /var/www/html

FROM base AS vendor
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

# ---- Uygulama (PHP-FPM) ----
FROM base AS app
COPY --from=vendor /var/www/html/vendor ./vendor
COPY . .
RUN mkdir -p storage/app/private storage/app/public storage/logs \
        storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache \
    && composer dump-autoload --optimize --no-dev --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache database

USER www-data

EXPOSE 9000

HEALTHCHECK --interval=10s --timeout=5s --start-period=20s \
    CMD php -r "exit(@fsockopen('127.0.0.1', 9000) ? 0 : 1);"

# Panelin kendi sqlite veritabanı (yöneticiler, oturumlar) açılışta güncellenir
CMD ["sh", "-c", "php artisan migrate --force --no-interaction && exec php-fpm"]

# ---- Web sunucusu (nginx) ----
FROM nginx:1.28-alpine AS nginx
COPY --from=app /var/www/html/public /var/www/html/public
COPY docker/nginx.conf.template /etc/nginx/templates/default.conf.template
ENV PHP_FPM_ADDR=127.0.0.1:9000

HEALTHCHECK --interval=10s --timeout=5s --start-period=20s \
    CMD wget -qO /dev/null http://127.0.0.1/up || exit 1
