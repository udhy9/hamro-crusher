# Hamro Crusher — custom modules

| Module | Role |
| --- | --- |
| `hamro_crusher_core` | Plants, materials, fleet, parties, NepaliDateConverter, `/health`, `drush hamro-crusher:seed-demo` |
| `hamro_crusher_weighbridge` | Tickets, keyboard console, scale bridge consumer |
| `hamro_crusher_production` | Batches + machine shift fuel variance |
| `hamro_crusher_ird_billing` | Tax invoices, CN/DN, audit, CBMS sandbox |
| `hamro_crusher_extensibility` | `#[CrusherFeature]` plugin manager |
| `hamro_crusher_ota` | Manifest checker, OTA status API, desktop apply coordinator |

Enable order: `hamro_crusher_core` → `hamro_crusher_ird_billing` → `hamro_crusher_weighbridge` (+ production, extensibility, ota).
