#!/usr/bin/env bash
# Dumps the MySQL database to backups/<db>-<timestamp>.sql.gz
# Usage: ./backup-db.sh   (run from the project root, Docker must be up)
set -euo pipefail
cd "$(dirname "$0")"

mkdir -p backups
STAMP="$(date +%Y%m%d-%H%M%S)"
DB="$(grep -E '^DB_DATABASE=' backend/.env | cut -d= -f2)"

docker compose --env-file backend/.env exec -T mysql \
  sh -c 'exec mysqldump --single-transaction --no-tablespaces -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' \
  | gzip > "backups/${DB}-${STAMP}.sql.gz"

echo "Wrote backups/${DB}-${STAMP}.sql.gz"
