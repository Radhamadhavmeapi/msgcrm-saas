#!/usr/bin/env bash
# Dump the WhatsApp auth-state tables (wa_sessions, wa_session_keys) before the engine restarts.
# Rows are encrypted; restoring them also needs ENGINE_AUTH_KEY from engine/.env (kept alongside).
set -euo pipefail
umask 077
APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
DIR="${BACKUP_DIR:-$HOME/backups}/sessions"
DB="$(grep -E '^DB_DATABASE=' "$APP_DIR/.env" | tail -1 | cut -d= -f2-)"
STAMP="$(date +%Y%m%d-%H%M%S)"
mkdir -p "$DIR" && chmod 700 "$DIR"

nice -n 19 mysqldump --single-transaction --no-tablespaces "$DB" wa_sessions wa_session_keys | gzip > "$DIR/sessions-$STAMP.sql.gz.part"
zcat "$DIR/sessions-$STAMP.sql.gz.part" | tail -n 1 | grep -q '^-- Dump completed' || { echo "session backup FAILED" >&2; rm -f "$DIR/sessions-$STAMP.sql.gz.part"; exit 1; }
mv "$DIR/sessions-$STAMP.sql.gz.part" "$DIR/sessions-$STAMP.sql.gz"
[ -f "$APP_DIR/engine/.env" ] && cp "$APP_DIR/engine/.env" "$DIR/engine-$STAMP.env"

find "$DIR" -maxdepth 1 -type f -mtime +14 -delete
echo "$(date -Is) session backup ok sessions-$STAMP.sql.gz"
