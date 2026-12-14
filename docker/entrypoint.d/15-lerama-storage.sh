#!/bin/sh
set -e

base="${APP_BASE_DIR:-/var/www/html}"

mkdir -p "$base/storage/app/public/thumbnails" "$base/var"

if [ "$(id -u)" = "0" ]; then
    chown -R www-data:www-data "$base/storage" "$base/var"
fi
