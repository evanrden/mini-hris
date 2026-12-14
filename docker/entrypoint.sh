#!/bin/sh
# Start the container: cache the config, bring the database up to date, then serve.
# Anything that fails here stops the container, so a broken deploy is visible at once.
set -e

# A demo without a database server: SQLite in a file that starts empty on every boot,
# so the demo company is seeded fresh each time the container starts.
if [ "$DB_CONNECTION" = "sqlite" ]; then
    : "${DB_DATABASE:=/app/storage/database.sqlite}"
    export DB_DATABASE
    touch "$DB_DATABASE"
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache

php artisan migrate --force

# A public demo seeds itself the first time (the seeder refuses when the data is already there).
if [ "$HRIS_DEMO" = "true" ]; then
    php artisan db:seed --force
fi

# Annual leave on each work anniversary, and the nightly demo reset. One process, no cron.
php artisan schedule:work &

# Plain HTTP on the port the platform gives us; the platform's proxy handles TLS.
export SERVER_NAME=":${PORT:-8080}"
exec frankenphp run --config /etc/caddy/Caddyfile
