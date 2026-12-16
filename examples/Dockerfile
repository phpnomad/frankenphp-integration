# Runs a PHPNomad service in FrankenPHP worker mode.
# Build from the service's root folder:
#   docker build -f Dockerfile -t my-service .
# The service keeps its entry file at public/worker.php (see examples/worker.php).

FROM dunglas/frankenphp:1-php8.2-bookworm

# Add the extensions your service needs. opcache ships with the image.
RUN install-php-extensions mysqli pdo_mysql pcntl zip

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY php.ini $PHP_INI_DIR/conf.d/zz-app.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative

COPY Caddyfile /etc/frankenphp/Caddyfile

ENV PORT=8080 \
    NUM_THREADS=8 \
    MAX_REQUESTS=500

EXPOSE 8080

CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
