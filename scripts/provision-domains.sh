#!/usr/bin/env bash
# Issue SSL + nginx server blocks for verified reseller domains (work order §17). Run as ROOT,
# e.g. from deploy/systemd/msgcrm-domains.timer every 5 minutes. Idempotent and safe:
#   1. asks the app for domains waiting for SSL (php artisan domains:pending, as msgsaas)
#   2. writes an HTTP-only block (for the ACME challenge), nginx -t, reload
#   3. certbot --webroot; on success writes the HTTPS block, nginx -t, reload
#   4. any failure removes the generated block, reloads, and reports back (domains:mark … failed)
# Only touches files named reseller-<domain>.conf in $NGINX_DIR. Never edits other vhosts.
#
# Env (defaults suit the aaPanel box): NGINX_DIR, ACME_ROOT, LOG_DIR, CERTBOT, ACME_EMAIL, DRY_RUN=1
set -euo pipefail

APP=/home/msgsaas/app
NGINX_DIR=${NGINX_DIR:-/www/server/panel/vhost/nginx}
ACME_ROOT=${ACME_ROOT:-/var/www/acme}
LOG_DIR=${LOG_DIR:-/www/wwwlogs}
CERTBOT=${CERTBOT:-certbot}
ACME_EMAIL=${ACME_EMAIL:-}
TPL="$APP/deploy/nginx/reseller-domain.conf.tpl"
LOCK=/run/msgcrm-domains.lock

[ "$(id -u)" = 0 ] || { echo "run as root"; exit 1; }
command -v "$CERTBOT" >/dev/null || { echo "certbot not installed (apt install certbot)"; exit 1; }
exec 9>"$LOCK"; flock -n 9 || exit 0
mkdir -p "$ACME_ROOT"

artisan() { sudo -u msgsaas -H bash -lc "cd $APP && php artisan $*"; }
render() { # $1 domain, $2 tls(0|1)
    local d=$1 tls_listen="" tls_conf="" redirect=""
    if [ "$2" = 1 ]; then
        tls_listen="listen 443 ssl; http2 on;"
        tls_conf="ssl_certificate /etc/letsencrypt/live/$d/fullchain.pem; ssl_certificate_key /etc/letsencrypt/live/$d/privkey.pem; ssl_protocols TLSv1.2 TLSv1.3; add_header Strict-Transport-Security \"max-age=31536000\" always;"
        redirect='if ($scheme = http) { return 301 https://$host$request_uri; }'
    fi
    sed -e "s|__DOMAIN__|$d|g" -e "s|__TLS_LISTEN__|$tls_listen|" -e "s|__TLS_CONFIG__|$tls_conf|" \
        -e "s|__HTTP_REDIRECT__|$redirect|" -e "s|__ACME_ROOT__|$ACME_ROOT|" -e "s|__LOG_DIR__|$LOG_DIR|g" "$TPL"
}
reload() { nginx -t >/dev/null 2>&1 && nginx -s reload; }
fail() { # $1 domain, $2 reason
    rm -f "$NGINX_DIR/reseller-$1.conf"; nginx -t >/dev/null 2>&1 && nginx -s reload || true
    artisan "domains:mark $1 failed --error=$(printf '%q' "$2")" || true
}

domains=$(artisan "domains:pending" | tail -1)
for d in $(echo "$domains" | tr -d '[]"' | tr ',' ' '); do
    # Hostname whitelist (the app validated it already; re-check before using it in paths/configs).
    [[ "$d" =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$ ]] || continue
    conf="$NGINX_DIR/reseller-$d.conf"
    echo "== $d"
    if [ "${DRY_RUN:-0}" = 1 ]; then render "$d" 1; continue; fi

    if [ ! -f "/etc/letsencrypt/live/$d/fullchain.pem" ]; then
        render "$d" 0 > "$conf"
        if ! nginx -t >/dev/null 2>&1; then fail "$d" "nginx rejected the HTTP block"; continue; fi
        nginx -s reload
        if ! "$CERTBOT" certonly --webroot -w "$ACME_ROOT" -d "$d" --non-interactive --agree-tos ${ACME_EMAIL:+-m "$ACME_EMAIL"} ${ACME_EMAIL:---register-unsafely-without-email} >/tmp/certbot-$d.log 2>&1; then
            fail "$d" "Certificate request failed: $(tail -3 /tmp/certbot-$d.log | tr '\n' ' ' | cut -c1-300)"; continue
        fi
    fi
    render "$d" 1 > "$conf"
    if ! nginx -t >/dev/null 2>&1; then fail "$d" "nginx rejected the HTTPS block"; continue; fi
    nginx -s reload
    artisan "domains:mark $d active"
done
