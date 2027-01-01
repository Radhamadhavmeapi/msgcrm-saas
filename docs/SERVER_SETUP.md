# Server setup (msgsaas)

Every step needed to run `login.msgcrm.in` + `loginapi.msgcrm.in` on a server, so the app can be
moved to its own machine by following this file top to bottom. Commands marked **root** need root;
everything else runs as the `msgsaas` user.

Current server: shared aaPanel box (nginx, MariaDB, Redis, PHP 8.3 from aaPanel). Isolation rules
from `docs/PLAN.md` §2 apply: never touch SMMstarz files, DBs, pools or vhosts; never restart shared
services, only reload after a config test.

| Piece | Where |
|---|---|
| Code | `/home/msgsaas/app` (git, branch `main`) |
| PHP-FPM | own master + pool `msgsaas`, systemd unit `msgsaas-php-fpm`, socket `/home/msgsaas/run/php-fpm.sock` |
| PHP config | `/home/msgsaas/etc/php.ini`, `/home/msgsaas/etc/php-fpm.conf` (copies in `deploy/php-fpm/`) |
| Database | MariaDB `msgsaas`, user `msgsaas@localhost` + `@127.0.0.1` |
| Redis | shared server, DB index **5**, key prefix `msgsaas:` |
| Queues / WebSocket | Horizon + Reverb under PM2 as `msgsaas` (`deploy/ecosystem.config.cjs`), boot unit `pm2-msgsaas` |
| WhatsApp engine | `engine/` (Node 24 + TypeScript, Baileys 7.0.0), PM2 `msgsaas-engine`, `127.0.0.1:8090` only, secrets in `engine/.env` (600) |
| Reverb | `127.0.0.1:8080`, public at `wss://loginapi.msgcrm.in/app/...` |
| nginx | aaPanel vhosts `login.msgcrm.in.conf`, `loginapi.msgcrm.in.conf` (copies in `deploy/nginx/`) |
| Logs | `/home/msgsaas/logs/php/`, `storage/logs/` (daily, 14 days), PM2 logs rotated by pm2-logrotate |
| Backups | `/home/msgsaas/backups/{nightly,predeploy}/<timestamp>/` (700, 14 days) |
| Secrets | `.env` (600), `/home/msgsaas/.my.cnf` (600), `/home/msgsaas/.secrets` (600, demo logins) |

## 1. User and folders (root)

```bash
useradd -m -d /home/msgsaas -s /bin/bash -U msgsaas
chmod 711 /home/msgsaas                       # nginx (www) may traverse, not list
install -d -o msgsaas -g msgsaas -m 700 /home/msgsaas/{backups,.ssh,bin,logs,tmp,etc}
install -d -o msgsaas -g msgsaas -m 750 /home/msgsaas/logs/php
install -d -o msgsaas -g www -m 2750 /home/msgsaas/run     # setgid: FPM socket gets group www
install -d -o msgsaas -g msgsaas -m 751 /home/msgsaas/app
```

On a non-aaPanel server replace group `www` with the nginx user's group (e.g. `www-data`).

## 2. Tooling for msgsaas

```bash
# as msgsaas
cat > ~/.bashrc.msgsaas <<'EOF'
export PATH=$HOME/bin:$HOME/.local/bin:/www/server/php/83/bin:/www/server/nvm/versions/node/v24.18.0/bin:$PATH
EOF
echo '. ~/.bashrc.msgsaas' >> ~/.bashrc; echo '. ~/.bashrc.msgsaas' >> ~/.profile; . ~/.bashrc.msgsaas

# Composer 2 (verified installer) into ~/bin
cd ~/bin && EXPECTED=$(curl -fsSL https://composer.github.io/installer.sig) \
  && curl -fsSL https://getcomposer.org/installer -o composer-setup.php \
  && [ "$EXPECTED" = "$(sha384sum composer-setup.php | cut -d' ' -f1)" ] \
  && php composer-setup.php --quiet --install-dir=$HOME/bin --filename=composer && rm composer-setup.php

# PM2 (user-local) + log rotation
npm install -g --prefix ~/.local pm2@7
pm2 install pm2-logrotate && pm2 set pm2-logrotate:retain 14

git config --global user.name "msgsaas deploy (login.msgcrm.in)"
git config --global user.email "<owner email>"
```

