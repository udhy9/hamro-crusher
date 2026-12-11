# Apple Crusher theme

Daylight industrial shell for Crusher ERP.

## Design tokens

| Token | Value |
| --- | --- |
| Canvas | `#F5F5F7` |
| Surface / card | `#FFFFFF`, `16px` radius |
| Hairline | `1px solid rgba(0,0,0,0.06)` |
| Primary | `#0071E3` |
| Success | `#34C759` |
| Alert | `#FF9500` |
| Font | `-apple-system, BlinkMacSystemFont, "SF Pro Display", "SF Pro Text", sans-serif` |

Numeric industrial fields use `font-variant-numeric: tabular-nums`.

## Status bar

Plant switcher placeholder, BS/AD clock (server BS via `NepaliDateConverter`, live AD in JS), and pills for Weighbridge Scale / CBMS Sync / OTA Update. Desktop shell may dispatch `crusher:weighbridge`, `crusher:cbms`, and `crusher:ota` CustomEvents.
