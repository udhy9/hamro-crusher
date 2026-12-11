//! Embedded local web runtime for Drupal.
//!
//! Binds:
//! - `127.0.0.1:8899` (primary window)
//! - `0.0.0.0:8899` (plant LAN access)
//!
//! Prefers `php -S` with router; falls back to a tiny static mock health
//! server when PHP is unavailable (dev/CI scaffold).

use std::net::SocketAddr;
use std::path::{Path, PathBuf};
use std::process::{Child, Command, Stdio};
use std::sync::Mutex;
use std::time::Duration;

use serde::Serialize;
use tracing::{info, warn};

use crate::paths::AppPaths;

pub const HTTP_PORT: u16 = 8899;
pub const APP_URL: &str = "http://127.0.0.1:8899";
pub const HEALTH_URL: &str = "http://127.0.0.1:8899/health";

pub struct RuntimeHandles {
  pub php: Mutex<Option<Child>>,
  pub mock: Mutex<Option<Child>>,
}

impl Default for RuntimeHandles {
  fn default() -> Self {
    Self {
      php: Mutex::new(None),
      mock: Mutex::new(None),
    }
  }
}

#[derive(Debug, Serialize)]
pub struct HealthPayload {
  pub ok: bool,
  pub version: String,
  pub sqlite: String,
  pub mode: String,
}

pub fn find_php() -> Option<PathBuf> {
  which("php")
}

fn which(bin: &str) -> Option<PathBuf> {
  let path = std::env::var_os("PATH")?;
  for dir in std::env::split_paths(&path) {
    let candidate = dir.join(bin);
    if candidate.is_file() {
      return Some(candidate);
    }
    #[cfg(windows)]
    {
      let candidate = dir.join(format!("{bin}.exe"));
      if candidate.is_file() {
        return Some(candidate);
      }
    }
  }
  None
}

/// Start Drupal via PHP built-in server, or mock HTTP if PHP missing.
pub fn start_http_runtime(
  handles: &RuntimeHandles,
  web_root: &Path,
  app_paths: &AppPaths,
) -> Result<String, String> {
  // Prefer binding 0.0.0.0 so plant LAN can reach the yard PC.
  let bind = format!("0.0.0.0:{HTTP_PORT}");

  if let Some(php) = find_php() {
    let router = web_root.join(".crusher-router.php");
    ensure_router(&router, web_root)?;

    // Point SQLite/private paths via env for settings.php consumers.
    let mut cmd = Command::new(&php);
    cmd.arg("-S")
      .arg(&bind)
      .arg("-t")
      .arg(web_root)
      .arg(&router)
      .env("CRUSHER_DATA_DIR", &app_paths.data_dir)
      .env("CRUSHER_SQLITE", &app_paths.sqlite_path)
      .env("CRUSHER_PRIVATE", &app_paths.data_dir)
      .current_dir(web_root)
      .stdout(Stdio::null())
      .stderr(Stdio::null());

    let child = cmd
      .spawn()
      .map_err(|e| format!("failed to spawn php: {e}"))?;
    *handles.php.lock().map_err(|e| e.to_string())? = Some(child);
    info!(%bind, root = %web_root.display(), "PHP Drupal server started");
    return Ok(format!("php:{bind}"));
  }

  warn!("PHP not found — starting mock health server for scaffold/dev");
  start_mock_server(handles, app_paths)?;
  Ok(format!("mock:{bind}"))
}

fn ensure_router(router: &Path, web_root: &Path) -> Result<(), String> {
  if router.exists() {
    return Ok(());
  }
  let contents = r#"<?php
// Hamro Crusher desktop router for PHP built-in server.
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
"#;
  // Also write a standalone health.php fallback when Drupal bootstrap unavailable.
  let health = web_root.join("health.php");
  if !health.exists() {
    std::fs::write(
      &health,
      r#"<?php
header('Content-Type: application/json');
$sqlite = getenv('CRUSHER_SQLITE') ?: '';
echo json_encode([
  'ok' => true,
  'service' => 'hamro_crusher',
  'version' => getenv('CRUSHER_APP_VERSION') ?: '0.3.0',
  'sqlite' => $sqlite,
  'mode' => file_exists(__DIR__ . '/index.php') ? 'drupal' : 'fallback',
  'time' => gmdate('c'),
], JSON_UNESCAPED_SLASHES);
"#,
    )
    .map_err(|e| e.to_string())?;
  }
  std::fs::write(router, contents).map_err(|e| e.to_string())
}

