(function (Drupal, once) {
  function num(form, name) {
    const el = form.querySelector('[name="' + name + '"]');
    const value = el ? parseFloat(el.value) : 0;
    return Number.isFinite(value) ? value : 0;
  }

  function mode(form) {
    const checked = form.querySelector('input[name="pricing_mode"]:checked');
    return checked ? checked.value : 'trip';
  }

  function setMode(form, value) {
    const radio = form.querySelector('input[name="pricing_mode"][value="' + value + '"]');
    if (!radio || radio.checked) {
      return false;
    }
    radio.checked = true;
    radio.dispatchEvent(new Event('change', { bubbles: true }));
    return true;
  }

  function rateLabel(pricing) {
    if (pricing === 'piece') {
      return 'Rate (NPR / piece)';
    }
    if (pricing === 'cft') {
      return 'Rate (NPR / CFT)';
    }
    return 'Rate (NPR / trip)';
  }

  function setFieldVisible(form, name, show) {
    const input = form.querySelector('[name="' + name + '"]');
    if (!input) {
      return;
    }
    const wrap = input.closest('.form-item, .js-form-item') || input.parentElement;
    if (wrap) {
      wrap.hidden = !show;
      wrap.style.display = show ? '' : 'none';
    }
  }

  function syncBillingFields(form) {
    const pricing = mode(form);
    setFieldVisible(form, 'trips', pricing === 'trip' || pricing === 'cft');
    setFieldVisible(form, 'vehicle_cft', pricing === 'cft');
    setFieldVisible(form, 'manual_cft', pricing === 'cft');
    setFieldVisible(form, 'pieces', pricing === 'piece');

    const rate = form.querySelector('[name="rate"]');
    if (rate) {
      const label = rate.closest('.form-item, .js-form-item')?.querySelector('label');
      if (label) {
        const required = label.querySelector('.form-required, .js-form-required');
        label.textContent = rateLabel(pricing);
        if (required) {
          label.appendChild(required);
        }
      }
      rate.setAttribute('data-rate-unit', pricing);
    }

    if ((pricing === 'trip' || pricing === 'cft') && num(form, 'trips') <= 0) {
      const trips = form.querySelector('[name="trips"]');
      if (trips) {
        trips.value = '1';
      }
    }
  }

  function unitLabel(pricing, quantity) {
    if (pricing === 'piece') {
      return 'pcs';
    }
    if (pricing === 'cft') {
      return 'CFT';
    }
    return quantity === 1 ? 'trip' : 'trips';
  }

  function paint(form) {
    syncBillingFields(form);
    const pricing = mode(form);
    const trips = num(form, 'trips');
    const rate = num(form, 'rate');
    const capacity = num(form, 'vehicle_cft');
    const manual = num(form, 'manual_cft');
    const pieces = num(form, 'pieces');
    const discount = num(form, 'discount');
    const vat = form.querySelector('[name="vat"]')?.checked;
    let quantity = trips;
    if (pricing === 'piece') {
      quantity = pieces;
    }
    else if (pricing === 'cft') {
      quantity = manual > 0 ? manual : trips * capacity;
    }
    const subtotal = Math.max(0, quantity * rate - discount);
    const vatAmount = vat ? subtotal * 0.13 : 0;
    const total = subtotal + vatAmount;
    const whole = Math.abs(total - Math.round(total)) < 0.001;
    const money = 'रू ' + total.toLocaleString('en-IN', {
      minimumFractionDigits: whole ? 0 : 2,
      maximumFractionDigits: 2,
    });
    const out = form.querySelector('[data-trade-total]');
    if (out) {
      out.textContent = money + ' · ' + quantity.toLocaleString('en-IN', { maximumFractionDigits: 3 }) + ' ' + unitLabel(pricing, quantity);
    }
    const bill = form.querySelector('[data-bill-total]');
    if (bill) {
      bill.textContent = money;
    }
    const due = form.querySelector('[data-bill-due]');
    const note = form.querySelector('[data-bill-note]');
    const wrap = form.querySelector('[data-bill-due-wrap]');
    if (due) {
      const received = num(form, 'received_amount');
      const remaining = total - received;
      const dueWhole = Math.abs(remaining - Math.round(remaining)) < 0.001;
      const formatted = 'रू ' + Math.abs(remaining).toLocaleString('en-IN', {
        minimumFractionDigits: dueWhole ? 0 : 2,
        maximumFractionDigits: 2,
      });
      due.textContent = (remaining < -0.009 ? '−' : '') + formatted;
      if (wrap) {
        wrap.classList.toggle('is-due', remaining > 0.009);
        wrap.classList.toggle('is-forward', remaining < -0.009);
      }
      if (note) {
        note.textContent = remaining < -0.009 ? 'Credit carry-forward' : '';
      }
    }
  }

  function materialMap(form) {
    const pick = form.querySelector('[data-material-pick]');
    if (!pick) {
      return {};
    }
    try {
      return JSON.parse(pick.getAttribute('data-materials') || '{}');
    }
    catch (error) {
      return {};
    }
  }

  function isBrickMaterial(row) {
    if (!row) {
      return false;
    }
    if (row.mode === 'piece' || row.type === 'itta') {
      return true;
    }
    const name = String(row.name || '').toLowerCase();
    return name.includes('brick') || name.includes('itta') || name.includes('इट्टा');
  }

  function syncMaterial(form) {
    const pick = form.querySelector('[data-material-pick]');
    if (!pick || !pick.value) {
      return;
    }
    const row = materialMap(form)[pick.value];
    if (!row) {
      return;
    }
    if (isBrickMaterial(row)) {
      setMode(form, 'piece');
    }
    else if (row.mode === 'trip' || row.mode === 'cft') {
      // Keep the operator's current billing mode unless material is piece-based.
    }
    const rate = form.querySelector('[name="rate"]');
    if (rate && Number(row.rate) > 0 && (num(form, 'rate') <= 0 || isBrickMaterial(row))) {
      rate.value = String(Math.round(Number(row.rate)));
    }
  }

  function syncFleet(form) {
    const pick = form.querySelector('[data-fleet-pick]');
    const box = form.querySelector('.hc-bhada');
    if (!pick || !box) {
      return;
    }
    let map = {};
    try {
      map = JSON.parse(pick.getAttribute('data-fleet') || '{}');
    }
    catch (error) {
      map = {};
    }
    const row = map[pick.value];
    const walk = pick.value === 'walkin';
    form.querySelectorAll('.hc-walkin').forEach((el) => {
      el.hidden = !walk;
    });
    const hired = !!(row && row.hired);
    box.classList.toggle('is-on', hired);
    const sizes = { tipper: '450', nissan: '180', tractor: '100' };
    const type = form.querySelector('[name="vehicle_type"]');
    const cft = form.querySelector('[name="vehicle_cft"]');
    if (row) {
      const plate = form.querySelector('[name="vehicle_no"]');
      if (plate && row.plate) {
        plate.value = row.plate;
      }
      if (type && row.type && type.querySelector('option[value="' + row.type + '"]')) {
        type.value = row.type;
      }
      if (cft && row.cft && Number(row.cft) > 0) {
        cft.value = row.cft;
      }
      const driver = form.querySelector('[name="driver"]');
      if (driver && row.driver) {
        driver.value = row.driver;
      }
    }
    else if (type && cft && sizes[type.value]) {
      cft.value = sizes[type.value];
    }
    if (!hired) {
      const freight = form.querySelector('[name="freight_npr"]');
      if (freight) {
        freight.value = '0';
      }
    }
  }

  function bindBillingPills(form) {
    form.querySelectorAll('input[name="pricing_mode"]').forEach((input) => {
      const item = input.closest('.form-item, .js-form-item');
      const label = item ? item.querySelector('label') : null;
      if (!label || label.dataset.hcBillingBound === '1') {
        return;
      }
      label.dataset.hcBillingBound = '1';
      label.addEventListener('click', (event) => {
        // Force the radio value + change event even when CSS clips the input.
        if (!input.checked) {
          input.checked = true;
          input.dispatchEvent(new Event('change', { bubbles: true }));
        }
        else {
          syncBillingFields(form);
          paint(form);
        }
        event.stopPropagation();
      });
    });
  }

  Drupal.behaviors.hamroTradeCalculator = {
    attach(context) {
      once('hamro-trade', '[data-trade-form]', context).forEach((form) => {
        bindBillingPills(form);
        form.addEventListener('input', () => paint(form));
        form.addEventListener('change', (event) => {
          if (event.target && event.target.getAttribute('data-material-pick') === '1') {
            syncMaterial(form);
          }
          if (event.target && event.target.name === 'pricing_mode') {
            syncBillingFields(form);
          }
          if (event.target && (event.target.name === 'fleet_pick' || event.target.name === 'vehicle_type' || event.target.hasAttribute('data-fleet-pick'))) {
            syncFleet(form);
          }
          paint(form);
        });
        syncFleet(form);
        syncMaterial(form);
        syncBillingFields(form);
        paint(form);
      });
    },
  };
})(Drupal, once);
