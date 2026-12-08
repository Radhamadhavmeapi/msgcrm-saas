#!/usr/bin/env bash
# Deploy msgsaas (login.msgcrm.in / loginapi.msgcrm.in). Run as the "msgsaas" user, from anywhere:
#   ~/app/scripts/deploy.sh            deploy origin/main
#   ~/app/scripts/deploy.sh <ref>      deploy a branch, tag or commit
#   SKIP_BACKUP=1 ~/app/scripts/deploy.sh   skip the pre-deploy backup (not recommended)
#   NO_FETCH=1 ~/app/scripts/deploy.sh      deploy the local checkout as-is (no git fetch/pull)
#   SKIP_CHECKS=1 ~/app/scripts/deploy.sh   skip the pre-deploy gate (emergencies only)
#
# Steps: lock -> pre-deploy gate (tests + Playwright smoke in ~/dev at the target commit) -> pre-deploy backup (DB + session store) -> git -> composer -> npm build -> engine build ->
#        migrate -> cache -> reload FPM pool "msgsaas" -> session backup -> restart engine/Horizon/Reverb -> health checks.
# Needs no sudo: the FPM master, Horizon and Reverb all run as msgsaas.
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
REF="${1:-main}"
PHP="${PHP_BIN:-/www/server/php/83/bin/php}"
NODE_DIR="${NODE_DIR:-/www/server/nvm/versions/node/v24.18.0/bin}"
FPM_PID="${FPM_PID_FILE:-$HOME/run/php-fpm.pid}"
HEALTH_URL="${HEALTH_URL:-}"
export PATH="$HOME/bin:$HOME/.local/bin:$(dirname "$PHP"):$NODE_DIR:$PATH"

cd "$APP_DIR"
log() { printf '\033[1;32m==>\033[0m %s\n' "$*"; }
fail() {
    printf '\033[1;31mxx\033[0m %s\n' "$*" >&2
    # The Command centre shows a failed deploy until the next successful one.
    [ -d "${APP_DIR:-}/storage/app" ] && printf '{"at":"%s","reason":"%s"}\n' "$(date -Iseconds)" "$(printf '%s' "$*" | tr -d '"\\' | cut -c1-200)" > "$APP_DIR/storage/app/deploy-failed.json" 2>/dev/null
    exit 1
}

[ "$(id -un)" = "msgsaas" ] || fail "run as msgsaas (sudo -u msgsaas -H $0)"
[ -f .env ] || fail ".env missing in $APP_DIR (see docs/SERVER_SETUP.md)"

exec 9>"$HOME/run/deploy.lock"
flock -n 9 || fail "another deploy is running"

START=$(date +%s)
PREV=$(git rev-parse --short HEAD)

# Gate: the commit about to go live must pass tests + the UI smoke test in the dev checkout.
if [ "${NO_FETCH:-0}" = "1" ]; then
    TARGET=$(git rev-parse HEAD)
else
    git fetch --quiet origin
    TARGET=$(git rev-parse --verify --quiet "origin/$REF^{commit}" || git rev-parse "$REF^{commit}")
fi
if [ "${SKIP_CHECKS:-0}" = "1" ]; then
    log "SKIP_CHECKS=1: pre-deploy gate skipped"
else
    log "Pre-deploy gate for ${TARGET:0:7} (tests + smoke test in ~/dev)"
    PHP_BIN="$PHP" "${DEV_DIR:-$HOME/dev}/scripts/predeploy-check.sh" "$TARGET" || fail "pre-deploy gate failed; nothing was changed on live"
fi

if [ "${SKIP_BACKUP:-0}" != "1" ]; then
    log "Pre-deploy backup (database incl. WhatsApp session store, uploads, .env)"
    BACKUP_DIR="$HOME/backups" KEEP_DAYS=14 scripts/backup.sh predeploy
fi

log "Updating code to $REF"
[ -z "$(git status --porcelain --untracked-files=no)" ] || fail "working tree has local changes; commit or stash them first"
if [ "${NO_FETCH:-0}" = "1" ]; then
    log "NO_FETCH=1: deploying the local checkout"
else
    git fetch --quiet origin
    if git show-ref --verify --quiet "refs/remotes/origin/$REF"; then
        git checkout --quiet "$REF" 2>/dev/null || git checkout --quiet -b "$REF" "origin/$REF"
        git merge --ff-only --quiet "origin/$REF"
    else
        git checkout --quiet "$REF"
    fi
