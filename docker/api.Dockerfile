# Backend PHP 8.3 + PHP-FPM. Build dari root proyek: docker build -f docker/api.Dockerfile .
FROM composer:2 AS vendor
WORKDIR /app
COPY backend/composer.json backend/composer.lock* ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader --ignore-platform-reqs

FROM php:8.3-fpm-alpine
RUN docker-php-ext-install pdo_mysql bcmath opcache
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-laci.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-laci.conf
WORKDIR /var/www/backend
COPY backend/ ./
COPY --from=vendor /app/vendor ./vendor
RUN rm -rf tests phpunit.xml \
 && mkdir -p /var/www/storage/uploads/public/store /var/www/storage/uploads/public/products /var/www/storage/uploads/private/proofs \
 && chmod 0755 /var/www/storage/uploads /var/www/storage/uploads/public /var/www/storage/uploads/public/store /var/www/storage/uploads/public/products \
 && chown -R www-data:www-data /var/www/storage
EXPOSE 9000
HEALTHCHECK --interval=15s --timeout=5s --retries=5 CMD pgrep php-fpm >/dev/null || exit 1
