#!/bin/bash
# =====================================================================================
#  phpMyAdmin for the TrustBridge database (view tables, data, ERD "Designer").
#  Installed with:  brew install phpmyadmin   (config: /opt/homebrew/etc/phpmyadmin.config.inc.php)
#  Connects to the same MySQL as Laravel (127.0.0.1:3306). Login: root, empty password.
#
#  Usage:  cd backend && ./phpmyadmin-start.sh    then open http://127.0.0.1:8080
#  Only this Mac can open it (127.0.0.1). Press Ctrl+C to stop.
# =====================================================================================
if lsof -nP -iTCP:8080 -sTCP:LISTEN >/dev/null 2>&1; then
  echo "Port 8080 is already in use (phpMyAdmin already running?). Open http://127.0.0.1:8080"
  exit 1
fi
echo "phpMyAdmin: http://127.0.0.1:8080   (user: root, no password)   Ctrl+C to stop"
exec php -S 127.0.0.1:8080 -t /opt/homebrew/share/phpmyadmin
