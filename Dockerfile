# LearnBoard production image: PHP 8.4 + FrankenPHP (Caddy) serving public/, plus the Laravel scheduler.
# Works on Railway, Render, Fly.io or any server with Docker. See DEPLOY.md.
FROM dunglas/frankenphp:1-php8.4

RUN install-php-extensions pdo_mysql zip intl bcmath opcache pcntl \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf "upload_max_filesize=50M\npost_max_size=60M\nmemory_limit=512M\nexpose_php=Off\nopcache.validate_timestamps=0\n" > "$PHP_INI_DIR/conf.d/zz-learnboard.ini"

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Dependencies first, so code changes don't reinstall them
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY . .
RUN composer dump-autoload --optimize --no-dev \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/private bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache \
 && chmod +x docker/start.sh

ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr
EXPOSE 8080
CMD ["docker/start.sh"]
