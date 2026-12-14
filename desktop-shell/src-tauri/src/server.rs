//! Embedded local web runtime for Drupal.
//!
//! Binds:
//! - `127.0.0.1:8899` (primary window)
//! - `0.0.0.0:8899` (plant LAN access)
//!
//! Prefers `php -S` with router; falls back to a tiny static mock health
//! server when PHP is unavailable (dev/CI scaffold).

use std::io::{Read, Write};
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

/// Resolve a binary. A Finder-launched .app only inherits `/usr/bin:/bin`,
/// so Homebrew (`/opt/homebrew/bin`) and `/usr/local/bin` are searched too.
pub(crate) fn which(bin: &str) -> Option<PathBuf> {
  let mut dirs = Vec::new();
  if let Some(path) = std::env::var_os("PATH") {
    dirs.extend(std::env::split_paths(&path));
  }
  for dir in [
    "/opt/homebrew/bin",
    "/opt/homebrew/sbin",
    "/usr/local/bin",
    "/usr/bin",
    "/bin",
  ] {
    dirs.push(PathBuf::from(dir));
  }
  if let Some(home) = std::env::var_os("HOME") {
    let home = PathBuf::from(home);
    dirs.push(home.join(".local/bin"));
    dirs.push(home.join(".homebrew/bin"));
  }
  for opt in ["/opt/homebrew/opt", "/usr/local/opt"] {
    if let Ok(entries) = std::fs::read_dir(opt) {
      for entry in entries.flatten() {
        let name = entry.file_name();
        let name = name.to_string_lossy();
        if name == "php" || name.starts_with("php@") {
          dirs.push(entry.path().join("bin"));
        }
      }
    }
  }

  for dir in dirs {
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
    if !web_root.is_dir() {
      return Err(format!(
        "Drupal web directory not found at {}",
        web_root.display()
      ));
    }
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
      .stderr(php_log(app_paths));

    let child = cmd
      .spawn()
      .map_err(|e| format!("failed to spawn php: {e}"))?;
    *handles.php.lock().map_err(|e| e.to_string())? = Some(child);
    info!(%bind, root = %web_root.display(), "PHP Drupal server started");
    return Ok(format!("php:{bind}"));
  }

  warn!("PHP not found — starting in-process mock health server");
  start_mock_server(handles, app_paths)?;
  Ok(format!("mock:{bind}"))
}

fn ensure_router(router: &Path, web_root: &Path) -> Result<(), String> {
  let contents = r#"<?php
// Hamro Crusher desktop router for PHP built-in server.
// SCRIPT_FILENAME must be index.php so Symfony Runtime loads Drupal,
// not this router (php -S points SCRIPT_FILENAME at the router script).
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
if ($path === '/health' || $path === '/health/') {
  require __DIR__ . '/health.php';
  return true;
}
if ($path !== '/' && is_file(__DIR__ . $path)) {
  return false;
}
$index = __DIR__ . '/index.php';
if (!is_file($index)) {
  header('Content-Type: text/html; charset=utf-8');
  echo '<!doctype html><html><body style="font-family:system-ui;background:#F5F5F7;color:#1d1d1f;padding:2rem">';
  echo '<h1>Hamro Crusher Management System</h1>';
  echo '<p>PHP is running. Drupal core is not in this copy of the app yet.</p>';
  echo '<p>From the project directory run <code>composer install</code>, then rebuild the desktop app.</p>';
  echo '<p><a href="/health">/health</a></p></body></html>';
  return true;
}
$_SERVER['SCRIPT_FILENAME'] = $index;
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
require $index;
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
    .map_err(|e| format!("could not write {}: {e}", health.display()))?;
  }
  std::fs::write(router, contents)
    .map_err(|e| format!("could not write {}: {e}", router.display()))
}

fn php_log(app_paths: &AppPaths) -> Stdio {
  std::fs::OpenOptions::new()
    .create(true)
    .append(true)
    .open(app_paths.logs_dir.join("php-server.log"))
    .map(Stdio::from)
    .unwrap_or(Stdio::null())
}

