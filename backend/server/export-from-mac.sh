#!/bin/bash
# =====================================================================================
#  Run on the MAC. Packs everything the Windows PC server needs that is NOT in Git:
#    - the demo database DATA (no tables: the PC builds them with the same migrations,
#      so a newer MySQL on the Mac and MySQL 8.0 on Ubuntu do not clash)
#    - backend/.env.demo (APP_KEY, Stripe, Brevo: SECRETS)
#    - storage/app/private (IC photos, face videos, deal / evidence photos)
#    - storage/app/firebase-service-account.json (push notifications)
#    - the Cloudflare tunnel config + credentials (~/.cloudflared)
#
#  Usage:  cd backend && ./server/export-from-mac.sh  [output file]
#  Default output: ~/Desktop/trustbridge-server-bundle.tar.gz
#
#  The bundle contains secrets: copy it to the PC with a USB stick (not WhatsApp, not Git)
#  and delete it from both computers after the setup.
# =====================================================================================
set -euo pipefail
cd "$(dirname "$0")/.."   # backend/

OUT="${1:-$HOME/Desktop/trustbridge-server-bundle.tar.gz}"
TUNNEL_CONFIG="$HOME/.cloudflared/trustbridge.yml"

if [ ! -f .env.demo ]; then echo "Missing backend/.env.demo"; exit 1; fi
if [ ! -f "$TUNNEL_CONFIG" ]; then echo "Missing $TUNNEL_CONFIG"; exit 1; fi
if lsof -nP -iTCP:8000 -sTCP:LISTEN >/dev/null 2>&1; then
  echo "Something is still running on port 8000 (demo-start.sh or composer serve)."
  echo "Stop it first (Ctrl+C), so no new data arrives after this export."
  exit 1
fi

env_value() { grep "^$1=" .env.demo | head -1 | cut -d= -f2- | sed 's/^"//; s/"$//'; }
DB=$(env_value DB_DATABASE)
DB_USER=$(env_value DB_USERNAME)
DB_PASS=$(env_value DB_PASSWORD)
CREDS=$(grep '^credentials-file:' "$TUNNEL_CONFIG" | awk '{print $2}')

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

echo "1/4  Database data ($DB)..."
# Data only. Left out: migrations (the PC runs them itself), cache / sessions / jobs (throw-away).
# --set-gtid-purged=OFF: without it the dump carries this Mac's replication ids and will not load on another server.
SKIP=()
for t in migrations cache cache_locks sessions jobs job_batches failed_jobs; do SKIP+=("--ignore-table=$DB.$t"); done
MYSQL_PWD="$DB_PASS" mysqldump -h127.0.0.1 -u"$DB_USER" \
  --no-create-info --complete-insert --skip-triggers --hex-blob --single-transaction --set-gtid-purged=OFF \
  "${SKIP[@]}" "$DB" > "$TMP/trustbridge-data.sql"

echo "2/4  .env.demo and Firebase key..."
cp .env.demo "$TMP/env.demo"
if [ -f storage/app/firebase-service-account.json ]; then
  cp storage/app/firebase-service-account.json "$TMP/"
else
  echo "     (no firebase-service-account.json: the PC will only log notifications)"
fi

echo "3/4  Uploaded files (storage/app/private)..."
cp -R storage/app/private "$TMP/private"

echo "4/4  Cloudflare tunnel..."
mkdir "$TMP/cloudflared"
cp "$TUNNEL_CONFIG" "$TMP/cloudflared/trustbridge.yml"
cp "$CREDS" "$TMP/cloudflared/"

tar -czf "$OUT" -C "$TMP" .
chmod 600 "$OUT"
echo
echo "Done: $OUT ($(du -h "$OUT" | cut -f1))"
echo "It contains secrets. Copy it to the PC with a USB stick, then delete it here and there."
echo "From now on do NOT run demo-start.sh on the Mac: the PC is the demo server."
