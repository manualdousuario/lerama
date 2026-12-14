#!/bin/sh
# Migrações e operador do painel, só quando o container sobe o site: em
# "docker run imagem php bin/console ..." não há por que esperar o banco.
set -e

if [ "$SERVERSIDEUP_DEFAULT_COMMAND" = "true" ]; then
    console() {
        if [ "$(id -u)" = "0" ]; then
            s6-setuidgid www-data php "${APP_BASE_DIR:-/var/www/html}/bin/console" "$@" --no-interaction
        else
            php "${APP_BASE_DIR:-/var/www/html}/bin/console" "$@" --no-interaction
        fi
    }

    attempt=0
    until console dbal:run-sql "SELECT 1" > /dev/null 2>&1; do
        attempt=$((attempt + 1))

        if [ "$attempt" -ge 30 ]; then
            echo "[lerama] banco de dados indisponível"
            console dbal:run-sql "SELECT 1"
            exit 1
        fi

        sleep 2
    done

    console doctrine:migrations:migrate --allow-no-migration

    console lerama:setup-admin \
        || echo "[lerama] admin not configured (ADMIN_PASSWORD missing or too weak)"
fi
