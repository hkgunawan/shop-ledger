#!/bin/sh
# Starts a demo container: its own app key, the demo data moved forward to
# today, then the web server. The data lives inside the container, so every
# start (Render starts one after the free plan's 15-minute sleep) begins again
# from the data seeded when the image was built.
set -e

cd /app

if [ -z "${APP_KEY:-}" ]; then
    APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
    export APP_KEY
fi

# Render tells the container its own address.
if [ -z "${APP_URL:-}" ] && [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
    APP_URL="$RENDER_EXTERNAL_URL"
    export APP_URL
fi

# Routes are cached here, not in the image: Livewire's addresses include a hash
# of the app key, and the key above is new for each container.
php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan demo:refresh --no-interaction

exec frankenphp run --config /etc/frankenphp/Caddyfile
