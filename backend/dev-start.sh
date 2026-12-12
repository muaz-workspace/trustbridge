#!/bin/bash
# =====================================================================================
#  TrustBridge local development: http://localhost:8000 (emulator: http://10.0.2.2:8000)
#
#  Starts, in one terminal:
#    1. the Laravel backend (4 PHP workers, php-dev/uploads.ini for 60 MB unboxing videos)
#    2. Stripe CLI webhook forwarding (so a payment marks the deal FUNDS_HELD)
#    3. the deadline scheduler (auto-refund / auto-release, every 15 minutes)
#  Press Ctrl+C to stop everything.
#
#  Usage:  cd backend && ./dev-start.sh
#  Logs:   storage/logs/stripe.log, storage/logs/scheduler.log (backend output stays here)
#  For the public demo use ./demo-start.sh instead (not both at once: same port).
# =====================================================================================
set -e
cd "$(dirname "$0")"

if lsof -nP -iTCP:8000 -sTCP:LISTEN >/dev/null 2>&1; then
  echo "Port 8000 is already in use (is 'composer serve' or ./demo-start.sh running?). Stop it first."
  exit 1
fi
if [ ! -f .env ]; then echo "Missing backend/.env"; exit 1; fi
if ! nc -z 127.0.0.1 3306 >/dev/null 2>&1; then
  echo "MySQL is not running. Start it with: brew services start mysql"; exit 1
fi
if ! command -v stripe >/dev/null 2>&1; then
  echo "Stripe CLI not found. Install it with: brew install stripe/stripe-cli/stripe"; exit 1
fi

# The webhook secret printed by the Stripe CLI must match .env, or every webhook is refused.
CLI_SECRET=$(stripe listen --print-secret 2>/dev/null || true)
ENV_SECRET=$(grep -E '^STRIPE_WEBHOOK_SECRET=' .env | cut -d= -f2- | tr -d '"')
if [ -z "$CLI_SECRET" ]; then
  echo "Could not read the Stripe CLI secret. Run 'stripe login' first."; exit 1
elif [ "$CLI_SECRET" != "$ENV_SECRET" ]; then
  echo "WARNING: STRIPE_WEBHOOK_SECRET in .env does not match the Stripe CLI."
  echo "         Set STRIPE_WEBHOOK_SECRET=$CLI_SECRET in .env, then run this again."
  exit 1
fi

trap 'echo; echo "Stopping TrustBridge dev..."; kill 0' EXIT   # Ctrl+C stops all three

echo "Starting backend, Stripe webhooks and scheduler... (Ctrl+C to stop)"
stripe listen \
  --events checkout.session.completed,checkout.session.async_payment_succeeded,checkout.session.expired,checkout.session.async_payment_failed \
  --forward-to localhost:8000/api/stripe/webhook > storage/logs/stripe.log 2>&1 &
php artisan schedule:work > storage/logs/scheduler.log 2>&1 &
PHP_CLI_SERVER_WORKERS=4 PHP_INI_SCAN_DIR=:"$PWD/php-dev" php artisan serve --host=0.0.0.0 --port=8000 --no-reload &

sleep 3
if curl -s -o /dev/null -w "%{http_code}" --max-time 5 http://127.0.0.1:8000/up | grep -q 200; then
  echo "TrustBridge is running:  http://localhost:8000/admin   (API: http://localhost:8000/api/, emulator: http://10.0.2.2:8000/api/)"
else
  echo "Backend is still starting - check the output above if http://localhost:8000 does not open."
fi
wait