Requirements: PHP 8.3 with `bcmath ctype curl dom fileinfo intl mbstring openssl pcntl pdo_mysql
redis sodium tokenizer xml zip` (+ `opcache`), Node LTS (24), MariaDB 10.6+, Redis 7, nginx.

## 3. Deploy key (GitHub)

```bash
# as msgsaas
ssh-keygen -t ed25519 -N '' -C 'msgsaas@login.msgcrm.in deploy key' -f ~/.ssh/github_deploy
printf 'Host github.com\n  User git\n  IdentityFile ~/.ssh/github_deploy\n  IdentitiesOnly yes\n' > ~/.ssh/config
chmod 600 ~/.ssh/config
ssh-keyscan -t ed25519 github.com > ~/.ssh/known_hosts
cat ~/.ssh/github_deploy.pub
```

Add the public key in GitHub: repo **Radhamadhavmeapi/msgcrm-saas -> Settings -> Deploy keys -> Add**,
tick **Allow write access** (needed to push from the server). Test: `ssh -T git@github.com`.

```bash
git clone git@github.com:Radhamadhavmeapi/msgcrm-saas.git ~/app
```

## 4. MariaDB (root)

```bash
DBP=$(openssl rand -base64 33 | tr -d '/+=' | cut -c1-32)
mysql -e "CREATE DATABASE msgsaas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER 'msgsaas'@'localhost' IDENTIFIED BY '$DBP';
  CREATE USER 'msgsaas'@'127.0.0.1' IDENTIFIED BY '$DBP';
  GRANT ALL ON msgsaas.* TO 'msgsaas'@'localhost';
  GRANT ALL ON msgsaas.* TO 'msgsaas'@'127.0.0.1'; FLUSH PRIVILEGES;"
printf '[client]\nuser=msgsaas\npassword=%s\nhost=127.0.0.1\n' "$DBP" > /home/msgsaas/.my.cnf
chown msgsaas: /home/msgsaas/.my.cnf && chmod 600 /home/msgsaas/.my.cnf
```

`~/.my.cnf` is used by `scripts/backup.sh` (no password on the command line). Put the same password
in `.env` as `DB_PASSWORD`. No remote grants.

## 5. Redis

Use DB index 5 and prefix `msgsaas:` (`REDIS_DB`, `REDIS_CACHE_DB`, `REDIS_PREFIX`,
`HORIZON_PREFIX` in `.env`). The shared Redis already has `requirepass`; put it in `REDIS_PASSWORD`.
On a dedicated server, set `requirepass` and `bind 127.0.0.1` in `redis.conf`.

## 6. PHP-FPM pool "msgsaas" (root)

A separate FPM master that only serves this app, running as `msgsaas`. The shared aaPanel master
(`www` pool) is not modified or restarted.

```bash
cp /www/server/php/83/etc/php.ini /home/msgsaas/etc/php.ini
cat deploy/php-fpm/php-ini-overrides.ini >> /home/msgsaas/etc/php.ini   # UTC, 256M, OPcache
cp deploy/php-fpm/msgsaas.conf /home/msgsaas/etc/php-fpm.conf
chown msgsaas: /home/msgsaas/etc/*; chmod 640 /home/msgsaas/etc/*
cp deploy/systemd/msgsaas-php-fpm.service /etc/systemd/system/
systemctl daemon-reload && systemctl enable --now msgsaas-php-fpm
ls -l /home/msgsaas/run/php-fpm.sock        # srw-rw---- msgsaas www
```

(Remove the duplicate `date.timezone`/`memory_limit` lines from the copied php.ini if your base file
already sets them; the last value wins.) Reload without downtime: `systemctl reload msgsaas-php-fpm`
(or, as msgsaas, `kill -USR2 $(cat ~/run/php-fpm.pid)`).

The pool sets `open_basedir=/home/msgsaas/app/:/home/msgsaas/tmp/:/tmp/` and keeps uploads/sessions
temp files in `/home/msgsaas/tmp`.

## 7. nginx vhosts (root)

The two sites already exist in aaPanel. Their config files are replaced with the versions in
`deploy/nginx/` (root `/home/msgsaas/app/public`, PHP to the msgsaas socket, Laravel front controller,
Reverb proxy on loginapi). Always:

