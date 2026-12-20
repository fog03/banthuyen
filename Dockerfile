FROM node:22-bookworm-slim AS client
WORKDIR /src
COPY package.json package-lock.json ./
RUN npm ci --include=dev --no-audit --no-fund
COPY tsconfig.json vite.config.js ./
COPY public/art/ ./public/art/
COPY resources/ ./resources/
RUN npm run build

FROM php:8.3-fpm-bookworm AS server
WORKDIR /srv/naval
RUN apt-get update && apt-get install -y --no-install-recommends \
        nginx-light gettext-base unzip libpq-dev \
    && docker-php-ext-install -j2 pdo_pgsql pcntl opcache \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' 'expose_php=Off' 'opcache.validate_timestamps=0' \
        'log_errors=On' 'error_log=/proc/self/fd/2' > "$PHP_INI_DIR/conf.d/naval.ini" \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-plugins --no-interaction --prefer-dist --no-progress --no-autoloader
COPY app/ ./app/
COPY database/seeders/ ./database/seeders/
COPY database/migrations/ ./database/migrations/
COPY bootstrap/app.php bootstrap/providers.php ./bootstrap/
COPY config/ ./config/
COPY routes/ ./routes/
COPY resources/views/ ./resources/views/
COPY public/index.php public/anchor.svg ./public/
COPY --from=client /src/public/build/ ./public/build/
COPY artisan start.sh nginx.conf.template ./
RUN composer dump-autoload --no-dev --no-scripts --no-plugins --optimize \
    && composer check-platform-reqs --no-dev \
    && mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data bootstrap/cache storage \
    && sed -i 's/\r$//' start.sh nginx.conf.template \
    && printf '%s\n' '[global]' 'error_log = /tmp/naval-fpm.log' '[www]' \
       'listen = 127.0.0.1:9000' 'clear_env = no' 'catch_workers_output = yes' \
       'pm = ondemand' 'pm.max_children = 4' 'pm.process_idle_timeout = 15s' \
       'pm.max_requests = 300' > /srv/naval/fpm.conf
USER www-data
RUN PORT=10000 envsubst '$PORT' < nginx.conf.template > /tmp/check.conf \
    && nginx -e stderr -t -c /tmp/check.conf && php-fpm -y /srv/naval/fpm.conf -t
EXPOSE 10000
CMD ["/bin/bash", "/srv/naval/start.sh"]
