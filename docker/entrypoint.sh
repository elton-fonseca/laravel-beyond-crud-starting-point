#!/bin/sh
set -eu

cd /var/www/html

[ -f .env ] || cp .env.example .env
[ -f database/database.sqlite ] || touch database/database.sqlite

chown -R www-data:www-data storage bootstrap/cache database .env

run_as_app() {
    setpriv --reuid=www-data --regid=www-data --init-groups "$@"
}

# Bind mounts preserve source, database and the encryption key across rebuilds.
if [ ! -f vendor/autoload.php ]; then
    run_as_app composer install --no-interaction --prefer-dist
fi

if [ -z "${APP_KEY:-}" ] && ! grep -Eq '^APP_KEY=.+$' .env; then
    run_as_app php artisan key:generate --no-interaction --force
fi

run_as_app php artisan migrate --force --no-interaction

if [ ! -f public/build/manifest.json ]; then
    [ -d node_modules ] || run_as_app npm ci
    run_as_app npm run build
fi

exec apache2-foreground