```bash
cp /www/server/panel/vhost/nginx/login*.msgcrm.in.conf /home/msgsaas/backups/vhosts/   # backup first
cp deploy/nginx/login.msgcrm.in.conf deploy/nginx/loginapi.msgcrm.in.conf /www/server/panel/vhost/nginx/
nginx -t && nginx -s reload
```

Notes:
- Do **not** change the PHP version for these sites in aaPanel: it would put back
  `include enable-php-83.conf` (the shared pool).
- aaPanel renews Let's Encrypt via http-01 and writes challenges to `/www/wwwroot/<domain>/`; the
  vhost serves `/.well-known/acme-challenge/` from there, so renewal keeps working.
- Certificates: `/www/server/panel/vhost/cert/<domain>/` (both valid until 2027-03-01, auto-renewed).
- On a plain server use certbot: `certbot certonly --webroot -w /var/www/acme -d login.msgcrm.in -d loginapi.msgcrm.in`
  and point the ACME location and `ssl_certificate*` paths accordingly.
- Reseller custom domains: the app verifies DNS (TXT `_msgcrm-verify.<domain>` + CNAME/A to the platform)
  every 10 minutes and marks the domain `issuing`. `scripts/provision-domains.sh` (root) then writes
  `reseller-<domain>.conf` from `deploy/nginx/reseller-domain.conf.tpl`, gets a Let's Encrypt
  certificate with certbot (webroot `/var/www/acme`), runs `nginx -t` before every reload, removes its
  own file on any failure, and reports back (`domains:mark`). It never edits other vhosts.
  Enable once: `apt install certbot && cp deploy/systemd/msgcrm-domains.* /etc/systemd/system/ &&
  systemctl enable --now msgcrm-domains.timer`. Preview without changes: `DRY_RUN=1 scripts/provision-domains.sh`.
  Only verified domains are answered by the app (unknown hosts get 404 from `ResolveBrand`).

## 8. Application

```bash
# as msgsaas
cd ~/app
cp .env.example .env && chmod 600 .env       # fill DB_PASSWORD, REDIS_PASSWORD, MAIL_*, REVERB_* (random)
php artisan key:generate
# REVERB_APP_ID: random 6 digits; REVERB_APP_KEY: openssl rand -hex 16; REVERB_APP_SECRET: openssl rand -hex 32
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan storage:link
php artisan optimize
php artisan msgsaas:demo-accounts             # super admin + demo reseller + demo workspace -> ~/.secrets (600)
```

Mail: until SMTP is set (`MAIL_MAILER=smtp` + host/user/password), mail is written to the log only,
so email verification, password resets and invitations are not delivered. Seeded accounts are
pre-verified.

## 9. Horizon and Reverb (PM2)

```bash
# as msgsaas
cd ~/app && MSGSAAS_PHP=/www/server/php/83/bin/php pm2 start deploy/ecosystem.config.cjs && pm2 save
# root: start PM2 for msgsaas at boot
env PATH=/www/server/nvm/versions/node/v24.18.0/bin:$PATH /home/msgsaas/.local/bin/pm2 startup systemd -u msgsaas --hp /home/msgsaas
```

Check: `pm2 ls`, `php artisan horizon:status`. Reverb answers WebSocket upgrades at
`wss://loginapi.msgcrm.in/app/<REVERB_APP_KEY>`.

## 9b. WhatsApp engine

```bash
# as msgsaas
cd ~/app
SECRET=$(openssl rand -hex 32)
echo "ENGINE_URL=http://127.0.0.1:8090" >> .env; echo "ENGINE_SECRET=$SECRET" >> .env
cp engine/.env.example engine/.env && chmod 600 engine/.env
# fill engine/.env: ENGINE_SECRET=$SECRET, ENGINE_AUTH_KEY=$(openssl rand -base64 32),
# DB_* (same msgsaas DB user), REDIS_*, ENGINE_CALLBACK_URL=https://<platform host>/internal/engine/events
npm ci --prefix engine && npm run --prefix engine build
pm2 startOrReload deploy/ecosystem.config.cjs && pm2 save
curl -s http://127.0.0.1:8090/health      # {"ok":true,...}
```

- **Back up `ENGINE_AUTH_KEY`** (it is copied into every backup folder as `engine.env`). Auth state
  is AES-256-GCM encrypted with it; without the key every number must be linked again.
