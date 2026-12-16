(function () {
  const pills = ['tipper', 'nissan', 'excavator', 'crusher', 'loader', 'cash', 'qr', 'cheque', 'credit', 'advance', 'pending', 'cleared', 'bounced', 'diesel', 'petrol', 'overdue', 'running', 'parked', 'outward', 'inward', 'printed', 'hired', 'own'];

  function cellText(cell) {
    return (cell.textContent || '').replace(/\s+/g, ' ').trim();
  }

  function parseValue(text) {
    const raw = text.trim();
    const cft = raw.match(/^([\d,]+(?:\.\d+)?)\s*cft$/i);
    if (cft) {
      return { kind: 'num', value: parseFloat(cft[1].replace(/,/g, '')) };
    }
    const money = raw.replace(/रू/g, '').replace(/npr/ig, '').replace(/,/g, '').trim();
    if ((/रू|npr/i.test(raw) || /^[-+]?\d+(\.\d+)?$/.test(money)) && /^[-+]?\d+(\.\d+)?$/.test(money)) {
      return { kind: 'num', value: parseFloat(money) };
    }
    const bs = raw.match(/\b(20\d{2})[/-](\d{1,2})[/-](\d{1,2})\b/);
    if (bs && Number(bs[1]) >= 2040) {
      return { kind: 'num', value: (Number(bs[1]) * 10000) + (Number(bs[2]) * 100) + Number(bs[3]) };
    }
    const ad = raw.match(/\b(\d{4})-(\d{2})-(\d{2})\b/);
    if (ad && Number(ad[1]) >= 1990 && Number(ad[1]) <= 2100) {
      return { kind: 'num', value: Date.parse(ad[0]) || 0 };
    }
    return { kind: 'text', value: raw.toLowerCase() };
  }

  function paint(table) {
    table.querySelectorAll('tbody td').forEach((cell) => {
      if (cell.querySelector('a, time, .hc-badge, .hc-row-action')) {
        if (!cell.querySelector('a, .hc-badge') && parseValue(cellText(cell)).kind === 'num') {
          cell.classList.add('hc-num');
        }
        return;
      }
      const text = cellText(cell);
      const parsed = parseValue(text);
      if (parsed.kind === 'num') {
        cell.classList.add('hc-num');
      }
      if (pills.includes(text.toLowerCase())) {
        const name = text.toLowerCase().replace(/\s+/g, '-');
        cell.innerHTML = '<span class="hc-badge is-' + name + '">' + text + '</span>';
      }
    });
  }

  function sortRows(table, index, direction) {
    const body = table.tBodies[0];
    if (!body) {
      return;
    }
    const rows = Array.from(body.rows).filter((row) => !row.classList.contains('hc-dt-empty'));
    rows.sort((a, b) => {
      const left = parseValue(cellText(a.cells[index] || a));
      const right = parseValue(cellText(b.cells[index] || b));
      let result = 0;
      if (left.kind === 'num' && right.kind === 'num') {
        result = left.value - right.value;
      }
      else {
        result = String(left.value).localeCompare(String(right.value));
      }
      return direction === 'asc' ? result : -result;
    });
    rows.forEach((row) => body.appendChild(row));
  }

  function bind(table) {
    if (table.dataset.ready === '1') {
      return;
    }
    table.dataset.ready = '1';
    paint(table);
    const wrap = table.closest('[data-hamro-table]');
    if (wrap && wrap.dataset.ready !== '1') {
      wrap.dataset.ready = '1';
      wireToolbar(table, wrap);
    }
    table.querySelectorAll('thead [data-sort]').forEach((button, index) => {
      button.addEventListener('click', () => {
        const next = button.dataset.dir === 'asc' ? 'desc' : 'asc';
        table.querySelectorAll('thead [data-sort]').forEach((other) => {
          other.dataset.dir = '';
          other.classList.remove('is-asc', 'is-desc');
        });
        button.dataset.dir = next;
        button.classList.add(next === 'asc' ? 'is-asc' : 'is-desc');
        sortRows(table, index, next);
      });
    });
  }

  function wireToolbar(table, wrap) {
    const search = wrap.querySelector('[data-dt-search]');
    if (search) {
      search.addEventListener('input', () => {
        const query = search.value.trim().toLowerCase();
        table.querySelectorAll('tbody tr').forEach((row) => {
          if (row.classList.contains('hc-dt-empty')) {
            return;
          }
          row.hidden = query !== '' && !row.textContent.toLowerCase().includes(query);
        });
      });
    }
    const csv = wrap.querySelector('[data-dt-csv]');
    if (csv) {
      csv.addEventListener('click', () => exportCsv(table));
    }
    adoptAdd(wrap.querySelector('[data-dt-add]'));
  }

  function adoptAdd(slot) {
    if (!slot || slot.dataset.bound === '1') {
      return;
    }
    if (slot.getAttribute('href') && !slot.hasAttribute('hidden')) {
      slot.dataset.bound = '1';
      return;
    }
    const link = document.querySelector('#block-hamro-crusher-pro-local-actions a, ul.action-links a, a.button-action');
    if (!link || !link.getAttribute('href')) {
      return;
    }
    slot.dataset.bound = '1';
    slot.href = link.getAttribute('href');
    const label = (link.textContent || '').replace(/\s+/g, ' ').trim();
    slot.textContent = label.indexOf('+') === 0 ? label : '+ ' + label;
    slot.hidden = false;
    const block = document.getElementById('block-hamro-crusher-pro-local-actions') || link.closest('.menu-local-actions, ul');
    if (block) {
      block.hidden = true;
      block.style.display = 'none';
    }
  }

  function exportCsv(table) {
    const lines = [];
    const headers = Array.from(table.querySelectorAll('thead th')).map((cell) => csvCell(cellText(cell)));
    if (headers.length) {
      lines.push(headers.join(','));
    }
    table.querySelectorAll('tbody tr').forEach((row) => {
      if (row.hidden || row.classList.contains('hc-dt-empty')) {
        return;
      }
      lines.push(Array.from(row.cells).map((cell) => csvCell(cellText(cell))).join(','));
    });
    const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = 'hamro-crusher.csv';
    anchor.click();
    URL.revokeObjectURL(url);
  }

  function csvCell(value) {
    return '"' + value.replace(/"/g, '""') + '"';
  }

  let csrfToken = '';

  function sessionToken() {
    if (csrfToken) {
      return Promise.resolve(csrfToken);
    }
    return fetch('/session/token', { credentials: 'same-origin' }).then((response) => response.text()).then((text) => {
      csrfToken = text.trim();
      return csrfToken;
    });
  }

  function closeRate(button, text) {
    button.textContent = text;
    button.classList.remove('is-editing');
  }

  function commitRate(button, input, previous) {
    if (button.dataset.saving === '1') {
      return;
    }
    const rate = Math.max(0, Math.round(Number(input.value)));
    if (!Number.isFinite(rate)) {
      closeRate(button, previous);
      return;
    }
    if (String(rate) === String(button.dataset.rate || '')) {
      closeRate(button, previous);
      return;
    }
    button.dataset.saving = '1';
    sessionToken().then((token) => fetch('/crusher/materials/' + button.dataset.id + '/rate', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': token,
      },
      body: JSON.stringify({ rate: rate }),
    })).then((response) => {
      if (!response.ok) {
        throw new Error('rate');
      }
      return response.json();
    }).then((payload) => {
      button.dataset.rate = String(payload.rate);
      closeRate(button, payload.label || previous);
    }).catch(() => {
      closeRate(button, previous);
    }).finally(() => {
      delete button.dataset.saving;
    });
  }

  document.addEventListener('click', (event) => {
    const button = event.target.closest ? event.target.closest('[data-material-rate]') : null;
    if (!button || button.classList.contains('is-editing')) {
      return;
    }
    event.preventDefault();
    const previous = button.textContent.trim();
    const input = document.createElement('input');
    input.type = 'number';
    input.step = '1';
    input.min = '0';
    input.inputMode = 'numeric';
    input.className = 'hc-rate-input';
    input.value = button.dataset.rate || '0';
    button.classList.add('is-editing');
    button.textContent = '';
    button.appendChild(input);
    input.focus();
    input.select();
    input.addEventListener('keydown', (keyEvent) => {
      if (keyEvent.key === 'Enter') {
        keyEvent.preventDefault();
        input.blur();
      }
      else if (keyEvent.key === 'Escape') {
        keyEvent.preventDefault();
        input.dataset.skip = '1';
        closeRate(button, previous);
      }
    });
    input.addEventListener('blur', () => {
      if (input.dataset.skip === '1') {
        return;
      }
      commitRate(button, input, previous);
    });
  });

  document.querySelectorAll('table.hc-table').forEach(bind);
})();
