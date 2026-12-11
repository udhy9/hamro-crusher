# One-click-ish Windows plant PC bootstrap for Hamro Crusher.
$ErrorActionPreference = "Stop"
$Root = Resolve-Path (Join-Path $PSScriptRoot "..\..")
Set-Location $Root

Write-Host "==> Hamro Crusher Management System — dev install"
Write-Host "    App ID: np.com.masspro.hamrocrusher"

$AppRoot = Join-Path $env:LOCALAPPDATA "HamroCrusher"
New-Item -ItemType Directory -Force -Path @(
  (Join-Path $AppRoot "data\uploads"),
  (Join-Path $AppRoot "data\ird"),
  (Join-Path $AppRoot "backups"),
  (Join-Path $AppRoot "logs")
) | Out-Null
Write-Host "    AppData: $AppRoot"

if (Get-Command composer -ErrorAction SilentlyContinue) {
  composer install --no-interaction
} else {
  Write-Host "!! composer not found — skip Drupal vendor install"
}

if (Get-Command cargo -ErrorAction SilentlyContinue) {
  Write-Host "==> Building headless runtime"
  Push-Location "desktop-shell\crates\crusher-runtime"
  cargo build --release
  Pop-Location
  Write-Host "    Binary: desktop-shell\crates\crusher-runtime\target\release\crusher-runtime.exe"
  Write-Host "    Tip: rename/copy to hamro-crusher.exe on PATH"
}

Write-Host "==> For NSIS one-click installer, run: cd desktop-shell; npm run tauri:build"
Write-Host "==> Health: http://127.0.0.1:8899/health"
