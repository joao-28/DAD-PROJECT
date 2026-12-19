#!/bin/sh
set -e

DB_PATH="${DB_DATABASE:-/var/www/html/database/database.sqlite}"

mkdir -p "$(dirname "$DB_PATH")"
if [ ! -f "$DB_PATH" ]; then
    touch "$DB_PATH"
fi

# Uploads live on the persistent volume alongside the SQLite database.
export PUBLIC_STORAGE_PATH="${PUBLIC_STORAGE_PATH:-/data/storage}"
mkdir -p "$PUBLIC_STORAGE_PATH"

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

# Seed only once per database volume. Delete the marker to force a reseed.
if [ "${RUN_SEED:-false}" = "true" ] && [ ! -f "$(dirname "$DB_PATH")/.seeded" ]; then
    php artisan db:seed --force --no-interaction
    touch "$(dirname "$DB_PATH")/.seeded"
fi

exec "$@"
