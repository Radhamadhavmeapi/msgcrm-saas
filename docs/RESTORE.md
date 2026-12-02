# Restoring MsgCRM from backups

Two kinds of backup exist:

| | Where | What | Kept |
|---|---|---|---|
| **Local** | `~msgsaas/backups/{nightly,predeploy,manual}/<stamp>/` on this server | DB dump (incl. WhatsApp sessions), `storage/app`, `.env`, `engine.env`, engine storage | 14 days |
| **Off-server** | S3-compatible bucket (R2 / B2 / S3), set in Admin → Backups → Remote storage | AES-256 encrypted: full DB dump, WhatsApp auth-state tables, `.env` + `engine/.env`, every upload (incremental) | 7 daily, 4 weekly, 3 monthly snapshots |

Local backups don't help if the server itself is lost. Use the off-server backup then.

## What you must keep offline (password manager + paper)

1. **`BACKUP_ENCRYPTION_KEY`**. Admin → Backups → *Show key once*. Without it the off-server backups
   cannot be read by anyone, including you. Fingerprint (to check you saved the right one): shown on
   the same page.
2. **The bucket credentials**: endpoint, bucket, region, access key ID and secret. They are also in the
   app settings, but on a dead server you can't read them.
3. Put both in a `restore.conf` file and keep it offline:

```ini
S3_ENDPOINT=https://<account-id>.r2.cloudflarestorage.com
S3_REGION=auto
S3_BUCKET=msgcrm-backups
S3_KEY=<access key id>
S3_SECRET=<secret access key>
S3_PREFIX=msgcrm
BACKUP_ENCRYPTION_KEY=<the key>
```

Everything below needs only `curl` (7.75 or newer, which has `--aws-sigv4`), `openssl`, `php`,
`mysql` and `tar`.

## Layout in the bucket

```
<prefix>/snapshots/<YYYYMMDD-HHMMSS>/   (UTC)
    db.sql.gz.enc            full mysqldump (all tables, incl. wa_sessions / wa_session_keys)
    auth-state.sql.gz.enc    wa_numbers + wa_sessions + wa_session_keys only
    secrets.tar.gz.enc       .env and engine.env (engine.env holds ENGINE_AUTH_KEY, needed to read the sessions)
    manifest.json.enc        row counts, SHA-256 of every file (plain + encrypted), commit, key fingerprint
<prefix>/media/<path under storage/app>.enc
```

Each file is encrypted with:

```
openssl enc -aes-256-cbc -pbkdf2 -md sha256 -iter 200000 -salt -pass env:MSGCRM_BACKUP_KEY
```

The key is the passphrase. A manual decrypt of one file looks like this:

```bash
MSGCRM_BACKUP_KEY='<key>' openssl enc -d -aes-256-cbc -pbkdf2 -md sha256 -iter 200000 -salt \
  -pass env:MSGCRM_BACKUP_KEY -in db.sql.gz.enc -out db.sql.gz
```

## A. Fetch and verify a snapshot (always the first step)

```bash
chmod 600 restore.conf
scripts/remote-restore.sh -c restore.conf list                       # newest first
scripts/remote-restore.sh -c restore.conf fetch latest /root/restore  # or a snapshot id
```

`fetch` does the following:

1. Downloads and decrypts `manifest.json`. A wrong key stops here with a clear error.
2. Downloads each file and checks the SHA-256 of the encrypted file.
3. Decrypts it and checks the SHA-256 of the plain file.
4. Checks that the DB dump is complete (`-- Dump completed`).

Nothing is written to any database at this point. To bring back the uploads, run:

```bash
scripts/remote-restore.sh -c restore.conf media /root/restore-media   # -> /root/restore-media/app/...
```

On a dead server, take `scripts/remote-restore.sh` from the git repository (`deploy/` and `scripts/` are
in git), or copy it from these docs.

## B. Full restore onto a new server

1. **Set up the server** with `docs/SERVER_SETUP.md`: users, PHP 8.3, MariaDB, Redis, Node, nginx
   vhosts, the PM2 ecosystem and the cron. Clone the repo to `/home/msgsaas/app` at the commit in
   `manifest.json` (`"commit"`), or at `main`.
2. **Fetch and verify** the snapshot (step A) into `/root/restore`.
3. **Put the secrets back:**

   ```bash
   tar -xzf /root/restore/secrets.tar.gz -C /root/restore
   install -o msgsaas -g msgsaas -m 600 /root/restore/.env        /home/msgsaas/app/.env
   install -o msgsaas -g msgsaas -m 600 /root/restore/engine.env  /home/msgsaas/app/engine/.env
   ```

   If the DB host, user or password differ on the new server, edit `DB_*` in **both** files.
   Keep `APP_KEY`, `ENGINE_AUTH_KEY` and `BACKUP_ENCRYPTION_KEY` unchanged:
   - `APP_KEY` decrypts the secrets stored in settings;
   - `ENGINE_AUTH_KEY` decrypts the WhatsApp sessions.
4. **Create the database and import:**

   ```bash
   mysql -e "CREATE DATABASE msgsaas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   # grant the app user as in SERVER_SETUP.md, then:
   zcat /root/restore/db.sql.gz | mysql msgsaas
   ```

