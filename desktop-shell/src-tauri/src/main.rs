#![cfg_attr(not(debug_assertions), windows_subsystem = "windows")]

mod bridge;
mod ota;
mod paths;
mod server;

use std::sync::Arc;
use std::time::Duration;

use serde::Serialize;
use tauri::{AppHandle, Emitter, Manager, State};
use tracing::info;

use bridge::SerialBridge;
use paths::{resolve_web_root, AppPaths};
use server::{RuntimeHandles, APP_URL};

struct AppState {
  paths: AppPaths,
  runtime: RuntimeHandles,
  bridge: Arc<SerialBridge>,
}

#[derive(Serialize)]
struct PathsDto {
  root: String,
  data_dir: String,
  sqlite_path: String,
}

#[tauri::command]
fn ensure_app_data(state: State<'_, AppState>) -> Result<PathsDto, String> {
  state.paths.ensure_all().map_err(|e| e.to_string())?;
  Ok(PathsDto {
    root: state.paths.root.display().to_string(),
    data_dir: state.paths.data_dir.display().to_string(),
    sqlite_path: state.paths.sqlite_path.display().to_string(),
  })
}

#[tauri::command]
async fn start_runtime(app: AppHandle, state: State<'_, AppState>) -> Result<String, String> {
  let resource_dir = app.path().resource_dir().ok();
  let web = resolve_web_root(resource_dir.as_deref());
  if !web.is_dir() {
    return Err(format!(
      "Drupal web directory not found ({})",
      web.display()
    ));
  }
  info!(root = %web.display(), "web root");
  let mode = server::start_http_runtime(&state.runtime, &web, &state.paths)?;

  // Serial bridge on 8898.
  let bridge = state.bridge.clone();
  tauri::async_runtime::spawn(async move {
    if let Err(e) = bridge.spawn().await {
      tracing::error!(error = %e, "bridge failed");
    }
  });

  // Silent OTA check on startup.
  let paths = state.paths.clone();
  let app_for_ota = app.clone();
  tauri::async_runtime::spawn(async move {
    match ota::check_for_update(true).await {
      Ok(check) => {
        let _ = ota::write_update_pill(&paths, &check);
        let _ = app_for_ota.emit("crusher://ota-status", &check);
        if check.update_available {
          let _ = app_for_ota.emit(
            "crusher://runtime-log",
            format!("Update available: {}", check.latest.unwrap_or_default()),
          );
        }
      }
      Err(e) => tracing::warn!(error = %e, "silent OTA check failed"),
    }
  });

  let _ = app.emit("crusher://runtime-log", mode.clone());
  Ok(mode)
}

#[tauri::command]
async fn wait_for_health(timeout_secs: u64) -> Result<server::HealthPayload, String> {
  server::wait_for_health(Duration::from_secs(timeout_secs)).await
}

#[tauri::command]
async fn open_app_window(app: AppHandle) -> Result<(), String> {
  if let Some(window) = app.get_webview_window("main") {
    window
      .eval(&format!("window.location.replace('{APP_URL}')"))
      .map_err(|e| e.to_string())?;
  }
  Ok(())
}

#[tauri::command]
async fn check_updates(silent: bool, state: State<'_, AppState>) -> Result<ota::UpdateCheck, String> {
  let check = ota::check_for_update(silent)
    .await
    .map_err(|e| e.to_string())?;
  let _ = ota::write_update_pill(&state.paths, &check);
  Ok(check)
}

#[tauri::command]
async fn apply_update(state: State<'_, AppState>) -> Result<String, String> {
  ota::apply_update(&state.paths)
    .await
    .map_err(|e| e.to_string())
}

#[tauri::command]
async fn bridge_last_kg(state: State<'_, AppState>) -> Result<f64, String> {
  Ok(state.bridge.last_kg().await)
}

fn main() {
  tracing_subscriber::fmt()
    .with_env_filter("hamro_crusher=info,info")
    .init();

  let paths = AppPaths::discover().expect("app paths");
  let _ = paths.ensure_all();

  tauri::Builder::default()
    // Second click focuses the existing window instead of spawning another PHP server.
    .plugin(tauri_plugin_single_instance::init(|app, _args, _cwd| {
      if let Some(window) = app.get_webview_window("main") {
        let _ = window.set_focus();
        let _ = window.unminimize();
      }
    }))
    // Boot with the weighbridge PC — LaunchAgent (macOS) / Startup registry (Windows).
    .plugin(tauri_plugin_autostart::init(
      tauri_plugin_autostart::MacosLauncher::LaunchAgent,
      Some(vec!["--autostart"]),
    ))
    .plugin(tauri_plugin_shell::init())
    .setup(|app| {
      use tauri_plugin_autostart::ManagerExt;
      match app.autolaunch().is_enabled() {
        Ok(true) => info!("autostart already enabled"),
        Ok(false) => {
          if let Err(e) = app.autolaunch().enable() {
            tracing::warn!(error = %e, "could not enable autostart on first launch");
          } else {
            info!("autostart enabled for Hamro Crusher Management System");
          }
        }
        Err(e) => tracing::warn!(error = %e, "autostart status unavailable"),
      }
      Ok(())
    })
    .manage(AppState {
      paths,
      runtime: RuntimeHandles::default(),
      bridge: Arc::new(SerialBridge::new()),
    })
    .invoke_handler(tauri::generate_handler![
      ensure_app_data,
      start_runtime,
      wait_for_health,
      open_app_window,
      check_updates,
      apply_update,
      bridge_last_kg,
    ])
    .build(tauri::generate_context!())
    .expect("error while building Hamro Crusher desktop")
    .run(|app_handle, event| {
      if let tauri::RunEvent::Exit = event {
        if let Some(state) = app_handle.try_state::<AppState>() {
          server::shutdown(&state.runtime);
        }
      }
    });
}
