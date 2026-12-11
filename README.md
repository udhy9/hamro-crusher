# Hamro Crusher Management System

Offline-first **Desktop Local Web Application** for Nepal stone crushing & aggregate plants —
**IRD Electronic Billing & CBMS** compliant.

| | |
| --- | --- |
| **Product** | Hamro Crusher Management System |
| **App ID** | `np.com.masspro.hamrocrusher` |
| **CLI / service** | `hamro-crusher` |
| **Stack** | Drupal 11 · PHP 8.3 · SQLite 3.45 WAL · Tauri v2 |

## Architecture

```
┌─ Tauri desktop (desktop-shell/) ─────────────────────────┐
│  single-instance · autostart · window → :8899            │
│  PHP/Drupal on 0.0.0.0:8899   WS bridge :8898            │
│  OTA → updates.masspro.com.np/hamro-crusher/manifest.json│
└────────────┬──────────────────────────┬──────────────────┘
             │                          │
             ▼                          ▼
   HamroCrusher AppData/          web/ (Drupal 11)
   …/HamroCrusher/data/           hamro_crusher_* modules
   SQLite + backups + OTA         apple_crusher theme
```

### AppData (persistent, never OTA-replaced)

| OS | Path |
| --- | --- |
| Windows | `%LOCALAPPDATA%\HamroCrusher\data\` |
| macOS | `~/Library/Application Support/HamroCrusher/data/` |
| Linux | `~/.local/share/HamroCrusher/data/` |

## Modules (`web/modules/custom/`)

| Module | Entities / services |
| --- | --- |
| `hamro_crusher_core` | `crusher_plant`, `material_item`, `fleet_machinery`, `party_account`, NepaliDateConverter, `/health` |
| `hamro_crusher_weighbridge` | `weighbridge_ticket`, Alt+N / Enter / Ctrl+P console |
| `hamro_crusher_production` | `production_batch`, `machine_shift_log` |
| `hamro_crusher_ird_billing` | Immutable invoices, CN/DN, `ird_audit_log`, CBMS queue |
| `hamro_crusher_extensibility` | `#[CrusherFeature]` |
| `hamro_crusher_ota` | Manifest check + desktop apply coordinator |

Theme: `apple_crusher` — daylight industrial UI with **Hamro Crusher** brand, plant switcher, BS/AD clock, Scale / CBMS / OTA pills.

## Quick start

```bash
# One-click-ish plant bootstrap
./installers/linux/install-dev.sh          # macOS/Linux
# installers/windows/install-dev.ps1       # Windows

# Headless runtime (HTTP + bridge)
hamro-crusher                              # after install-dev links CLI
# or: cd desktop-shell/crates/crusher-runtime && cargo run

# Native window (needs gtk/webkit on Linux)
cd desktop-shell && npm i && npm run tauri:dev

# Drupal (when PHP+Composer available)
composer install
vendor/bin/drush en hamro_crusher_core hamro_crusher_ird_billing \
  hamro_crusher_weighbridge hamro_crusher_production \
  hamro_crusher_extensibility hamro_crusher_ota jsonapi -y
vendor/bin/drush theme:enable apple_crusher -y
vendor/bin/drush config:set system.theme default apple_crusher -y
vendor/bin/drush hamro-crusher:seed-demo
```

NSIS/DMG/AppImage: see [`installers/README.md`](installers/README.md) → `npm run tauri:build`.

## Key URLs

| Endpoint | Purpose |
| --- | --- |
| `http://127.0.0.1:8899/health` | OTA / supervisor health |
| `ws://127.0.0.1:8898` | Scale + ESC/POS bridge |
| `/crusher/api/ota/status` | Status-bar update pill |
| `/crusher/weighbridge/console` | Keyboard weighbridge |

## License

GPL-2.0-or-later (Drupal); desktop shell scaffolding under the project license.
