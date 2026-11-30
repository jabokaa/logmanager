FROM php:8.4-cli

# pdo_sqlite já vem na imagem oficial; git/unzip são usados pelo Composer.
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip sqlite3 \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Instala as dependências primeiro para aproveitar o cache das camadas.
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts --no-autoloader

COPY . .
RUN composer dump-autoload --optimize \
    && chmod +x docker/entrypoint.sh

EXPOSE 8000

ENTRYPOINT ["docker/entrypoint.sh"]
# --no-reload: sem ele, com um .env presente, o serve não repassa as variáveis
# do docker-compose (DB_DATABASE etc.) para o servidor.
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload"]
