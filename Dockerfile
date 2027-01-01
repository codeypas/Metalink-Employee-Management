# The image Render runs: PHP packages, then the built CSS/JS, then a small web server (FrankenPHP).

FROM composer:2 AS packages
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts

FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
COPY --from=packages /app/vendor ./vendor
RUN npm run build

FROM dunglas/frankenphp:1-php8.4
WORKDIR /app
RUN install-php-extensions pdo_pgsql intl bcmath zip pcntl opcache \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' upload_max_filesize=20M post_max_size=25M memory_limit=128M max_execution_time=60 \
        opcache.enable_cli=1 opcache.validate_timestamps=0 opcache.file_cache=/opt/opcache > "$PHP_INI_DIR/conf.d/app.ini" \
    && mkdir -p /opt/opcache
COPY . .
COPY --from=packages /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
RUN mkdir -p bootstrap/cache storage/logs storage/app/public storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && php artisan package:discover \
    && php artisan storage:link \
    && php artisan route:cache \
    && php artisan view:cache

# Compile the PHP files now, so the small free server does not have to do it each time it wakes up.
RUN find app config routes vendor/laravel vendor/symfony vendor/nesbot vendor/monolog storage/framework/views bootstrap/cache -name '*.php' -not -path '*/stubs/*' -not -path '*/[Tt]ests/*' -print0 \
    | xargs -0 -n 400 php -r 'foreach (array_slice($argv, 1) as $file) { @opcache_compile_file($file); }' >/dev/null 2>&1 || true

# The web server asks for permission to use low port numbers. Render blocks that and refuses to start it.
# The app uses port 10000, so the permission is not needed.
RUN setcap -r /usr/local/bin/frankenphp

CMD ["sh", "render-start.sh"]
