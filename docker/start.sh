#!/bin/sh
set -eu

if [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
    export APP_URL="${APP_URL:-$RENDER_EXTERNAL_URL}"
fi

if [ -n "${DB_URL:-}" ]; then
    # A Render Postgres URL keeps records across web-service restarts and deploys.
    export DB_CONNECTION="${DB_CONNECTION:-pgsql}"
    export DB_SSLMODE="${DB_SSLMODE:-require}"
else
    # SQLite is convenient for local container runs, but Render's free filesystem
    # is ephemeral. Use Postgres (DB_URL) for any deployed instance that must keep data.
    mkdir -p database
    touch database/database.sqlite
    # These reset switches apply only to the local SQLite fallback.
    if [ "${RESET_RENDER_DATABASE_FORCE:-false}" = "true" ]; then
        rm -f database/database.sqlite database/.render-reset-complete
    fi
    if [ "${RESET_RENDER_DATABASE:-false}" = "true" ] && [ ! -f database/.render-reset-complete ]; then
        rm -f database/database.sqlite
        touch database/database.sqlite database/.render-reset-complete
    fi
    chown -R www-data:www-data database
    chmod 775 database
    chmod 664 database/database.sqlite
    export DB_CONNECTION=sqlite
    export DB_DATABASE="$(pwd)/database/database.sqlite"
fi

php artisan config:clear
php artisan migrate --force
php artisan db:seed --force
if [ "${DEMO_DATA_ENABLED:-false}" = "true" ] || echo "${APP_URL:-}" | grep -q "onrender.com"; then
    # Render's showcase environment is identified by its public URL. The
    # scenario is idempotent and is never enabled by a local APP_URL.
    DEMO_DATA_ENABLED=true php artisan demo:populate --no-interaction
fi
php artisan storage:link --force

exec apache2-foreground
