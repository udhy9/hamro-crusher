#!/usr/bin/env bash
# One-click-ish Linux/macOS plant PC bootstrap for Hamro Crusher.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"

echo "==> Hamro Crusher Management System — dev install"
echo "    App ID: np.com.masspro.hamrocrusher"

if [[ "$(uname -s)" == "Darwin" ]]; then
  APP_ROOT="${HOME}/Library/Application Support/HamroCrusher"
else
  APP_ROOT="${HOME}/.local/share/HamroCrusher"
fi
mkdir -p "$APP_ROOT/data/uploads" "$APP_ROOT/data/ird" "$APP_ROOT/backups" "$APP_ROOT/logs"
echo "    AppData: $APP_ROOT"

if command -v composer >/dev/null 2>&1; then
  composer install --no-interaction
else
  echo "!! composer not found — skip Drupal vendor install"
fi

if command -v cargo >/dev/null 2>&1; then
  echo "==> Building headless hamro-crusher runtime"
  (cd desktop-shell/crates/crusher-runtime && cargo build --release)
  BIN="$ROOT/desktop-shell/crates/crusher-runtime/target/release/crusher-runtime"
  if [[ -x "$BIN" ]]; then
    mkdir -p "$HOME/.local/bin"
    ln -sfn "$BIN" "$HOME/.local/bin/hamro-crusher"
    echo "    CLI linked: ~/.local/bin/hamro-crusher"
  fi
fi

echo "==> Done. Start with:"
echo "    hamro-crusher                 # headless :8899 + :8898"
echo "    # or: cd desktop-shell && npm run tauri:dev"
echo "    curl -s http://127.0.0.1:8899/health"
