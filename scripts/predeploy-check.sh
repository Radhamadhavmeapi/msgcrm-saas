#!/usr/bin/env bash
# Gate run by deploy.sh before anything on live changes:
#   PHP tests, engine tests, frontend build and the Playwright smoke test (every route as customer,
#   reseller and admin; fails on console errors or blank pages) in the DEV checkout, which must be
#   at exactly the commit being deployed. The smoke test drives the dev server (127.0.0.1:8098,
#   dev database), never the live site.
#
#   scripts/predeploy-check.sh <commit>
#   Skip (emergencies only): SKIP_CHECKS=1 scripts/deploy.sh
set -euo pipefail

TARGET="${1:?usage: predeploy-check.sh <commit>}"
DEV_DIR="${DEV_DIR:-$HOME/dev}"
PHP="${PHP_BIN:-/www/server/php/83/bin/php}"
SMOKE_BASE="${SMOKE_BASE:-http://127.0.0.1:8098}"
log() { printf '\033[1;34m-->\033[0m %s\n' "$*"; }
fail() { printf '\033[1;31mxx\033[0m pre-deploy check: %s\n' "$*" >&2; exit 1; }

cd "$DEV_DIR"
# Tests, builds and Chromium are memory-hungry and this server has no swap: if memory runs out, let
# the kernel kill this gate (it just fails) rather than MariaDB or the live app. Children inherit it.
echo 900 > /proc/self/oom_score_adj 2>/dev/null || true

# Never leave Chromium / node / php test processes behind (they pile up and load the box). Everything
# this gate starts inherits MSGSAAS_GATE_RUN; on any exit (pass, fail, Ctrl-C, kill) we stop whatever
# still carries the tag. Playwright detaches Chromium, so a process-tree walk alone would miss orphans.
export MSGSAAS_GATE_RUN="gate-$$-$(date +%s)"
cleanup() {
    local rc=$? p pids=()
    set +e
    for p in /proc/[0-9]*; do
        p=${p#/proc/}
        [ "$p" = "$$" ] && continue
        case "$(cat "/proc/$p/comm" 2>/dev/null)" in chrome|chromium|headless_shell|chrome_crashpad*|node|php) ;; *) continue ;; esac
        tr '\0' '\n' 2>/dev/null < "/proc/$p/environ" | grep -qx "MSGSAAS_GATE_RUN=$MSGSAAS_GATE_RUN" && pids+=("$p")
    done
    if [ ${#pids[@]} -gt 0 ]; then
        log "cleanup: stopping ${#pids[@]} leftover gate process(es)"
        kill -TERM "${pids[@]}" 2>/dev/null; sleep 2; kill -KILL "${pids[@]}" 2>/dev/null
    fi
    exit "$rc"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
# 4 cores shared with live: cap PHP test workers, time-box and de-prioritise the browser steps.
PHP_TEST_PROCS="${PHP_TEST_PROCS:-3}"
UI_TIMEOUT="${UI_TIMEOUT:-900}"
ui() { timeout --kill-after=30 "$UI_TIMEOUT" nice -n 10 "$@"; }

HEAD=$(git rev-parse HEAD)
WANT=$(git rev-parse "$TARGET^{commit}" 2>/dev/null || echo "$TARGET")
[ "$HEAD" = "$WANT" ] || fail "dev checkout is at ${HEAD:0:7}, deploying ${WANT:0:7}: check out the same commit in $DEV_DIR first"
[ -z "$(git status --porcelain --untracked-files=no)" ] || fail "dev checkout has uncommitted changes"

log "PHP tests"
"$PHP" artisan test --parallel --processes="$PHP_TEST_PROCS" >/tmp/msgsaas-predeploy-php.log 2>&1 || { tail -40 /tmp/msgsaas-predeploy-php.log; fail "PHP tests failed"; }
grep -E "Tests:" /tmp/msgsaas-predeploy-php.log | tail -1

log "Engine tests"
npm run --prefix engine test --silent >/tmp/msgsaas-predeploy-engine.log 2>&1 || { tail -40 /tmp/msgsaas-predeploy-engine.log; fail "engine tests failed"; }
grep -E "Tests " /tmp/msgsaas-predeploy-engine.log | tail -1

log "Migrations + frontend build (dev)"
"$PHP" artisan migrate --force --quiet
npm run build --silent >/dev/null 2>&1 || fail "frontend build failed"

log "Smoke test ($SMOKE_BASE)"
curl -fsS -o /dev/null --max-time 5 "$SMOKE_BASE/up" || fail "dev server not reachable at $SMOKE_BASE"
PHP_BIN="$PHP" SMOKE_BASE="$SMOKE_BASE" ui node tests/e2e/smoke.mjs || fail "smoke test failed"

log "Layout checks ($SMOKE_BASE)"
LAYOUT_BASE="$SMOKE_BASE" ui node tests/e2e/layout.mjs || fail "layout checks failed"

log "Contact drawer checks ($SMOKE_BASE)"
DRAWER_BASE="$SMOKE_BASE" ui node tests/e2e/drawer.mjs || fail "contact drawer checks failed"

log "Live Chat UI checks ($SMOKE_BASE)"
PHP_BIN="$PHP" LIVECHAT_BASE="$SMOKE_BASE" ui node tests/e2e/livechat.mjs || fail "Live Chat UI checks failed"
