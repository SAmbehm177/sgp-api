#!/bin/sh
set -e

php artisan config:clear
php artisan migrate --force

# Données initiales : seulement au premier déploiement (SEED_ON_BOOT=true), puis remettre à false
if [ "$SEED_ON_BOOT" = "true" ]; then
  php artisan db:seed --force
fi

# Caches de production : évitent de relire config, routes et événements à chaque requête
php artisan config:cache || true
php artisan route:cache || true
php artisan event:cache || true

exec php artisan serve --host=0.0.0.0 --port="${PORT:-10000}" --no-reload
