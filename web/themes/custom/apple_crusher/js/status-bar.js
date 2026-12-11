/**
 * @file
 * Status bar hooks: BS/AD live clock placeholder + pill state hooks.
 *
 * Full NepaliDateConverter conversion runs server-side; this client hook
 * keeps the AD clock live and exposes data attributes for desktop-shell
 * weighbridge / CBMS / OTA bridges (Phase 2–3).
 */
(function (Drupal, once) {
  'use strict';

  /**
   * Format a Date as YYYY-MM-DD HH:mm:ss (local).
   */
  function formatAd(date) {
    const pad = (n) => String(n).padStart(2, '0');
    return (
      date.getFullYear() +
      '-' +
      pad(date.getMonth() + 1) +
      '-' +
      pad(date.getDate()) +
      ' ' +
      pad(date.getHours()) +
      ':' +
      pad(date.getMinutes()) +
      ':' +
      pad(date.getSeconds())
    );
  }

  Drupal.behaviors.appleCrusherStatusBar = {
    attach(context) {
      once('ac-status-clock', '[data-ac-clock]', context).forEach((el) => {
        const adEl = el.querySelector('[data-ac-clock-ad]');
        if (!adEl) {
          return;
        }
        const tick = () => {
          adEl.textContent = 'AD ' + formatAd(new Date());
        };
        tick();
        window.setInterval(tick, 1000);
      });

      // Desktop-shell can dispatch CustomEvents to update pill states.
      once('ac-status-pills', '[data-ac-status-pills]', context).forEach((root) => {
        const setPill = (key, state, label) => {
          const pill = root.querySelector('[data-ac-pill="' + key + '"]');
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
        };

        window.addEventListener('crusher:weighbridge', (e) => {
          const d = e.detail || {};
          setPill('weighbridge', d.state || 'ready', d.label);
        });
        window.addEventListener('crusher:cbms', (e) => {
          const d = e.detail || {};
          setPill('cbms', d.state || 'ready', d.label);
        });
        window.addEventListener('crusher:ota', (e) => {
          const d = e.detail || {};
          setPill('ota', d.state || 'ready', d.label);
        });
      });
    },
  };
})(Drupal, once);
