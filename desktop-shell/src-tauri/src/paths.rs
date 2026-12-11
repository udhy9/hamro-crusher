//! Persistent AppData for Hamro Crusher — isolated from replaceable app code.
//!
//! - Windows: `%LOCALAPPDATA%\HamroCrusher\`
//! - macOS:   `~/Library/Application Support/HamroCrusher/`
//! - Linux:   `~/.local/share/HamroCrusher/`
//!
//! Layout:
//!   data/          SQLite DB, uploaded documents
//!   data/ird/      IRD audit export mirrors
//!   backups/       pre-update SQLite snapshots
//!   releases/      downloaded OTA bundles
//!   current/       active custom modules/themes snapshot
//!   previous/      last-known-good for rollback

use std::fs;
use std::path::{Path, PathBuf};

use serde::Serialize;

pub const APP_FOLDER: &str = "HamroCrusher";
pub const SQLITE_NAME: &str = "hamro_crusher.sqlite";

#[derive(Debug, Clone, Serialize)]
pub struct AppPaths {
  pub root: PathBuf,
  pub data_dir: PathBuf,
  pub ird_dir: PathBuf,
  pub uploads_dir: PathBuf,
  pub backups_dir: PathBuf,
  pub releases_dir: PathBuf,
  pub current_dir: PathBuf,
  pub previous_dir: PathBuf,
  pub sqlite_path: PathBuf,
  pub logs_dir: PathBuf,
}

impl AppPaths {
  pub fn discover() -> Result<Self, std::io::Error> {
    let base = dirs::data_local_dir().ok_or_else(|| {
      std::io::Error::new(std::io::ErrorKind::NotFound, "data_local_dir not found")
    })?;
    let root = base.join(APP_FOLDER);
    Ok(Self {
      data_dir: root.join("data"),
      ird_dir: root.join("data").join("ird"),
      uploads_dir: root.join("data").join("uploads"),
      backups_dir: root.join("backups"),
      releases_dir: root.join("releases"),
      current_dir: root.join("current"),
      previous_dir: root.join("previous"),
      sqlite_path: root.join("data").join(SQLITE_NAME),
      logs_dir: root.join("logs"),
      root,
    })
  }

  pub fn ensure_all(&self) -> Result<(), std::io::Error> {
    for dir in [
      &self.root,
      &self.data_dir,
      &self.ird_dir,
      &self.uploads_dir,
      &self.backups_dir,
      &self.releases_dir,
      &self.current_dir,
      &self.previous_dir,
      &self.logs_dir,
    ] {
      fs::create_dir_all(dir)?;
    }
    let readme = self.root.join("README.txt");
    if !readme.exists() {
      fs::write(
        readme,
        "Hamro Crusher Management System — persistent data\n\
         (do not store replaceable application code here).\n\
         data/           SQLite + uploads\n\
         backups/        pre-update DB snapshots\n\
         releases/       OTA download cache\n\
         current/        active custom code snapshot\n\
         previous/       rollback snapshot\n",
      )?;
    }
    Ok(())
  }

  pub fn backup_name(version: &str) -> String {
    format!("pre-update-{version}.sqlite")
  }

  pub fn backup_path(&self, version: &str) -> PathBuf {
    self.backups_dir.join(Self::backup_name(version))
  }
}

/// Resolve the Drupal web root shipped beside the desktop binary / repo.
pub fn resolve_web_root() -> PathBuf {
  let candidates = [
    PathBuf::from("../web"),
    PathBuf::from("../../web"),
    PathBuf::from("web"),
    std::env::current_exe()
      .ok()
      .and_then(|p| p.parent().map(|d| d.join("web")))
      .unwrap_or_else(|| PathBuf::from("web")),
  ];
  for c in candidates {
    if c.join("index.php").exists() || c.join("modules/custom").exists() {
      return c.canonicalize().unwrap_or(c);
    }
  }
  PathBuf::from("../web")
}

pub fn exists_file(path: &Path) -> bool {
  path.is_file()
}