- Auth state lives in `wa_sessions` / `wa_session_keys` (MariaDB). Logout or unlink archives the
  session (`archived_at`); rows are never deleted. `deploy.sh` dumps both tables to
  `~/backups/sessions/` right before restarting the engine.
- On boot the engine restores linked sessions in batches (`ENGINE_RESTORE_BATCH`, default 5 every 3 s).
- Logs: `storage/logs/engine.out.log` (JSON, phone numbers masked, no message content),
  rotated by pm2-logrotate.
- Engine <-> Laravel requests are HMAC-signed (`X-Engine-Timestamp`, `X-Engine-Signature`, 60 s window,
  replays refused). The engine never listens on a public interface.
- Moving the engine to its own VPS (~100 numbers): run it there with the same `engine/.env`, point
  `ENGINE_URL` at it over a private network/WireGuard, and keep it off the public internet.

## 10. Cron (msgsaas crontab)

```cron
* * * * * cd $HOME/app && /www/server/php/83/bin/php artisan schedule:run >> /dev/null 2>&1
40 2 * * * cd $HOME/app && PATH=/www/server/php/83/bin:/usr/bin:/bin scripts/backup.sh >> $HOME/logs/backup.log 2>&1
```

02:40 avoids the SMMstarz backup at 02:10.

## 11. Deploying

```bash
sudo -u msgsaas -H /home/msgsaas/app/scripts/deploy.sh          # origin/main
sudo -u msgsaas -H /home/msgsaas/app/scripts/deploy.sh v1.2.0   # a tag/branch/commit
```

The script: lock -> pre-deploy backup (`backups/predeploy/`) -> fast-forward pull -> composer
(no dev) -> `npm ci` + build -> engine build -> migrate -> `optimize` -> graceful FPM reload ->
session-table backup -> engine/Horizon/Reverb restart -> engine health + `/up` checks. On failure it prints the previous commit; roll back with
`scripts/deploy.sh <previous-commit>` (and restore the pre-deploy DB dump if a migration was the problem).

Tests run in CI (GitHub Actions) or in a separate clone with dev dependencies:
`composer install && php artisan test` and `npm test --prefix engine`. Tests refuse to run unless the
database is in-memory SQLite, and never read the production config cache.

## 12. Backups and restore

`scripts/backup.sh [label]` writes `db-msgsaas.sql.gz` (consistent dump; includes the WhatsApp session
store once M2 lands), `storage-app.tar.gz` (uploads, logos), a copy of `.env` and `SHA256SUMS`, then
prunes folders older than 14 days. Nightly via cron, and before every deploy.

Restore:

```bash
cd ~/backups/nightly/<timestamp> && sha256sum -c SHA256SUMS
zcat db-msgsaas.sql.gz | mysql msgsaas
tar -xzf storage-app.tar.gz -C ~/app/storage
```

Copy backups off the server regularly (not automated yet).

## 13. Moving to a new server

1. Do sections 1-7 on the new server (adapt paths: PHP binary, nginx user, cert tool).
2. Stop writes on the old server: `php artisan down`, `pm2 stop all` (as msgsaas).
3. `scripts/backup.sh migrate` on the old server; copy the folder + `.env` to the new one.
4. Clone the repo, restore DB + storage (section 12), `composer install --no-dev`, `npm ci && npm run build`,
   `php artisan migrate --force && php artisan optimize`, start PM2 (section 9), install cron (section 10).
5. Point DNS for `login.msgcrm.in` / `loginapi.msgcrm.in` (and reseller CNAMEs follow automatically).
6. Issue certificates, `php artisan up`.

Nothing in the code depends on this server's IP or paths: hosts, DB, Redis, mail, disks and Reverb are
all `.env` settings.

## 14. Troubleshooting

| Symptom | Check |
|---|---|
| 502 on the site | `systemctl status msgsaas-php-fpm`, `/home/msgsaas/logs/php/fpm.log`, socket permissions |
| 500 | `storage/logs/laravel-*.log`, `/home/msgsaas/logs/php/error.log` |
| Queue not processing | `pm2 ls`, `php artisan horizon:status`, `storage/logs/horizon.err.log` |
| WebSocket not connecting | `pm2 logs msgsaas-reverb`, `curl -i -H 'Connection: Upgrade' -H 'Upgrade: websocket' ...` |
| Stale config after editing `.env` | `php artisan optimize` then reload FPM |
| 404 on a reseller domain | domain must exist in `reseller_domains` with `verified_at` set and the reseller active |

