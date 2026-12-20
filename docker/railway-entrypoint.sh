#!/bin/sh
set -eu

: "${APP_KEY:?APP_KEY wajib diisi di Railway Variables}"
: "${DB_HOST:?DB_HOST wajib diisi di Railway Variables}"
: "${DB_NAME:?DB_NAME wajib diisi di Railway Variables}"
: "${DB_USER:?DB_USER wajib diisi di Railway Variables}"
: "${DB_PASS:?DB_PASS wajib diisi di Railway Variables}"

export APP_ENV="${APP_ENV:-production}"
export UPLOAD_DIR="${UPLOAD_DIR:-/var/www/storage/uploads}"

# Railway memasang volume sebagai root. PHP-FPM (www-data) perlu menulis upload dan sesi.
mkdir -p "$UPLOAD_DIR/public" "$UPLOAD_DIR/private" /var/www/storage/sessions
chown www-data:www-data "$UPLOAD_DIR" "$UPLOAD_DIR/public" "$UPLOAD_DIR/private" /var/www/storage/sessions
chmod 0755 "$UPLOAD_DIR" "$UPLOAD_DIR/public"
chmod 0750 "$UPLOAD_DIR/private" /var/www/storage/sessions

cd /var/www/backend
php bin/migrate.php
php bin/fix-upload-permissions.php

exec /usr/bin/supervisord -c /etc/supervisord.conf
