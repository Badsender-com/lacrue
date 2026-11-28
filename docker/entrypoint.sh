#!/bin/sh
# Prépare l'application avant de lancer la commande du service.
# Seul le service « app » prépare (LACRUE_PREPARE=1) ; les autres attendent qu'il soit prêt.
set -e
cd /var/www/html

if [ "${LACRUE_PREPARE:-0}" = "1" ]; then
    as_app() { if [ "$(id -u)" = "0" ]; then su -s /bin/sh www-data -c "$*"; else sh -c "$*"; fi; }

    [ -f vendor/autoload.php ] || as_app "composer install --no-interaction --prefer-dist --no-progress"
    [ -f .env ] || as_app "cp .env.example .env"
    grep -q '^APP_KEY=base64:' .env || as_app "php artisan key:generate --force"

    if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ] && [ -n "${DB_DATABASE:-}" ] && [ ! -f "$DB_DATABASE" ]; then
        as_app "touch '$DB_DATABASE'"
    fi
    as_app "php artisan migrate --force"
fi

exec "$@"