## Memory limits (shared server, 2026-12-02)

The server has 6 GB, no swap and is an unprivileged LXC container: MariaDB's OOM score cannot be
lowered, so MsgCRM is capped instead and, if it overruns, the kernel kills a MsgCRM process inside
its own cgroup rather than MariaDB (which also serves SMMstarz and msg.msgcrm.in).

| What | Limit | Typical | Peak seen |
|---|---|---|---|
| `msgsaas-php-fpm.service` | MemoryHigh 600M / MemoryMax 900M; `pm.max_children = 10` | 85 MB | 84 MB |
| `pm2-msgsaas.service` (engine, Horizon, Reverb) | MemoryHigh 1G / MemoryMax 1300M; Horizon 4 workers × 128 MB; engine restarts at 700 MB, Reverb at 256 MB, Horizon master at 512 MB | 350 MB | 533 MB |

Apply on a new server:

```bash
systemctl set-property msgsaas-php-fpm.service MemoryHigh=600M MemoryMax=900M
systemctl set-property pm2-msgsaas.service MemoryHigh=1G MemoryMax=1300M
```

(copies in `deploy/systemd/memory-limits/`). Deploy builds and the pre-deploy gate run with
`oom_score_adj=900` so a build is killed before anything else. Load tests never run on this server.

## Episodes (videos for msgcrm.in), 2026-12-16
- `apt-get install --no-install-recommends ffmpeg` (Ubuntu 6.1.1; libx264 + aac). `episodes:work` runs every minute from the scheduler and
  compresses one upload at a time with `nice -n 15` (a 40 s 1080×1920 clip: ~12 s, 60 MB → 4.1 MB).
- Media: `storage/app/public/episodes/` (served at `/storage/episodes/`, one-year immutable cache: nginx rule in
  `deploy/nginx/login.msgcrm.in.conf`, also applied to the live vhost). Uploads waiting: `storage/app/private/episodes-incoming/`.
  `/usr/local/sbin/msgcrm-disk-cleanup.sh` refuses any `/storage/app` or `/public/storage` path (allowlist + protected pattern).
  Not in the DB backup: back the folder up with the rest of `storage/app`.
- Uploads are sent in 8 MB chunks (nginx/PHP limit stays 50 MB) for videos up to 100 MB.
- `.env`: `LANDING_DISPATCH_TOKEN` (GitHub token with repo access to msgcrm-landing; never printed). Without it rebuilds are logged as skipped.

## Sign-in abuse protection, 2027-01-01
- fail2ban jail `msgcrm-auth-abuse` (`/etc/fail2ban/jail.d/msgcrm-auth-abuse.local`, filter `filter.d/msgcrm-auth-abuse.conf`):
  more than 10 login / register / reset posts in 10 minutes from one IP on msg / login / loginapi / api.msgcrm.in → blocked on
  every port for 24 h (nftables). Action `msgcrm-alert` runs `php artisan security:ip-blocked <ip> <jail>` as msgsaas from ~/app.
  Never banned: localhost, this server, the owner's ranges. Unban: `fail2ban-client set msgcrm-auth-abuse unbanip <ip>`.
- Country database: `storage/app/geo/dbip-country-lite.mmdb` (DB-IP Lite, CC BY 4.0), `security:geo-update` on the 3rd of each month.

## Security monitoring export (root)
- `/usr/local/sbin/msgcrm-security-export` runs every minute from `/etc/cron.d/msgcrm-security-export` and writes
  `/var/lib/msgcrm-security/export.json` (644, no secrets): fail2ban's current bans (all jails, read-only from its sqlite DB),
  the permanent nginx blocklist (`/www/server/panel/vhost/nginx/msgcrm-blocklist.conf`) and per-minute hits by blocklisted IPs
  (nginx "access forbidden by rule" in the login/loginapi/api/msg error logs). The app reads it (`SECURITY_EXPORT_PATH`) in
  `security:watch` (every minute) for Admin → System → Security and the "Attack in progress" pattern alert.
- fail2ban no longer sends per-IP alerts (the `msgcrm-alert` action was removed from the msgcrm-auth-abuse jail).
