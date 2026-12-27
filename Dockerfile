# Bridgeway CMS: one image used by the web server, queue worker and scheduler.
FROM dunglas/frankenphp:1-php8.3-bookworm AS base
RUN install-php-extensions pdo_pgsql gd zip bcmath intl exif pcntl opcache \
 # The server listens on a high port, so it needs no special privileges.
 && setcap -r /usr/local/bin/frankenphp
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
ENV COMPOSER_ALLOW_SUPERUSER=1

FROM base AS test
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --no-scripts --prefer-dist
COPY . .
RUN composer dump-autoload --no-interaction
CMD ["php", "-d", "memory_limit=1G", "artisan", "test"]

FROM base AS app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --prefer-dist
COPY . .
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-bridgeway.ini
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
RUN composer dump-autoload --no-dev --optimize --no-interaction \
 && rm -rf tests \
 && mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
 && ln -s ../storage/app/public public/storage \
 && chown -R www-data:www-data storage bootstrap/cache /data /config
USER www-data
EXPOSE 8202
ENTRYPOINT ["sh", "/app/docker/entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
