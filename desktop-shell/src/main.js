/**
 * Splash / bootstrap UI. The Rust side starts PHP+bridge, then navigates
 * the native window to http://127.0.0.1:8899 once /health is green.
 */
import { invoke } from '@tauri-apps/api/core';
import { listen } from '@tauri-apps/api/event';

const statusEl = document.getElementById('status');
const errorEl = document.getElementById('error');

function setStatus(text) {
  if (statusEl) statusEl.textContent = text;
}

async function boot() {
  try {
    setStatus('ensuring HamroCrusher AppData …');
    const paths = await invoke('ensure_app_data');
    setStatus(`data: ${paths.data_dir}`);

    setStatus('starting Drupal on :8899 + serial bridge :8898 …');
    await invoke('start_runtime');

    setStatus('waiting for /health …');
    const health = await invoke('wait_for_health', { timeoutSecs: 60 });
    setStatus(`healthy — ${health.version || 'ok'}`);

    // Native window navigates via Rust command after health OK.
    await invoke('open_app_window');
  } catch (err) {
    console.error(err);
    setStatus('boot failed');
    if (errorEl) {
      errorEl.hidden = false;
      errorEl.textContent = String(err);
    }
  }
}

listen('crusher://runtime-log', (event) => {
  setStatus(String(event.payload));
});

boot();
