#!/bin/bash
# =====================================================================================
#  TrustBridge public demo: https://trustbridge.motoride.site
#
#  Starts, in one terminal:
#    1. the Laravel backend (4 PHP workers, settings from .env.demo: debug OFF)
#    2. the deadline scheduler (auto-refund / auto-release, every 15 minutes)
#    3. the Cloudflare Tunnel "trustbridge" (public HTTPS -> this Mac, port 8000)
#  and keeps the Mac awake. Press Ctrl+C to stop everything.
#
#  Usage:  cd backend && ./demo-start.sh
# =====================================================================================
set -e
cd "$(dirname "$0")"

export APP_ENV=demo   # Laravel then reads .env.demo instead of .env

if lsof -nP -iTCP:8000 -sTCP:LISTEN >/dev/null 2>&1; then
  echo "Port 8000 is already in use (is 'composer serve' running?). Stop it first, then run this again."
  exit 1
fi
if [ ! -f .env.demo ]; then echo "Missing backend/.env.demo"; exit 1; fi
if ! cloudflared tunnel info trustbridge >/dev/null 2>&1; then
  echo "Cloudflare tunnel 'trustbridge' not found. Run: cloudflared tunnel login"; exit 1
fi

trap 'echo; echo "Stopping TrustBridge demo..."; kill 0' EXIT   # Ctrl+C stops all three

echo "Starting backend, scheduler and tunnel... (Ctrl+C to stop)"
PHP_CLI_SERVER_WORKERS=4 PHP_INI_SCAN_DIR=:"$PWD/php-dev" php artisan serve --host=127.0.0.1 --port=8000 --no-reload &
php artisan schedule:work > storage/logs/scheduler.log 2>&1 &
cloudflared tunnel --no-autoupdate --config ~/.cloudflared/trustbridge.yml run trustbridge > storage/logs/tunnel.log 2>&1 &
caffeinate -dimsu -w $$ &   # keep the Mac (and its network) awake while the demo runs

sleep 4
if curl -s -o /dev/null -w "%{http_code}" --max-time 10 https://trustbridge.motoride.site/up | grep -q 200; then
  echo "TrustBridge is online:  https://trustbridge.motoride.site   (admin: https://trustbridge.motoride.site/admin)"
else
  echo "Tunnel is still starting - check storage/logs/tunnel.log if https://trustbridge.motoride.site does not open."
fi
wait
