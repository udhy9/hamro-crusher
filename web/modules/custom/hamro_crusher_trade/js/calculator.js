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

  function paint(form) {
    const pricing = mode(form);
    const trips = num(form, 'trips');
    const rate = num(form, 'rate');
    const capacity = num(form, 'vehicle_cft');
    const manual = num(form, 'manual_cft');
    const pieces = num(form, 'pieces');
    const discount = num(form, 'discount');
    const vat = form.querySelector('[name="vat"]')?.checked;
    let quantity = trips;
    let unit = 'trip';
    if (pricing === 'piece') {
      quantity = pieces;
      unit = 'piece';
    }
    else if (pricing === 'cft') {
      quantity = manual > 0 ? manual : trips * capacity;
      unit = 'CFT';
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
      out.textContent = money + ' · ' + quantity.toLocaleString('en-IN', { maximumFractionDigits: 3 }) + ' ' + unit;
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

  Drupal.behaviors.hamroTradeCalculator = {
    attach(context) {
      once('hamro-trade', '[data-trade-form]', context).forEach((form) => {
        form.addEventListener('input', () => paint(form));
        form.addEventListener('change', () => {
          syncFleet(form);
          paint(form);
        });
        syncFleet(form);
        paint(form);
      });
    },
  };
})(Drupal, once);
