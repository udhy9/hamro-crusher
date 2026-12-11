#!/usr/bin/env bash
# Dev helper: run Drupal the same way the Hamro Crusher shell does.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"

# Mirror dirs::data_local_dir()/HamroCrusher on Linux/macOS.
if [[ "$(uname -s)" == "Darwin" ]]; then
  APP_ROOT="${HOME}/Library/Application Support/HamroCrusher"
else
  APP_ROOT="${HOME}/.local/share/HamroCrusher"
fi
DATA="${APP_ROOT}/data"
mkdir -p "$DATA/uploads" "$DATA/ird" "${APP_ROOT}/backups" "${APP_ROOT}/logs"
export CRUSHER_DATA_DIR="$DATA"
export CRUSHER_SQLITE="$DATA/hamro_crusher.sqlite"
export CRUSHER_PRIVATE="$DATA"
export CRUSHER_APP_VERSION="${CRUSHER_APP_VERSION:-0.3.0}"

WEB="$ROOT/web"
if [[ ! -f "$WEB/.crusher-router.php" ]]; then
  cat > "$WEB/.crusher-router.php" <<'PHP'
<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/health' || $path === '/health/') {
  require __DIR__ . '/health.php';
  return true;
}
$file = __DIR__ . $path;
if ($path !== '/' && is_file($file)) {
  return false;
}
require_once __DIR__ . '/index.php';
PHP
fi

echo "Hamro Crusher serving $WEB on 0.0.0.0:8899"
echo "SQLite: $CRUSHER_SQLITE"
exec php -S 0.0.0.0:8899 -t "$WEB" "$WEB/.crusher-router.php"
