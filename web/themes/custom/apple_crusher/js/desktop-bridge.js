/**
 * @file
 * Connects status-bar pills to the desktop serial bridge + OTA API.
 *
 * Scale/printer: ws://127.0.0.1:8898
 * OTA pill: GET /crusher/api/ota/status (+ CustomEvent crusher:ota)
 * CBMS pill: listens for crusher:cbms (unchanged from Phase 2)
 */
(function (Drupal, drupalSettings, once) {
  'use strict';

  function setPill(key, state, label) {
    const pill = document.querySelector('[data-ac-pill="' + key + '"]');
    if (!pill) {
      return;
    }
    pill.classList.remove(
      'ac-pill--ready',
      'ac-pill--syncing',
      'ac-pill--alert',
      'ac-pill--offline',
    );
    if (state) {
      pill.classList.add('ac-pill--' + state);
    }
    const text = pill.querySelector('[data-ac-pill-label]');
    if (text && label) {
      text.textContent = label;
    }
  }

  function connectScaleBridge() {
    const url =
      (drupalSettings.crusherDesktop && drupalSettings.crusherDesktop.bridgeUrl) ||
      'ws://127.0.0.1:8898';
    let ws;
    try {
      ws = new WebSocket(url);
    } catch (e) {
      setPill('weighbridge', 'offline', 'Weighbridge Scale');
      return;
    }

    ws.addEventListener('open', () => {
      setPill('weighbridge', 'ready', 'Weighbridge Scale');
      ws.send(JSON.stringify({ type: 'scale_subscribe' }));
    });
    ws.addEventListener('close', () => setPill('weighbridge', 'offline', 'Weighbridge Scale'));
    ws.addEventListener('error', () => setPill('weighbridge', 'alert', 'Weighbridge Scale'));
    ws.addEventListener('message', (ev) => {
      let msg;
      try {
        msg = JSON.parse(ev.data);
      } catch {
        return;
      }
      if (msg.type === 'scale_reading') {
        window.__crusherLastScaleKg = msg.kg;
        // Feed weighbridge ScaleBridge state via optional Drupal endpoint later;
        // for now expose for console Enter capture.
        setPill(
          'weighbridge',
          msg.stable ? 'ready' : 'syncing',
          msg.stable ? 'Scale ' + msg.kg + ' kg' : 'Scale …',
        );
        window.dispatchEvent(
          new CustomEvent('crusher:weighbridge', {
            detail: { state: msg.stable ? 'ready' : 'syncing', label: 'Weighbridge Scale', kg: msg.kg },
          }),
        );
      }
      if (msg.type === 'status') {
        setPill('weighbridge', msg.scale === 'ready' ? 'ready' : 'alert', 'Weighbridge Scale');
      }
    });

    // Override console capture to prefer live WS kg.
    window.addEventListener('crusher:print-challan', () => {
      if (ws && ws.readyState === 1) {
        ws.send(JSON.stringify({ type: 'print_challan', ticket: 'active' }));
      }
    });
  }

  function pollOta() {
    const endpoint =
      (drupalSettings.crusherDesktop && drupalSettings.crusherDesktop.otaStatusUrl) ||
      '/crusher/api/ota/status';
    fetch(endpoint, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then((r) => (r.ok ? r.json() : null))
      .then((data) => {
        if (!data) {
          return;
        }
        if (data.update_available) {
          setPill('ota', 'alert', 'Update Available');
          window.dispatchEvent(
            new CustomEvent('crusher:ota', {
              detail: { state: 'alert', label: 'Update Available', data },
            }),
          );
        } else {
          setPill('ota', 'ready', 'OTA Update');
        }
      })
      .catch(() => {
        /* silent — desktop may not have module enabled yet */
      });
  }

  Drupal.behaviors.appleCrusherDesktopBridge = {
    attach(context) {
      once('ac-desktop-bridge', 'body', context).forEach(() => {
        connectScaleBridge();
        pollOta();
        window.setInterval(pollOta, 60000);
        window.addEventListener('crusher:ota', (e) => {
          const d = e.detail || {};
          setPill('ota', d.state || 'ready', d.label || 'OTA Update');
        });
      });
    },
  };
})(Drupal, drupalSettings, once);
