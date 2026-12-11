# One-click installers — Hamro Crusher Management System

App ID: `np.com.masspro.hamrocrusher` · Service/CLI: `hamro-crusher`

## Preferred: Tauri bundle

From `desktop-shell/` (requires Rust 1.90+, Node 20+, platform GUI libs):

```bash
cd desktop-shell
npm install
npm run tauri:build
```

Outputs:

| Platform | Artifact |
| --- | --- |
| Windows | NSIS `.exe` under `src-tauri/target/release/bundle/nsis/` |
| macOS | `.app` / `.dmg` under `src-tauri/target/release/bundle/` |
| Linux | `.deb` / AppImage under `src-tauri/target/release/bundle/` |

First launch enables **autostart** and registers **single-instance** focus behavior.

Persistent data (never overwritten by OTA):

- Windows: `%LOCALAPPDATA%\HamroCrusher\data\`
- macOS: `~/Library/Application Support/HamroCrusher/data/`
- Linux: `~/.local/share/HamroCrusher/data/`

## Dev / plant-LAN headless

```bash
# From repo root
./installers/linux/install-dev.sh
# or Windows PowerShell:
#   installers/windows/install-dev.ps1
```

## Post-install Drupal enable

```bash
vendor/bin/drush en hamro_crusher_core hamro_crusher_ird_billing \
  hamro_crusher_weighbridge hamro_crusher_production \
  hamro_crusher_extensibility hamro_crusher_ota jsonapi -y
vendor/bin/drush theme:enable apple_crusher -y
vendor/bin/drush config:set system.theme default apple_crusher -y
vendor/bin/drush hamro-crusher:seed-demo
```
