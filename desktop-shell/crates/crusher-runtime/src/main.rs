//! Headless plant runtime (no GTK/Tauri) — for servers/CI and LAN boxes.
//!
//! Starts:
//! - HTTP Drupal/mock on 0.0.0.0:8899
//! - Serial bridge on ws://127.0.0.1:8898
//! - Silent OTA manifest check → ~/.crusher-erp/data/ota-status.json

mod bridge;
mod ota;
mod paths;
mod server;

use std::sync::Arc;
use std::time::Duration;

use tracing::info;

#[tokio::main]
async fn main() -> Result<(), Box<dyn std::error::Error + Send + Sync>> {
  tracing_subscriber::fmt()
    .with_env_filter("crusher_runtime=info,info")
    .init();

  let app_paths = paths::AppPaths::discover()?;
  app_paths.ensure_all()?;
  info!(data = %app_paths.data_dir.display(), "AppData ready");

  let web = paths::resolve_web_root(None);
  let handles = server::RuntimeHandles::default();
  let mode = server::start_http_runtime(&handles, &web, &app_paths)?;
  info!(%mode, "HTTP runtime");

  let bridge = Arc::new(bridge::SerialBridge::new());
  let bridge_task = {
    let b = bridge.clone();
    tokio::spawn(async move {
      if let Err(e) = b.spawn().await {
        tracing::error!(error = %e, "bridge exited");
      }
    })
  };

  let args: Vec<String> = std::env::args().collect();
  if args.get(1).map(String::as_str) == Some("ota-check") {
    let check = ota::check_for_update(false).await?;
    ota::write_update_pill(&app_paths, &check)?;
    println!("{}", serde_json::to_string_pretty(&check)?);
    server::shutdown(&handles);
    bridge_task.abort();
    return Ok(());
  }
  if args.get(1).map(String::as_str) == Some("ota-apply") {
    let result = ota::apply_update(&app_paths).await?;
    println!("{result}");
    server::shutdown(&handles);
    bridge_task.abort();
    return Ok(());
  }

  match ota::check_for_update(true).await {
    Ok(check) => {
      let _ = ota::write_update_pill(&app_paths, &check);
      info!(
        update = check.update_available,
        latest = ?check.latest,
        "OTA silent check"
      );
    }
    Err(e) => tracing::warn!(error = %e, "OTA check failed"),
  }

  let health = server::wait_for_health(Duration::from_secs(30)).await?;
  info!(?health, "healthy — serving {}", server::APP_URL);
  let _ = bridge.last_kg().await;

  // Wait for Ctrl+C.
  tokio::signal::ctrl_c().await?;
  info!("shutting down");
  server::shutdown(&handles);
  bridge_task.abort();
  Ok(())
}
