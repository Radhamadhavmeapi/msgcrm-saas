#!/usr/bin/env bash
# Fetch, verify and decrypt MsgCRM off-server backups (see docs/RESTORE.md). Needs only curl (>= 7.75,
# for --aws-sigv4), openssl and php (to read the manifest) - not the app itself, so it works on a
# brand-new server.
#
#   scripts/remote-restore.sh -c restore.conf list
#   scripts/remote-restore.sh -c restore.conf fetch latest|<YYYYMMDD-HHMMSS> <out-dir>
#   scripts/remote-restore.sh -c restore.conf media <out-dir>        # uploads -> <out-dir>/app/...
#
# restore.conf (chmod 600, keep it offline with the key):
#   S3_ENDPOINT=https://<account>.r2.cloudflarestorage.com
#   S3_REGION=auto
#   S3_BUCKET=msgcrm-backups
#   S3_KEY=...
#   S3_SECRET=...
#   S3_PREFIX=msgcrm
#   BACKUP_ENCRYPTION_KEY=...
set -euo pipefail
umask 077

CONF=""
while getopts "c:" o; do case "$o" in c) CONF="$OPTARG" ;; *) exit 2 ;; esac; done
shift $((OPTIND - 1))
[ -n "$CONF" ] && [ -r "$CONF" ] || { echo "usage: $0 -c restore.conf list|fetch|media ..." >&2; exit 2; }
conf() { grep -E "^$1=" "$CONF" | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
EP="$(conf S3_ENDPOINT)"; EP="${EP%/}"; REGION="$(conf S3_REGION)"; REGION="${REGION:-auto}"
BUCKET="$(conf S3_BUCKET)"; PREFIX="$(conf S3_PREFIX)"; PREFIX="${PREFIX:-msgcrm}"
export MSGCRM_BACKUP_KEY="$(conf BACKUP_ENCRYPTION_KEY)"
[ -n "$EP" ] && [ -n "$BUCKET" ] && [ -n "$MSGCRM_BACKUP_KEY" ] || { echo "restore.conf is missing S3_ENDPOINT, S3_BUCKET or BACKUP_ENCRYPTION_KEY" >&2; exit 2; }
CIPHER=(-aes-256-cbc -pbkdf2 -md sha256 -iter 200000 -salt)

host="${EP#*://}"
if [[ "$host" == *.amazonaws.com ]]; then BASE="${EP%%://*}://$BUCKET.$host"; else BASE="$EP/$BUCKET"; fi

# Credentials go to curl through a config on a pipe, never on the command line.
s3() { # s3 <curl args...>
    curl -fsS --retry 3 --aws-sigv4 "aws:amz:$REGION:s3" -K <(printf 'user = "%s:%s"\n' "$(conf S3_KEY)" "$(conf S3_SECRET)") "$@"
}
list_keys() { # list_keys <prefix>  -> one key per line (follows continuation tokens)
    local token="" page
    while :; do
        if [ -n "$token" ]; then
            page=$(s3 -G "$BASE/" --data-urlencode "list-type=2" --data-urlencode "prefix=$1" --data-urlencode "continuation-token=$token")
        else
            page=$(s3 -G "$BASE/" --data-urlencode "list-type=2" --data-urlencode "prefix=$1")
        fi
        printf '%s' "$page" | grep -o '<Key>[^<]*</Key>' | sed -e 's/<Key>//' -e 's/<\/Key>//' -e 's/&amp;/\&/g'
        printf '%s' "$page" | grep -q '<IsTruncated>true</IsTruncated>' || break
        token=$(printf '%s' "$page" | grep -o '<NextContinuationToken>[^<]*' | sed 's/<NextContinuationToken>//')
    done
}
urlpath() { php -r 'echo implode("/", array_map("rawurlencode", explode("/", $argv[1])));' "$1"; }
get() { s3 -o "$2" "$BASE/$(urlpath "$1")"; }
dec() { openssl enc -d "${CIPHER[@]}" -pass env:MSGCRM_BACKUP_KEY -in "$1" -out "$2"; }
snapshots() { list_keys "$PREFIX/snapshots/" | sed -n 's#.*/snapshots/\([0-9]\{8\}-[0-9]\{6\}\)/manifest\.json\.enc$#\1#p' | sort -r; }

cmd="${1:-}"; shift || true
case "$cmd" in
list)
    snapshots
    ;;
fetch)
    snap="${1:?snapshot id or latest}"; out="${2:?output dir}"
    [ "$snap" = latest ] && snap=$(snapshots | head -1)
    [[ "$snap" =~ ^[0-9]{8}-[0-9]{6}$ ]] || { echo "no snapshot found" >&2; exit 1; }
    mkdir -p "$out"; chmod 700 "$out"
    echo "snapshot $snap"
    get "$PREFIX/snapshots/$snap/manifest.json.enc" "$out/manifest.json.enc"
    dec "$out/manifest.json.enc" "$out/manifest.json" || { echo "manifest does not decrypt: wrong BACKUP_ENCRYPTION_KEY?" >&2; exit 1; }
    rm -f "$out/manifest.json.enc"
    for f in db.sql.gz auth-state.sql.gz secrets.tar.gz; do
        get "$PREFIX/snapshots/$snap/$f.enc" "$out/$f.enc"
        want_enc=$(php -r '$m=json_decode(file_get_contents($argv[1]),true); echo $m["files"][$argv[2]]["enc_sha256"];' "$out/manifest.json" "$f")
        [ "$(sha256sum "$out/$f.enc" | cut -d' ' -f1)" = "$want_enc" ] || { echo "$f: download is corrupt (checksum mismatch)" >&2; exit 1; }
        dec "$out/$f.enc" "$out/$f"
        rm -f "$out/$f.enc"
        want=$(php -r '$m=json_decode(file_get_contents($argv[1]),true); echo $m["files"][$argv[2]]["sha256"];' "$out/manifest.json" "$f")
        [ "$(sha256sum "$out/$f" | cut -d' ' -f1)" = "$want" ] || { echo "$f: checksum mismatch after decryption" >&2; exit 1; }
        echo "  $f ok ($(du -h "$out/$f" | cut -f1))"
    done
    gzip -t "$out/db.sql.gz" && zcat "$out/db.sql.gz" | tail -n 1 | grep -q '^-- Dump completed' || { echo "db.sql.gz is incomplete" >&2; exit 1; }
    echo "verified: $out (manifest.json has the row counts to compare after import)"
    ;;
media)
    out="${1:?output dir}"; mkdir -p "$out/app"; n=0
    while IFS= read -r key; do
        rel="${key#"$PREFIX"/media/}"; rel="${rel%.enc}"
        case "$rel" in ''|/*|*..*) echo "skipping unsafe path: $rel" >&2; continue ;; esac
        mkdir -p "$out/app/$(dirname "$rel")"
        get "$key" "$out/app/$rel.enc" && dec "$out/app/$rel.enc" "$out/app/$rel" && rm -f "$out/app/$rel.enc"
        n=$((n + 1))
    done < <(list_keys "$PREFIX/media/")
    echo "restored $n files into $out/app"
    ;;
*)
    echo "usage: $0 -c restore.conf list | fetch latest|<id> <dir> | media <dir>" >&2; exit 2
    ;;
esac
