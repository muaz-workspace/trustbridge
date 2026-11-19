#!/bin/bash
# =====================================================================================
#  Run INSIDE WSL (Ubuntu 24.04) on the Windows PC, once. Turns the PC into the demo server
#  for https://trustbridge.motoride.site, the same setup as demo-start.sh on the Mac:
#    trustbridge-web        php artisan serve on 127.0.0.1:8000 (settings from .env.demo)
#    trustbridge-scheduler  php artisan schedule:work (auto-refund / auto-release, reminders)
#    trustbridge-tunnel     Cloudflare Tunnel "trustbridge" (public HTTPS -> port 8000)
#  All three are systemd services: they start by themselves whenever WSL starts.
#
#  Usage:  ./backend/server/setup-wsl.sh /mnt/c/Users/<you>/Downloads/trustbridge-server-bundle.tar.gz
#  See docs/SERVER-WSL.md for the whole guide.
# =====================================================================================
set -euo pipefail

BUNDLE="${1:-}"
REPO="$(cd "$(dirname "$0")/../.." && pwd)"
BACKEND="$REPO/backend"
ME="$(whoami)"
PHP_VERSION=8.4   # the Symfony packages in composer.lock need PHP 8.4.1 or newer

if [ -z "$BUNDLE" ] || [ ! -f "$BUNDLE" ]; then
  echo "Usage: $0 /mnt/c/Users/<you>/Downloads/trustbridge-server-bundle.tar.gz"; exit 1
fi
if [ "$ME" = "root" ]; then echo "Run this as your normal WSL user (it uses sudo when needed)."; exit 1; fi
if [ "$(ps -p 1 -o comm=)" != "systemd" ]; then
  echo "systemd is not running in WSL. Add these lines to /etc/wsl.conf:"
  echo "  [boot]"
  echo "  systemd=true"
  echo "then in Windows PowerShell run: wsl --shutdown   and open Ubuntu again."
  exit 1
fi

step() { echo; echo "==> $*"; }

step "1/8  PHP $PHP_VERSION, MySQL and tools"
sudo apt-get update
sudo apt-get install -y software-properties-common curl unzip git openssl
sudo add-apt-repository -y ppa:ondrej/php
sudo apt-get update
sudo apt-get install -y mysql-server \
  php$PHP_VERSION-cli php$PHP_VERSION-mysql php$PHP_VERSION-mbstring php$PHP_VERSION-xml \
  php$PHP_VERSION-curl php$PHP_VERSION-zip php$PHP_VERSION-bcmath php$PHP_VERSION-intl php$PHP_VERSION-gd
PHP_BIN="/usr/bin/php$PHP_VERSION"

step "2/8  Composer"
if ! command -v composer >/dev/null; then
  curl -fsSL https://getcomposer.org/download/latest-stable/composer.phar -o /tmp/composer.phar
  sudo install -m 755 /tmp/composer.phar /usr/local/bin/composer
fi

step "3/8  cloudflared"
if ! command -v cloudflared >/dev/null; then
  sudo mkdir -p --mode=0755 /usr/share/keyrings
  curl -fsSL https://pkg.cloudflare.com/cloudflare-main.gpg | sudo tee /usr/share/keyrings/cloudflare-main.gpg >/dev/null
  echo 'deb [signed-by=/usr/share/keyrings/cloudflare-main.gpg] https://pkg.cloudflare.com/cloudflared any main' \
    | sudo tee /etc/apt/sources.list.d/cloudflared.list >/dev/null
  sudo apt-get update
  sudo apt-get install -y cloudflared
fi

step "4/8  Unpacking the bundle"
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
tar -xzf "$BUNDLE" -C "$TMP"

step "5/8  MySQL database and user"
sudo systemctl enable --now mysql
if sudo mysql -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='trustbridge' AND table_name='users'" | grep -q 1; then
  echo "The database 'trustbridge' already has data. This script is for the first setup only."
  echo "To update the code later, use ./backend/server/update.sh"
  exit 1
fi
DB_PASS=$(openssl rand -hex 16)
sudo mysql <<SQL
CREATE DATABASE IF NOT EXISTS trustbridge CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'trustbridge'@'localhost' IDENTIFIED BY '$DB_PASS';
ALTER USER 'trustbridge'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON trustbridge.* TO 'trustbridge'@'localhost';
FLUSH PRIVILEGES;
SQL