fn start_mock_server(handles: &RuntimeHandles, app_paths: &AppPaths) -> Result<(), String> {
  // Tiny Python/Node-free mock: use a short shell+php alternative via Rust TCP.
  // Spawn a background tokio task from main instead — here we use `nc`-less
  // approach: write a node script if node exists.
  if let Some(node) = which("node") {
    let script = app_paths.logs_dir.join("mock-http-server.mjs");
    let body = format!(
      r#"
import http from 'node:http';
const sqlite = {sqlite};
const server = http.createServer((req, res) => {{
  if (req.url === '/health' || req.url === '/health/') {{
    res.writeHead(200, {{ 'Content-Type': 'application/json' }});
    res.end(JSON.stringify({{
      ok: true,
      service: 'hamro_crusher',
      version: '0.3.0-mock',
      sqlite,
      mode: 'mock-node',
      time: new Date().toISOString(),
    }}));
    return;
  }}
  res.writeHead(200, {{ 'Content-Type': 'text/html; charset=utf-8' }});
  res.end('<!doctype html><html><body style="font-family:system-ui;background:#F5F5F7;padding:2rem"><h1>Hamro Crusher (mock)</h1><p>PHP not bundled in this environment. <a href="/health">/health</a></p></body></html>');
}});
server.listen(8899, '0.0.0.0', () => console.log('mock http on 0.0.0.0:8899'));
"#,
      sqlite = serde_json::to_string(&app_paths.sqlite_path.display().to_string()).unwrap()
    );
    std::fs::write(&script, body).map_err(|e| e.to_string())?;
    let child = Command::new(node)
      .arg(&script)
      .stdout(Stdio::null())
      .stderr(Stdio::null())
      .spawn()
      .map_err(|e| format!("mock server spawn failed: {e}"))?;
    *handles.mock.lock().map_err(|e| e.to_string())? = Some(child);
    return Ok(());
  }
  Err("neither PHP nor Node available to serve :8899".into())
}

pub async fn wait_for_health(timeout: Duration) -> Result<HealthPayload, String> {
  let client = reqwest::Client::builder()
    .timeout(Duration::from_secs(3))
    .build()
    .map_err(|e| e.to_string())?;
  let start = std::time::Instant::now();
  loop {
    if start.elapsed() > timeout {
      return Err(format!("timed out waiting for {HEALTH_URL}"));
    }
    match client.get(HEALTH_URL).send().await {
      Ok(resp) if resp.status().is_success() => {
        let text = resp.text().await.unwrap_or_default();
        if let Ok(v) = serde_json::from_str::<serde_json::Value>(&text) {
          return Ok(HealthPayload {
            ok: v.get("ok").and_then(|x| x.as_bool()).unwrap_or(true),
            version: v
              .get("version")
              .and_then(|x| x.as_str())
              .unwrap_or("unknown")
              .to_string(),
            sqlite: v
              .get("sqlite")
              .and_then(|x| x.as_str())
              .unwrap_or("")
              .to_string(),
            mode: v
              .get("mode")
              .and_then(|x| x.as_str())
              .unwrap_or("unknown")
              .to_string(),
          });
        }
        return Ok(HealthPayload {
          ok: true,
          version: "unknown".into(),
          sqlite: String::new(),
          mode: "raw".into(),
        });
      }
      _ => tokio::time::sleep(Duration::from_millis(500)).await,
    }
  }
}

pub fn shutdown(handles: &RuntimeHandles) {
  if let Ok(mut g) = handles.php.lock() {
    if let Some(mut child) = g.take() {
      let _ = child.kill();
    }
  }
  if let Ok(mut g) = handles.mock.lock() {
    if let Some(mut child) = g.take() {
      let _ = child.kill();
    }
  }
  let _ = SocketAddr::from(([127, 0, 0, 1], HTTP_PORT));
}
