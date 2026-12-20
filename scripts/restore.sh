#!/usr/bin/env bash
# Restore database (dan opsional file unggahan). PERINGATAN: data saat ini akan DITIMPA.
# Pemakaian: ./scripts/restore.sh backups/db-XXXX.sql.gz [backups/uploads-XXXX.tar.gz]
set -euo pipefail
cd "$(dirname "$0")/.."
DB="${1:?Pemakaian: restore.sh <db.sql.gz> [uploads.tar.gz]}"
UP="${2:-}"
[ -f "$DB" ] || { echo "File tidak ditemukan: $DB" >&2; exit 1; }
read -r -p "Ini akan MENIMPA database saat ini. Ketik RESTORE untuk melanjutkan: " ans
[ "$ans" = "RESTORE" ] || { echo "Dibatalkan."; exit 1; }
gunzip -c "$DB" | docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'
if [ -n "$UP" ]; then
  [ -f "$UP" ] || { echo "File tidak ditemukan: $UP" >&2; exit 1; }
  docker compose exec -T api sh -c 'rm -rf /var/www/storage/uploads/* && tar -C /var/www/storage -xzf -' < "$UP"
fi
echo "Restore selesai."
