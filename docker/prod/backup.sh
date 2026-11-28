#!/usr/bin/env bash
# Production database backup (`make prod-backup`, docs/development/deployment.md).
# Writes backups/vocabia-<date>.sql.gz, readable only by you, and keeps the last
# BACKUP_KEEP_DAYS days (default 14). Fails loudly, so cron can tell you, if the dump
# fails or the file is damaged.
set -euo pipefail
umask 077

cd "$(dirname "$0")/../.."

keep_days="${BACKUP_KEEP_DAYS:-14}"
target="backups/vocabia-$(date +%Y%m%d-%H%M%S).sql.gz"
partial="$target.partial"

mkdir -p backups
trap 'rm -f -- "$partial"' EXIT

docker compose -f compose.prod.yaml exec -T db \
    sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB"' | gzip > "$partial"
gzip -t "$partial"
mv -- "$partial" "$target"

find backups -maxdepth 1 -name 'vocabia-*.sql.gz' -mtime +"$keep_days" -delete

ls -lh "$target"
