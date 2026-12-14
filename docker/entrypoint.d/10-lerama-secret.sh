#!/bin/sh
# Sem APP_SECRET (nem APP_KEY, das versões 4.x), gera um e guarda em disco.
set -e

if [ -z "$APP_SECRET" ] && [ -z "$APP_KEY" ]; then
    secret_file="${APP_BASE_DIR:-/var/www/html}/storage/app/.app_secret"

    if [ ! -s "$secret_file" ]; then
        (umask 077 && php -r 'echo bin2hex(random_bytes(32));' > "$secret_file")
    fi

    if [ "$(id -u)" = "0" ]; then
        chown www-data:www-data "$secret_file"
    fi
fi
