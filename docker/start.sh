#!/bin/sh
# Start LearnBoard: prepare storage (it may be an empty volume), migrate, cache config, run the scheduler and the web server.
set -e
cd /app

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/private storage/app/public bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

if [ -z "$APP_KEY" ]; then
  echo "APP_KEY is not set. Generate one with: php artisan key:generate --show" >&2
  exit 1
fi

php artisan storage:link --force >/dev/null 2>&1 || true
php artisan migrate --force
php artisan db:seed --class=Database\\Seeders\\ProductionSeeder --force
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Scheduled announcements, reminders and automations (Laravel scheduler), in the background
php artisan schedule:work >/dev/null 2>&1 &

# Web server on the port the host gives us (Railway and Render set PORT)
export SERVER_NAME=":${PORT:-8080}"
exec frankenphp run --config /app/docker/Caddyfile --adapter caddyfile
