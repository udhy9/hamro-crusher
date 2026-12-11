# macOS installer notes

1. Build with Tauri: `cd desktop-shell && npm run tauri:build`
2. Sign/notarize the `.app` / `.dmg` with your Apple Developer ID (required for Gatekeeper).
3. Autostart uses `MacosLauncher::LaunchAgent` (`~/Library/LaunchAgents/`).
4. Data lives in `~/Library/Application Support/HamroCrusher/data/`.

Dev without GUI libs: `../linux/install-dev.sh` also works on macOS for the headless runtime.