step "6/8  .env.demo, uploaded files, Firebase key"
cp "$TMP/env.demo" "$BACKEND/.env.demo"
set_env() {  # replace KEY=... in .env.demo, or add it
  if grep -q "^$1=" "$BACKEND/.env.demo"; then sed -i "s|^$1=.*|$1=$2|" "$BACKEND/.env.demo"
  else echo "$1=$2" >> "$BACKEND/.env.demo"; fi
}
set_env DB_HOST 127.0.0.1
set_env DB_PORT 3306
set_env DB_DATABASE trustbridge
set_env DB_USERNAME trustbridge
set_env DB_PASSWORD "$DB_PASS"
chmod 600 "$BACKEND/.env.demo"
mkdir -p "$BACKEND/storage/app/private"
cp -R "$TMP/private/." "$BACKEND/storage/app/private/"
[ -f "$TMP/firebase-service-account.json" ] && cp "$TMP/firebase-service-account.json" "$BACKEND/storage/app/" \
  && chmod 600 "$BACKEND/storage/app/firebase-service-account.json"
# Every "php artisan" typed in this WSL shell should use .env.demo too.
grep -q 'export APP_ENV=demo' ~/.bashrc || echo 'export APP_ENV=demo   # TrustBridge server: artisan reads .env.demo' >> ~/.bashrc

step "7/8  Laravel: packages, tables, data"
cd "$BACKEND"
export APP_ENV=demo
composer install --no-dev --optimize-autoloader --no-interaction
"$PHP_BIN" artisan migrate --force
echo "Loading the data from the Mac..."
MYSQL_PWD="$DB_PASS" mysql -h127.0.0.1 -utrustbridge trustbridge < "$TMP/trustbridge-data.sql"
"$PHP_BIN" artisan tinker --execute='echo "Users: ".App\Models\User::count().", deals: ".App\Models\Deal::count().PHP_EOL;'

step "8/8  Cloudflare tunnel and the three services"
mkdir -p ~/.cloudflared
CREDS_FILE=$(ls "$TMP/cloudflared/"*.json | head -1)
cp "$CREDS_FILE" ~/.cloudflared/
cp "$TMP/cloudflared/trustbridge.yml" ~/.cloudflared/trustbridge.yml
sed -i "s|^credentials-file:.*|credentials-file: $HOME/.cloudflared/$(basename "$CREDS_FILE")|" ~/.cloudflared/trustbridge.yml
chmod 600 ~/.cloudflared/*.json

write_unit() {  # name, description, command
  sudo tee "/etc/systemd/system/$1.service" >/dev/null <<UNIT
[Unit]
Description=$2
After=network-online.target mysql.service
Wants=network-online.target mysql.service

[Service]
User=$ME
WorkingDirectory=$BACKEND
Environment=APP_ENV=demo
Environment=PHP_CLI_SERVER_WORKERS=4
Environment=PHP_INI_SCAN_DIR=:$BACKEND/php-dev
ExecStart=$3
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
UNIT
}
write_unit trustbridge-web "TrustBridge backend (php artisan serve, port 8000)" \
  "$PHP_BIN artisan serve --host=127.0.0.1 --port=8000 --no-reload"
write_unit trustbridge-scheduler "TrustBridge scheduler (deadlines and reminders)" \
  "$PHP_BIN artisan schedule:work"
write_unit trustbridge-tunnel "TrustBridge Cloudflare Tunnel (trustbridge.motoride.site)" \
  "/usr/bin/cloudflared tunnel --no-autoupdate --config $HOME/.cloudflared/trustbridge.yml run"
sudo systemctl daemon-reload
sudo systemctl enable --now trustbridge-web trustbridge-scheduler trustbridge-tunnel

echo
echo "Waiting for the server..."
sleep 8
LOCAL=$(curl -s -o /dev/null -w "%{http_code}" --max-time 10 http://127.0.0.1:8000/up || true)
PUBLIC=$(curl -s -o /dev/null -w "%{http_code}" --max-time 15 https://trustbridge.motoride.site/up || true)
echo "Local  http://127.0.0.1:8000/up                -> $LOCAL (want 200)"
echo "Public https://trustbridge.motoride.site/up   -> $PUBLIC (want 200; the tunnel can take a minute)"
echo
echo "Done. Next: the Windows part in docs/SERVER-WSL.md (keep WSL running, auto-login, no sleep)."
echo "Delete the bundle now:  rm \"$BUNDLE\""
