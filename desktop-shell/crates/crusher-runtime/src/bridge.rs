//! Local WebSocket serial bridge — `ws://127.0.0.1:8898`
//!
//! Protocols (JSON text frames):
//! - `{ "type": "scale_reading", "kg": 12345.5, "stable": true }`
//! - `{ "type": "scale_subscribe" }`
//! - `{ "type": "print_escpos", "payload_b64": "..." }`
//! - `{ "type": "print_challan", "ticket": "WB-..." }`
//! - `{ "type": "status", "scale": "ready|alert|offline", "printer": "ready|offline" }`
//!
//! Hardware is mocked until a real RS-232/USB driver is plugged in via
//! `CRUSHER_SCALE_PORT` / `CRUSHER_PRINTER_PORT` env vars.

use std::net::SocketAddr;
use std::sync::Arc;
use std::time::Duration;

use futures_util::{SinkExt, StreamExt};
use serde::{Deserialize, Serialize};
use tokio::net::{TcpListener, TcpStream};
use tokio::sync::{broadcast, RwLock};
use tokio_tungstenite::accept_async;
use tracing::{info, warn};

pub const BRIDGE_ADDR: &str = "127.0.0.1:8898";

#[derive(Debug, Clone, Serialize, Deserialize)]
#[serde(tag = "type", rename_all = "snake_case")]
pub enum BridgeMessage {
  ScaleReading { kg: f64, stable: bool },
  ScaleSubscribe,
  PrintEscpos { payload_b64: String },
  PrintChallan { ticket: String },
  Status {
    scale: String,
    printer: String,
  },
  Ack { ok: bool, message: String },
  Error { message: String },
}

#[derive(Debug, Clone)]
pub struct BridgeState {
  pub last_kg: f64,
  pub scale_status: String,
  pub printer_status: String,
  pub mock: bool,
}

impl Default for BridgeState {
  fn default() -> Self {
    Self {
      last_kg: 0.0,
      scale_status: "ready".into(),
      printer_status: "ready".into(),
      mock: true,
    }
  }
}

pub struct SerialBridge {
  state: Arc<RwLock<BridgeState>>,
  tx: broadcast::Sender<BridgeMessage>,
}

impl SerialBridge {
  pub fn new() -> Self {
    let (tx, _) = broadcast::channel(64);
    Self {
      state: Arc::new(RwLock::new(BridgeState::default())),
      tx,
    }
  }

  pub async fn spawn(self: Arc<Self>) -> Result<(), Box<dyn std::error::Error + Send + Sync>> {
    let listener = TcpListener::bind(BRIDGE_ADDR).await?;
    info!(addr = BRIDGE_ADDR, "serial bridge listening");

    // Mock scale ticker — emits stable readings for console Enter capture.
    let mock = self.clone();
    tokio::spawn(async move {
      let mut tick = 0u64;
      loop {
        tokio::time::sleep(Duration::from_secs(2)).await;
        let mut st = mock.state.write().await;
        if st.mock {
          // Gentle sine around 12–14 t for demo tippers.
          tick += 1;
          let kg = 12_500.0 + ((tick as f64) * 0.4).sin() * 250.0;
          st.last_kg = (kg * 1000.0).round() / 1000.0;
          let msg = BridgeMessage::ScaleReading {
            kg: st.last_kg,
            stable: tick % 3 == 0,
          };
          let _ = mock.tx.send(msg);
        }
      }
    });

    loop {
      let (stream, peer) = listener.accept().await?;
      let this = self.clone();
      tokio::spawn(async move {
        if let Err(e) = this.handle_client(stream, peer).await {
          warn!(?peer, error = %e, "bridge client ended");
        }
      });
    }
  }

  async fn handle_client(
    &self,
    stream: TcpStream,
    peer: SocketAddr,
  ) -> Result<(), Box<dyn std::error::Error + Send + Sync>> {
    info!(?peer, "bridge client connected");
    let ws = accept_async(stream).await?;
    let (mut write, mut read) = ws.split();
    let mut rx = self.tx.subscribe();

    // Hello status.
    {
      let st = self.state.read().await;
      let hello = BridgeMessage::Status {
        scale: st.scale_status.clone(),
        printer: st.printer_status.clone(),
      };
      write
        .send(tokio_tungstenite::tungstenite::Message::Text(
          serde_json::to_string(&hello)?.into(),
        ))
        .await?;
    }

    loop {
      tokio::select! {
        incoming = read.next() => {
          match incoming {
            Some(Ok(tokio_tungstenite::tungstenite::Message::Text(text))) => {
              let reply = self.dispatch(&text).await;
              write.send(tokio_tungstenite::tungstenite::Message::Text(
                serde_json::to_string(&reply)?.into()
              )).await?;
            }
            Some(Ok(tokio_tungstenite::tungstenite::Message::Close(_))) | None => break,
            Some(Ok(_)) => {}
            Some(Err(e)) => return Err(e.into()),
          }
        }
        Ok(msg) = rx.recv() => {
          write.send(tokio_tungstenite::tungstenite::Message::Text(
            serde_json::to_string(&msg)?.into()
          )).await?;
        }
      }
    }
    Ok(())
  }

  async fn dispatch(&self, text: &str) -> BridgeMessage {
    let parsed: Result<BridgeMessage, _> = serde_json::from_str(text);
    match parsed {
      Ok(BridgeMessage::ScaleSubscribe) => {
        let st = self.state.read().await;
        BridgeMessage::ScaleReading {
          kg: st.last_kg,
          stable: true,
        }
      }
      Ok(BridgeMessage::PrintEscpos { payload_b64 }) => {
        // Mock ESC/POS sink — real path would open CRUSHER_PRINTER_PORT.
        info!(len = payload_b64.len(), "ESC/POS print (mock)");
        BridgeMessage::Ack {
          ok: true,
          message: "printed (mock)".into(),
        }
      }
      Ok(BridgeMessage::PrintChallan { ticket }) => {
        info!(%ticket, "challan print (mock ESC/POS)");
        BridgeMessage::Ack {
          ok: true,
          message: format!("challan {ticket} printed (mock)"),
        }
      }
      Ok(other) => BridgeMessage::Ack {
        ok: true,
        message: format!("ignored {:?}", other),
      },
      Err(e) => BridgeMessage::Error {
        message: e.to_string(),
      },
    }
  }

  pub async fn last_kg(&self) -> f64 {
    self.state.read().await.last_kg
  }
}
