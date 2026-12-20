#!/usr/bin/env bash
# Backup database + file unggahan. Pemakaian: ./scripts/backup.sh   (hasil di folder backups/)
set -euo pipefail
cd "$(dirname "$0")/.."
STAMP=$(date +%Y%m%d-%H%M%S)
mkdir -p backups
docker compose exec -T db sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines --triggers --no-tablespaces "$MYSQL_DATABASE"' \
  | gzip > "backups/db-${STAMP}.sql.gz"
docker compose exec -T api tar -C /var/www/storage -czf - uploads > "backups/uploads-${STAMP}.tar.gz"
echo "Backup selesai: backups/db-${STAMP}.sql.gz dan backups/uploads-${STAMP}.tar.gz"
