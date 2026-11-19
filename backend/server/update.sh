#!/bin/bash
# =====================================================================================
#  Run INSIDE WSL on the PC server after new code is pushed to GitHub (main).
#  Gets the code, installs packages, runs new migrations, restarts the services.
#  The data (database, uploaded files) stays as it is.
#
#  Usage:  ./backend/server/update.sh
# =====================================================================================
set -euo pipefail
cd "$(dirname "$0")/.."   # backend/
export APP_ENV=demo

git pull --ff-only
composer install --no-dev --optimize-autoloader --no-interaction
php8.4 artisan migrate --force
sudo systemctl restart trustbridge-web trustbridge-scheduler
sleep 3
echo "Local check: $(curl -s -o /dev/null -w "%{http_code}" --max-time 10 http://127.0.0.1:8000/up) (want 200)"