fi
NEW=$(git rev-parse --short HEAD)
log "Code: $PREV -> $NEW"

log "Composer (production)"
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress --quiet

# Builds are the memory peak of a deploy and the server has no swap: if memory runs out, the
# kernel should kill a build (the deploy stops) rather than MariaDB (oom_score_adj is inherited).
log "Frontend build"
(echo 900 > /proc/self/oom_score_adj 2>/dev/null || true
 npm ci --no-audit --no-fund --loglevel=error
 npm run build --silent >/dev/null)

log "Engine build"
(echo 900 > /proc/self/oom_score_adj 2>/dev/null || true
 npm ci --prefix engine --no-audit --no-fund --loglevel=error
 npm run --prefix engine build --silent)

log "Migrations"
"$PHP" artisan migrate --force

log "Caches"
"$PHP" artisan storage:link --quiet 2>/dev/null || true
"$PHP" artisan optimize:clear --quiet
(umask 027 && "$PHP" artisan optimize --quiet)   # config cache holds every secret: not world-readable

log "Locking down secrets for other users on this server (config cache, private uploads, logs)"
lockdown_permissions() {
    # nginx (user www) only needs public/ and storage/app/public (served through the public/storage link).
    chmod 750 bootstrap/cache
    find bootstrap/cache -type f -exec chmod 640 {} +
    chmod 751 storage storage/app
    for d in storage/app/*/ storage/framework storage/logs; do
        [ "$d" = "storage/app/public/" ] || chmod -R o-rwx "$d"
    done
    chmod 600 .env engine/.env 2>/dev/null || true
    # Public uploads must stay readable by nginx even when created under a restrictive umask.
    find storage/app/public -mindepth 1 -type d -exec chmod 755 {} + 2>/dev/null || true
    find storage/app/public -type f -exec chmod 644 {} + 2>/dev/null || true
}
lockdown_permissions

log "Reloading PHP-FPM pool msgsaas"
if [ -s "$FPM_PID" ] && kill -0 "$(cat "$FPM_PID")" 2>/dev/null; then
    kill -USR2 "$(cat "$FPM_PID")"   # graceful: finishes running requests, clears OPcache
else
    fail "FPM master not running (systemctl status msgsaas-php-fpm)"
fi

log "Backing up WhatsApp auth state before the engine restarts"
BACKUP_DIR="$HOME/backups" scripts/backup-sessions.sh

log "Restarting engine, Horizon and Reverb"
# Planned restart: reconnects in this window are not counted as drops / downtime (app/Support/Platform/DeployWindows.php).
"$PHP" artisan deploy:window start --commit="$NEW" --quiet 2>/dev/null || true
"$PHP" artisan horizon:terminate --quiet || true   # PM2 starts a fresh Horizon when it exits
"$PHP" artisan reverb:restart --quiet || true
# Engine: graceful SIGTERM (sockets closed, sessions kept), then staggered restore on boot.
MSGSAAS_PHP="$PHP" pm2 startOrReload deploy/ecosystem.config.cjs --update-env >/dev/null
pm2 save --force >/dev/null

log "Health check"
# The engine restores sessions on boot: allow up to 60 s (every 5 s) before calling it a failure.
for i in $(seq 1 13); do
    curl -fsS -o /dev/null --max-time 5 http://127.0.0.1:8090/health && break
    [ "$i" = 13 ] && fail "engine health check failed after 60 s (pm2 logs msgsaas-engine)"
    sleep 5
done
"$PHP" artisan deploy:window end --quiet 2>/dev/null || true
HOST=$(grep -E '^PLATFORM_HOST=' .env | cut -d= -f2-)
URL="${HEALTH_URL:-https://$HOST/up}"
for i in 1 2 3 4 5; do
    if curl -fsS -o /dev/null --max-time 10 --resolve "$HOST:443:127.0.0.1" "$URL"; then
        printf '{"commit":"%s","at":"%s","by":"%s"}\n' "$(git rev-parse HEAD)" "$(date -Iseconds)" "${SUDO_USER:-$USER}" > storage/app/deploy.json
        rm -f storage/app/deploy-failed.json
        log "Deployed $NEW in $(( $(date +%s) - START ))s ($URL OK)"
        exit 0
    fi
    sleep 2
done
fail "health check failed for $URL (previous commit: $PREV; roll back with: scripts/deploy.sh $PREV)"
