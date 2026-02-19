#!/usr/bin/env sh
set -eu

cd /var/www/html

if [ ! -f ".env" ]; then
  cp .env.example .env
fi

if [ ! -d "vendor" ]; then
  composer install
fi

php artisan key:generate --force
php artisan jwt:secret --force
php artisan migrate --force
php artisan db:seed --force

php artisan serve --host=0.0.0.0 --port=8000
