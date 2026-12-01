#!/bin/sh
set -e

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  php artisan migrate --force
  php artisan db:seed --class=PermissionSeeder --force || true
  php artisan db:seed --class=PlanSeeder --force || true
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache

exec "$@"
