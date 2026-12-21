#!/bin/sh
set -eu

mkdir -p \
    storage/framework/sessions \
    storage/framework/views \
    storage/framework/cache \
    storage/framework/cache/data \
    storage/framework/testing \
    storage/logs \
    bootstrap/cache \
    /data/redis

if [ "${APP_ENV:-production}" = "production" ]; then
    case "$*" in
        *octane:frankenphp*|*octane:start*|*supervisord*)
            php artisan config:cache
            php artisan route:cache
            php artisan view:cache
            php artisan event:cache
            ;;
    esac
fi

exec "$@"
