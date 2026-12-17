(function (Drupal, once) {
  function token() {
    return fetch('/session/token', { credentials: 'same-origin' }).then((response) => response.text()).then((text) => text.trim());
  }

  function openModal(id) {
    const modal = document.getElementById(id);
    if (modal) {
      modal.classList.remove('is-closed');
    }
  }

  let stockId = 0;

  Drupal.behaviors.hamroStock = {
    attach(context) {
      if (!once('hc-stock', 'html', context).length) {
        return;
      }
      document.addEventListener('click', (event) => {
        const add = event.target.closest ? event.target.closest('[data-add-stock]') : null;
        if (add) {
          event.preventDefault();
          stockId = add.getAttribute('data-id');
          const title = document.querySelector('[data-stock-title]');
          if (title) {
            title.textContent = add.getAttribute('data-name') + ' · ' + add.getAttribute('data-unit');
          }
          openModal('hc-stock-modal');
          return;
        }
        const reason = event.target.closest ? event.target.closest('[data-stock-reason]') : null;
        if (reason) {
          const note = document.querySelector('[data-stock-note]');
          if (note) {
            note.value = reason.getAttribute('data-stock-reason');
          }
          return;
        }
        const save = event.target.closest ? event.target.closest('[data-stock-save]') : null;
        if (save) {
          event.preventDefault();
          const qty = document.querySelector('[data-stock-qty]');
          const note = document.querySelector('[data-stock-note]');
          save.disabled = true;
          token().then((csrf) => fetch('/crusher/materials/' + stockId + '/stock', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify({ qty: qty ? qty.value : 0, reason: note ? note.value : '' }),
          })).then((response) => response.json()).then((data) => {
            if (data && data.ok) {
              window.location.reload();
              return;
            }
            save.disabled = false;
          }).catch(() => {
            save.disabled = false;
          });
          return;
        }
        const history = event.target.closest ? event.target.closest('[data-stock-history]') : null;
        if (history) {
          event.preventDefault();
          const id = history.getAttribute('data-id');
          const title = document.querySelector('[data-ledger-title]');
          const body = document.querySelector('[data-ledger-body]');
          const csv = document.querySelector('[data-ledger-csv]');
          if (title) {
            title.textContent = history.getAttribute('data-name');
          }
          if (csv) {
            csv.setAttribute('href', '/crusher/materials/' + id + '/history.csv');
          }
          if (body) {
            body.textContent = 'Loading…';
          }
          openModal('hc-ledger-modal');
          fetch('/crusher/materials/' + id + '/history', { credentials: 'same-origin' })
            .then((response) => response.json())
            .then((data) => {
              if (!body) {
                return;
              }
              const rows = (data && data.rows) || [];
              if (!rows.length) {
                body.textContent = 'No stock history yet.';
                return;
              }
              const table = document.createElement('table');
              table.className = 'hc-fin';
              table.innerHTML = '<thead><tr><th>Date BS</th><th>Date AD</th><th>Action</th><th>Change</th><th>New balance</th><th>By user</th><th>Reason</th></tr></thead>';
              const tbody = document.createElement('tbody');
              rows.forEach((row) => {
                const tr = document.createElement('tr');
                [row.date_bs, row.date_ad, row.action_type, row.qty_change, row.balance_after, row.username, row.reference].forEach((value) => {
                  const cell = document.createElement('td');
                  cell.textContent = value == null ? '' : String(value);
                  tr.appendChild(cell);
                });
                tbody.appendChild(tr);
              });
              table.appendChild(tbody);
              body.replaceChildren(table);
            });
        }
      });

      document.addEventListener('change', (event) => {
        const intent = event.target.closest ? event.target.closest('input[name="hc_intent"]') : null;
        if (!intent) {
          return;
        }
        const form = intent.closest('form');
        if (form) {
          form.classList.toggle('is-stock', intent.value === 'stock');
        }
      });

      let timer = 0;
      document.addEventListener('input', (event) => {
        const input = event.target;
        if (!input || !input.name || input.name.indexOf('name') !== 0) {
          return;
        }
        const form = input.closest('form.hc-material-form');
        const banner = form ? form.querySelector('[data-material-match]') : null;
        if (!form || !banner || form.classList.contains('is-stock')) {
          return;
        }
        window.clearTimeout(timer);
        timer = window.setTimeout(() => {
          const value = input.value.trim();
          if (value.length < 3) {
            banner.hidden = true;
            return;
          }
          fetch('/crusher/materials/similar?q=' + encodeURIComponent(value), { credentials: 'same-origin' })
            .then((response) => response.json())
            .then((data) => {
              if (!data || !data.match) {
                banner.hidden = true;
                return;
              }
              banner.hidden = false;
              banner.replaceChildren();
              const text = document.createElement('span');
              text.textContent = data.match.name + ' is already in the catalog (' + data.match.stock + ' ' + data.match.unit + '). ';
              const button = document.createElement('button');
              button.type = 'button';
              button.className = 'hc-row-action';
              button.textContent = 'Switch to Add Stock for ' + data.match.name;
              button.addEventListener('click', () => {
                const radio = form.querySelector('input[name="hc_intent"][value="stock"]');
                const select = form.querySelector('[name="hc_existing"]');
                if (radio) {
                  radio.checked = true;
                  form.classList.add('is-stock');
                }
                if (select) {
                  select.value = String(data.match.id);
                }
                banner.hidden = true;
              });
              banner.append(text, button);
            });
        }, 250);
      });
    },
  };
})(Drupal, once);
