#!/bin/sh
set -e

# Cria o arquivo do SQLite no volume se ainda não existir.
mkdir -p "$(dirname "$DB_DATABASE")"
touch "$DB_DATABASE"

php artisan package:discover --ansi
php artisan migrate --force

exec "$@"
