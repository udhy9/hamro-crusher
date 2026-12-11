# Hamro Crusher — Desktop Shell (Tauri v2)

App ID: `np.com.masspro.hamrocrusher` · Product: **Hamro Crusher Management System**

## On launch

1. Ensure AppData `HamroCrusher/data/` (OS-specific — see root README)
2. Start Drupal/PHP on **`0.0.0.0:8899`**
3. Start serial bridge **`ws://127.0.0.1:8898`**
4. Enable **autostart** (first launch) + enforce **single-instance**
5. Silent OTA check → top-bar **Update Available** pill
6. Navigate native window to `http://127.0.0.1:8899` after `/health` is green

## Run

```bash
# Headless (no GTK) — recommended in CI / servers
cd crates/crusher-runtime && cargo run
# CLI aliases after installers/linux/install-dev.sh: hamro-crusher

# Tauri GUI
npm install
npm run tauri:dev

# PHP only
./scripts/start-php-server.sh
```

### Plugins

- `tauri-plugin-single-instance` — focus existing window
- `tauri-plugin-autostart` — `MacosLauncher::LaunchAgent` / Windows Startup

### OTA

Manifest: `https://updates.masspro.com.np/hamro-crusher/manifest.json`  
Mock: `CRUSHER_OTA_MOCK=1` + `fixtures/ota/manifest.json`

Apply pipeline: SQLite snapshot → download/verify → atomic swap `web/modules/custom` + `web/themes/custom` → `drush updb -y && drush cr` → `/health` → rollback on failure.
