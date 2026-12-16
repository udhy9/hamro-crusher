#!/usr/bin/env bash
set -euo pipefail

echo "============================================================================"
echo "  Hamro Crusher Management System - Complete macOS Setup & Auto-Start"
echo "============================================================================"

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DATA_DIR="$HOME/Library/Application Support/HamroCrusher/data"
BACKUP_DIR="$HOME/Library/Application Support/HamroCrusher/backups"
for drive in "$HOME"/Library/CloudStorage/GoogleDrive-*/"My Drive"; do
  if [ -d "$drive" ]; then
    BACKUP_DIR="$drive/HamroCrusher-Backups"
    break
  fi
done
LAUNCH_AGENTS_DIR="$HOME/Library/LaunchAgents"
PLIST_PATH="$LAUNCH_AGENTS_DIR/np.com.masspro.hamrocrusher.plist"
WEB_DIR="$APP_DIR/web"

mkdir -p "$DATA_DIR" "$BACKUP_DIR" "$LAUNCH_AGENTS_DIR"

echo "[1/6] Checking Homebrew and PHP 8.3, Composer, Node, SQLite..."
if ! command -v brew >/dev/null 2>&1; then
  NONINTERACTIVE=1 /bin/bash -c "$(curl -fsSL https://raw.githubusercontent.com/Homebrew/install/HEAD/install.sh)"
  eval "$(/opt/homebrew/bin/brew shellenv 2>/dev/null || /usr/local/bin/brew shellenv)"
fi

for pkg in php@8.3 composer node sqlite; do
  brew list "$pkg" >/dev/null 2>&1 || brew install "$pkg"
done

brew link --overwrite --force php@8.3 >/dev/null 2>&1 || true
PHP_BIN="$(command -v php)"

echo "[2/6] Installing Drupal 11 and the depot theme..."
cd "$APP_DIR"
composer install --no-interaction --prefer-dist --optimize-autoloader

if [ -f "$APP_DIR/web/themes/custom/hamro_crusher_pro/package.json" ]; then
  cd "$APP_DIR/web/themes/custom/hamro_crusher_pro"
  npm install && npm run build
  cd "$APP_DIR"
fi

DB_FILE="$DATA_DIR/hamro_crusher.sqlite"
MODULES="hamro_crusher_core hamro_crusher_weighbridge hamro_crusher_production hamro_crusher_ird_billing hamro_crusher_ota hamro_crusher_extensibility hamro_crusher_trade hamro_crusher_fleet"
if [ ! -f "$DB_FILE" ]; then
  echo "[3/6] Installing Drupal 11 with the Nepali crusher and fleet modules..."
  ./vendor/bin/drush site:install minimal \
    --db-url="sqlite:///$DB_FILE" \
    --site-name="Hamro Crusher Management System" \
    --account-name="admin" \
    --account-pass="HamroCrusher@2083" \
    -y
  ./vendor/bin/drush theme:enable hamro_crusher_pro -y
  ./vendor/bin/drush config:set system.theme default hamro_crusher_pro -y
  ./vendor/bin/drush config:set system.theme admin hamro_crusher_pro -y
  ./vendor/bin/drush en $MODULES -y
  ./vendor/bin/drush hamro-crusher:seed-demo -y
  ./vendor/bin/drush config:set system.site page.front /dashboard -y
  ./vendor/bin/drush config:set system.performance css.preprocess 0 -y
  ./vendor/bin/drush config:set system.performance js.preprocess 0 -y
  ./vendor/bin/drush php:script "$APP_DIR/scripts/finish-install.php"
  ./vendor/bin/drush cr
else
  echo "[3/6] Existing database detected. Running safe schema updates..."
  ./vendor/bin/drush theme:enable hamro_crusher_pro -y
  ./vendor/bin/drush config:set system.theme default hamro_crusher_pro -y
  ./vendor/bin/drush config:set system.theme admin hamro_crusher_pro -y
  ./vendor/bin/drush en $MODULES -y
  ./vendor/bin/drush updb -y
  ./vendor/bin/drush hamro-crusher:seed-demo -y
  ./vendor/bin/drush config:set system.site page.front /dashboard -y
  ./vendor/bin/drush config:set system.performance css.preprocess 0 -y
  ./vendor/bin/drush config:set system.performance js.preprocess 0 -y
  ./vendor/bin/drush php:script "$APP_DIR/scripts/finish-install.php"
  ./vendor/bin/drush cr
fi

echo "[4/6] Checking the desktop shell..."
if [ -f "$APP_DIR/desktop-shell/package.json" ]; then
  cd "$APP_DIR/desktop-shell"
  npm install && npm run tauri build || true
  cd "$APP_DIR"
fi

echo "[5/6] Configuring macOS boot auto-start..."
cat > "$PLIST_PATH" <<EOF
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
    <key>Label</key>
    <string>np.com.masspro.hamrocrusher</string>
    <key>ProgramArguments</key>
    <array>
        <string>$PHP_BIN</string>
        <string>-S</string>
        <string>0.0.0.0:8899</string>
        <string>.ht.router.php</string>
    </array>
    <key>WorkingDirectory</key>
    <string>$WEB_DIR</string>
    <key>RunAtLoad</key>
    <true/>
    <key>KeepAlive</key>
    <true/>
    <key>StandardOutPath</key>
    <string>$DATA_DIR/server.log</string>
    <key>StandardErrorPath</key>
    <string>$DATA_DIR/server_error.log</string>
</dict>
</plist>
EOF

launchctl unload "$PLIST_PATH" 2>/dev/null || true
launchctl load -w "$PLIST_PATH"

echo "[6/6] Opening Hamro Crusher Management System..."
sleep 2
open "http://127.0.0.1:8899/dashboard"
echo "Done. Running at http://127.0.0.1:8899 (auto-start enabled)."
