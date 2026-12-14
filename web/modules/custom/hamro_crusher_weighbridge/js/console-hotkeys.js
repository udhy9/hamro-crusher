/**
 * @file
 * Keyboard-first weighbridge console.
 *
 * Alt+N  — new ticket
 * Enter  — capture scale weight into focused Gross/Tare field
 * Ctrl+P — print challan (dispatch print event)
 */
(function (Drupal, drupalSettings, once) {
  'use strict';

  function captureScale(targetInput) {
    // Prefer live desktop WS reading when available.
    if (typeof window.__crusherLastScaleKg === 'number' && targetInput) {
      targetInput.value = window.__crusherLastScaleKg;
      targetInput.dispatchEvent(new Event('input', { bubbles: true }));
      targetInput.dispatchEvent(new Event('change', { bubbles: true }));
      const status = document.querySelector('[data-wb-scale-status]');
      if (status) {
        const label = status.querySelector('[data-wb-scale-label]');
        const text = 'Scale ' + window.__crusherLastScaleKg + ' kg';
        if (label) {
          label.textContent = text;
        }
        else {
          status.textContent = text;
        }
        status.dataset.state = 'ready';
      }
      return;
    }

    const conf = drupalSettings.crusherWeighbridge || {};
    if (!conf.scaleCaptureUrl) {
      return;
    }
    fetch(conf.scaleCaptureUrl, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-Token': conf.csrfToken || '',
      },
      credentials: 'same-origin',
      body: '{}',
    })
      .then((r) => r.json().then((body) => ({ ok: r.ok, body })))
      .then(({ ok, body }) => {
        if (targetInput && body.kg != null) {
          targetInput.value = body.kg;
          targetInput.dispatchEvent(new Event('input', { bubbles: true }));
          targetInput.dispatchEvent(new Event('change', { bubbles: true }));
        }
        const status = document.querySelector('[data-wb-scale-status]');
        if (status) {
          const label = status.querySelector('[data-wb-scale-label]');
          const text = body.message || (ok ? 'Captured' : 'Scale idle');
          if (label) {
            label.textContent = text;
          }
          else {
            status.textContent = text;
          }
          status.dataset.state = ok ? 'ready' : 'alert';
        }
        window.dispatchEvent(
          new CustomEvent('crusher:weighbridge', {
            detail: { state: ok ? 'ready' : 'alert', label: 'Weighbridge Scale' },
          }),
        );
      })
      .catch(() => {
        const status = document.querySelector('[data-wb-scale-status]');
        if (status) {
          const label = status.querySelector('[data-wb-scale-label]');
          if (label) {
            label.textContent = 'Scale capture failed';
          }
          else {
            status.textContent = 'Scale capture failed';
          }
          status.dataset.state = 'offline';
        }
      });
  }

  Drupal.behaviors.crusherWeighbridgeHotkeys = {
    attach(context) {
      once('wb-hotkeys', 'body', context).forEach(() => {
        document.addEventListener('keydown', (e) => {
          const conf = drupalSettings.crusherWeighbridge || {};

          // Alt+N — new ticket.
          if (e.altKey && !e.ctrlKey && !e.metaKey && e.key.toLowerCase() === 'n') {
            e.preventDefault();
            if (conf.addTicketUrl) {
              window.location.href = conf.addTicketUrl;
            }
            return;
          }

          // Ctrl+P — print challan.
          if (e.ctrlKey && !e.altKey && e.key.toLowerCase() === 'p') {
            if (!conf.canPrint) {
              return;
            }
            e.preventDefault();
            window.dispatchEvent(new CustomEvent('crusher:print-challan'));
            const printRoot = document.querySelector('[data-wb-challan]');
            if (printRoot) {
              window.print();
            }
            return;
          }

          // Enter — capture scale into active weight field.
          if (e.key === 'Enter' && !e.altKey && !e.ctrlKey && !e.metaKey) {
            const el = document.activeElement;
            if (
              el &&
              el.matches &&
              el.matches(
                'input[name*="gross_kg"], input[name*="tare_kg"], [data-wb-weight-field]',
              )
            ) {
              e.preventDefault();
              captureScale(el);
            }
          }
        });
      });

      once('wb-capture-btn', '[data-wb-action="capture-gross"]', context).forEach((btn) => {
        btn.addEventListener('click', (e) => {
          e.preventDefault();
          const input = document.querySelector('input[name*="gross_kg"]');
          captureScale(input);
        });
      });
    },
  };
})(Drupal, drupalSettings, once);
