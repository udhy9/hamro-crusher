#!/usr/bin/env node
/**
 * Standalone mock for ws://127.0.0.1:8898 when not running inside Tauri.
 * Mirrors the Rust SerialBridge protocol for browser/Drupal integration tests.
 */
import { createServer } from 'node:http';
import { WebSocketServer } from 'node:ws';

const PORT = 8898;
const clients = new Set();
let kg = 12500;

const server = createServer();
const wss = new WebSocketServer({ server });

function broadcast(obj) {
  const data = JSON.stringify(obj);
  for (const c of clients) {
    if (c.readyState === 1) c.send(data);
  }
}

wss.on('connection', (ws) => {
  clients.add(ws);
  ws.send(JSON.stringify({ type: 'status', scale: 'ready', printer: 'ready' }));
  ws.on('message', (buf) => {
    let msg;
    try {
      msg = JSON.parse(String(buf));
    } catch {
      ws.send(JSON.stringify({ type: 'error', message: 'invalid json' }));
      return;
    }
    if (msg.type === 'scale_subscribe') {
      ws.send(JSON.stringify({ type: 'scale_reading', kg, stable: true }));
    } else if (msg.type === 'print_escpos' || msg.type === 'print_challan') {
      ws.send(JSON.stringify({ type: 'ack', ok: true, message: 'printed (mock)' }));
    } else {
      ws.send(JSON.stringify({ type: 'ack', ok: true, message: 'ignored' }));
    }
  });
  ws.on('close', () => clients.delete(ws));
});

setInterval(() => {
  kg = 12500 + Math.sin(Date.now() / 2000) * 250;
  kg = Math.round(kg * 1000) / 1000;
  broadcast({ type: 'scale_reading', kg, stable: Math.random() > 0.6 });
}, 2000);

server.listen(PORT, '127.0.0.1', () => {
  console.log(`mock serial bridge ws://127.0.0.1:${PORT}`);
});
