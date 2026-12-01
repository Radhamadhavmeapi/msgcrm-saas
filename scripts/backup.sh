#!/usr/bin/env bash
# Nightly backup for msgsaas (PLAN §2): DB dump (includes the WhatsApp session store, wa_sessions),
# uploaded files (storage/app) and .env, into $BACKUP_DIR (700). Keeps $KEEP_DAYS days.
# Usage: scripts/backup.sh [label]     (cron runs it nightly; deploy.sh runs it with label "predeploy")
set -euo pipefail
umask 077
APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
BACKUP_DIR="${BACKUP_DIR:-$HOME/backups}"
KEEP_DAYS="${KEEP_DAYS:-14}"
LABEL="${1:-nightly}"
env_get() { grep -E "^$1=" "$APP_DIR/.env" | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
DB="$(env_get DB_DATABASE)"
STAMP="$(date +%Y%m%d-%H%M%S)"
OUT="$BACKUP_DIR/$LABEL/$STAMP"
mkdir -p "$OUT"; chmod 700 "$BACKUP_DIR" "$BACKUP_DIR/$LABEL"

# Credentials come from ~/.my.cnf (chmod 600), never from the command line.
nice -n 19 mysqldump --single-transaction --routines --triggers --no-tablespaces "$DB" | gzip > "$OUT/db-$DB.sql.gz.part"
zcat "$OUT/db-$DB.sql.gz.part" | tail -n 1 | grep -q '^-- Dump completed' || { echo "$(date -Is) backup FAILED: incomplete dump" >&2; rm -rf "$OUT"; exit 1; }
mv "$OUT/db-$DB.sql.gz.part" "$OUT/db-$DB.sql.gz"

tar -czf "$OUT/storage-app.tar.gz" -C "$APP_DIR/storage" app
cp "$APP_DIR/.env" "$OUT/env"
# The engine's auth-state key: without it archived WhatsApp sessions cannot be decrypted.
[ -f "$APP_DIR/engine/.env" ] && cp "$APP_DIR/engine/.env" "$OUT/engine.env"
[ -d "$HOME/engine/storage" ] && tar -czf "$OUT/engine-storage.tar.gz" -C "$HOME/engine" storage
(cd "$OUT" && sha256sum * > SHA256SUMS)

find "$BACKUP_DIR/$LABEL" -mindepth 1 -maxdepth 1 -type d -mtime +"$KEEP_DAYS" -exec rm -rf {} +
echo "$(date -Is) backup ok $OUT $(du -sh "$OUT" | cut -f1)"