fn start_mock_server(handles: &RuntimeHandles, app_paths: &AppPaths) -> Result<(), String> {
  let _ = handles;
  let sqlite = app_paths.sqlite_path.display().to_string();
  let listener = std::net::TcpListener::bind(("0.0.0.0", HTTP_PORT))
    .map_err(|e| format!("could not listen on :{HTTP_PORT}: {e}"))?;
  std::thread::Builder::new()
    .name("crusher-mock-http".into())
    .spawn(move || mock_http_loop(listener, sqlite))
    .map_err(|e| format!("mock server thread failed: {e}"))?;
  info!("in-process mock HTTP server on 0.0.0.0:{HTTP_PORT}");
  Ok(())
}

fn mock_http_loop(listener: std::net::TcpListener, sqlite: String) {
  for conn in listener.incoming() {
    let Ok(mut stream) = conn else { continue };
    let _ = stream.set_read_timeout(Some(Duration::from_secs(5)));
    let mut buf = [0u8; 2048];
    let Ok(n) = stream.read(&mut buf) else { continue };
    if n == 0 {
      continue;
    }
    let req = String::from_utf8_lossy(&buf[..n]);
    let path = req
      .split_whitespace()
      .nth(1)
      .unwrap_or("/")
      .split('?')
      .next()
      .unwrap_or("/");
    let (ctype, body) = if path == "/health" || path == "/health/" {
      let sqlite_json = serde_json::to_string(&sqlite).unwrap_or_else(|_| "\"\"".into());
      (
        "application/json",
        format!(
          r#"{{"ok":true,"service":"hamro_crusher","version":"0.3.0-mock","sqlite":{sqlite_json},"mode":"mock"}}"#
        ),
      )
    } else {
      (
        "text/html; charset=utf-8",
        MOCK_PAGE.to_string(),
      )
    };
    let resp = format!(
      "HTTP/1.1 200 OK\r\nContent-Type: {ctype}\r\nContent-Length: {}\r\nConnection: close\r\n\r\n{body}",
      body.len()
    );
    let _ = stream.write_all(resp.as_bytes());
  }
}

const MOCK_PAGE: &str = r#"<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <title>Hamro Crusher Management System</title>
</head>
<body style="font-family:system-ui;background:#F5F5F7;color:#1d1d1f;padding:2rem">
  <h1>Hamro Crusher Management System</h1>
  <p>The local server is up, but PHP is not installed, so Drupal is not running.</p>
  <p>Install PHP 8.3, then quit and reopen the app. Health check: <a href="/health">/health</a></p>
</body>
</html>
"#;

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

#[cfg(test)]
mod tests {
  use std::io::{Read, Write};

  use super::*;

  #[test]
  fn mock_serves_health_and_explains_missing_php() {
    let listener = std::net::TcpListener::bind("127.0.0.1:0").unwrap();
    let port = listener.local_addr().unwrap().port();
    std::thread::spawn(move || mock_http_loop(listener, "/tmp/hamro_crusher.sqlite".into()));

    let health = http_get(port, "/health");
    assert!(health.contains("\"ok\":true"), "{health}");
    assert!(health.contains("\"mode\":\"mock\""), "{health}");

    let page = http_get(port, "/");
    assert!(page.contains("PHP is not installed"), "{page}");
  }

  fn http_get(port: u16, path: &str) -> String {
    let mut stream = std::net::TcpStream::connect(("127.0.0.1", port)).unwrap();
    stream
      .set_read_timeout(Some(Duration::from_secs(2)))
      .unwrap();
    let req = format!("GET {path} HTTP/1.1\r\nHost: localhost\r\nConnection: close\r\n\r\n");
    stream.write_all(req.as_bytes()).unwrap();
    let mut buf = String::new();
    let _ = stream.read_to_string(&mut buf);
    buf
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
