# The public demo of Shop Ledger: the app in demo mode (DEMO_MODE=true) with
# made-up data. The data is seeded and saved (php artisan demo:snapshot) when
# the image is built, each container start moves it forward to today
# (php artisan demo:refresh), and every 30 minutes the next visit puts it back
# to the saved copy, so what one visitor types never stays long. render.yaml runs
# it on Render's free plan; .github/workflows/demo.yml builds it, starts it and
# signs in on every push. A real shop doesn't need Docker: use `composer setup`.

FROM dunglas/frankenphp:1.14-php8.4-trixie AS base
RUN install-php-extensions bcmath opcache zip
WORKDIR /app

# PHP packages without the dev tools, then the app's own code.
FROM base AS app
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts

# CSS and JavaScript. Flux's stylesheet comes from vendor/, so it needs the app stage.
# Debian, not Alpine: the build tools' native parts are tested on glibc in CI.
FROM node:22-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY --from=app /app ./
RUN npm run build

FROM base AS demo
ENV APP_NAME="Shop Ledger" \
    APP_ENV=production \
    APP_DEBUG=false \
    DEMO_MODE=true \
    TRUSTED_PROXIES=* \
    LOG_CHANNEL=stderr \
    QUEUE_CONNECTION=sync \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/app/database/database.sqlite

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-demo.ini"
COPY docker/Caddyfile /etc/frankenphp/Caddyfile

COPY --from=app /app ./
COPY --from=assets /app/public/build ./public/build

# Seed the demo data once, here, and save a copy for the resets. Booting the app
# needs a key, so a throwaway one is used; each container makes its own when it
# starts, and caches its config and routes with it (docker/start.sh).
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && export APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" \
 && php artisan package:discover \
 && touch database/database.sqlite \
 && php artisan migrate --force \
 && php artisan db:seed --class=DemoSeeder --force \
 && php artisan demo:snapshot \
 && php artisan view:cache \
 && php artisan event:cache

# Run as a plain user that can write only what the app writes.
RUN useradd --create-home --shell /usr/sbin/nologin demo \
 && mkdir -p /data/caddy /config/caddy \
 && chown -R demo:demo storage bootstrap/cache database /data/caddy /config/caddy
USER demo

EXPOSE 10000
CMD ["sh", "/app/docker/start.sh"]