5. **Check the row counts** against the manifest:

   ```bash
   php -r '$m=json_decode(file_get_contents("/root/restore/manifest.json"),true); foreach($m["row_counts"] as $t=>$c) echo "$t $c\n";' |
     while read t c; do echo "$t manifest=$c db=$(mysql -N msgsaas -e "select count(*) from \`$t\`")"; done
   ```

6. **Restore the uploads:**

   ```bash
   scripts/remote-restore.sh -c restore.conf media /root/restore-media
   rsync -a /root/restore-media/app/ /home/msgsaas/app/storage/app/
   chown -R msgsaas:msgsaas /home/msgsaas/app/storage
   ```

7. **Build and start** as `msgsaas`. You can't run `deploy.sh` before the first start, so run its
   steps by hand:

   ```bash
   cd ~/app && composer install --no-dev -o && npm ci && npm run build && npm ci --prefix engine && npm run --prefix engine build
   php artisan migrate --force && php artisan storage:link && (umask 027; php artisan optimize)
   pm2 start deploy/ecosystem.config.cjs && pm2 save
   ```

8. **Point DNS** (`login`, `loginapi`) at the new server and issue certificates.
9. **Check** that each of these works:
   - `https://login.msgcrm.in/health` returns `"status":"ok"`;
   - Admin → Numbers: numbers reconnect by themselves within a minute, using the restored sessions;
   - test-message your own number;
   - Admin → Backups: run a remote backup now.

WhatsApp sessions restore cleanly **only if the old server is off**. Two servers using the same
session make WhatsApp log the device out ("replaced"). In that case the number has to be linked
again with a QR code.

## C. Roll back the database on the same server (bad migration, data mistake)

Prefer the **local** backups for this: no download is needed. Pick one from Admin → Backups, or from
`~/backups/predeploy/` (taken before every deploy).

```bash
sudo -u msgsaas -H bash
cd ~/app
pm2 stop msgsaas-engine msgsaas-horizon                   # nothing writes while you restore
php artisan down --secret=<pick-a-token>
mysqldump --single-transaction msgsaas | gzip > ~/backups/manual/before-rollback-$(date +%F-%H%M).sql.gz
zcat ~/backups/predeploy/<stamp>/db-msgsaas.sql.gz | mysql msgsaas
php artisan up && pm2 start msgsaas-engine msgsaas-horizon
```

If code changed too, deploy the matching commit: `scripts/deploy.sh <commit>`.

## D. Restore only the WhatsApp sessions

Use this when the numbers are fine in the DB but the auth state was lost or corrupted.

Don't import `auth-state.sql.gz` straight into the live DB. It contains `wa_numbers`, and that would
overwrite current numbers. Import it into a scratch database first, then copy the session rows only:

```bash
mysql -e "CREATE DATABASE msgsaas_authtmp"
zcat /root/restore/auth-state.sql.gz | mysql msgsaas_authtmp
pm2 stop msgsaas-engine
mysql msgsaas -e "SET FOREIGN_KEY_CHECKS=0;
  DELETE FROM wa_session_keys; DELETE FROM wa_sessions;
  INSERT INTO wa_sessions SELECT * FROM msgsaas_authtmp.wa_sessions;
  INSERT INTO wa_session_keys SELECT * FROM msgsaas_authtmp.wa_session_keys;
  SET FOREIGN_KEY_CHECKS=1;"
pm2 start msgsaas-engine && mysql -e "DROP DATABASE msgsaas_authtmp"
```

`ENGINE_AUTH_KEY` in `engine/.env` must be the one from the same snapshot's `secrets.tar.gz`.

## Restore drill log

### 2026-12-02: live → `msgsaas_dev` (off-server format)

The real bucket was not set up yet, so the drill ran against a throwaway S3-compatible server on
127.0.0.1. That server checked the AWS SigV4 signature of every request, from both the PHP uploader
and `curl --aws-sigv4`; no signature was rejected.

1. **Backup.** `RemoteBackup::run()` ran on live with the live `BACKUP_ENCRYPTION_KEY`
   (fingerprint `8afa90acbdbc`). Result: snapshot `20261202-114612`, encrypted DB 2.0 MB, 1 upload,
   3.9 s.
2. **Fetch.** `scripts/remote-restore.sh fetch latest` took 1.6 s. Every SHA-256 matched (encrypted
   and plain) and the dump was complete.
3. **Import.** The dev DB was saved first, then all 107 dev tables were dropped. The import into the
   empty `msgsaas_dev` took 0.7 s and produced 106 tables.
4. **Row counts.** All 10 manifest tables matched exactly: users 4, workspaces 2, wa_numbers 3,
   wa_sessions 4, wa_session_keys 13,119, contacts 3, messages 12, campaigns 2, payments 0, invoices 0.
5. **WhatsApp auth state.** The restored creds of the test number's active session decrypted with
   the restored `ENGINE_AUTH_KEY` (AES-256-GCM with the session-bound AAD). They belong to
   919152346237. No engine was started on the restored copy, because a second live session would log
   the number out.
6. **Cleanup.** The dev DB was put back from its own dump. On live, the drill's run row and
   media-index rows were removed, so the first real backup uploads every file.

A dev-only drill earlier the same day restored 52 uploads, all byte-identical to the originals. A
second run uploaded 0 files, which confirms the backup is incremental.

Repeat the drill after configuring the real bucket, and then once a quarter.
