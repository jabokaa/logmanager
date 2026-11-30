#!/bin/sh
set -e

# O .env não entra na imagem (.dockerignore); as variáveis vêm do docker-compose.
# Alguns comandos (ex.: php artisan test) esperam o arquivo existir.
[ -f .env ] || cp .env.example .env

# Cria o arquivo do SQLite no volume se ainda não existir.
mkdir -p "$(dirname "$DB_DATABASE")"
touch "$DB_DATABASE"

php artisan package:discover --ansi
php artisan migrate --force

exec "$@"
