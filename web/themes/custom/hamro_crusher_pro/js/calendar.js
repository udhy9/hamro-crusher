(function (Drupal, drupalSettings) {
  const pack = drupalSettings.hamroCalendar || { epoch: '1943-04-14', months: [], days: {} };
  const adMonths = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  const bsNp = ['बैशाख', 'जेठ', 'असार', 'साउन', 'भदौ', 'असोज', 'कात्तिक', 'मंसिर', 'पुष', 'माघ', 'फागुन', 'चैत'];
  const dowEn = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  const dowNp = ['आइत', 'सोम', 'मंगल', 'बुध', 'बिहि', 'शुक्र', 'शनि'];
  let popover;
  let activeInput = null;
  let view = { year: 2083, month: 8 };

  function mode() {
    return document.documentElement.getAttribute('data-calendar') === 'ad' ? 'ad' : 'bs';
  }

  function uiLang() {
    return document.documentElement.getAttribute('data-lang') === 'np' ? 'np' : 'en';
  }

  function digits(value) {
    const text = String(value);
    if (uiLang() !== 'np') {
      return text;
    }
    return text.replace(/\d/g, (digit) => '०१२३४५६७८९'[digit]);
  }

  function utc(year, month, day) {
    return Date.UTC(year, month - 1, day);
  }

  function isoFromUtc(ms) {
    const date = new Date(ms);
    const y = date.getUTCFullYear();
    const m = String(date.getUTCMonth() + 1).padStart(2, '0');
    const d = String(date.getUTCDate()).padStart(2, '0');
    return y + '-' + m + '-' + d;
  }

  function parseIso(iso) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || '');
    if (!match) {
      return null;
    }
    return { year: Number(match[1]), month: Number(match[2]), day: Number(match[3]) };
  }

  function daysInBs(year, month) {
    const row = pack.days[String(year)];
    return row ? row[month - 1] : 30;
  }

  function adToBs(iso) {
    const ad = parseIso(iso);
    const epoch = parseIso(pack.epoch);
    if (!ad || !epoch) {
      return null;
    }
    let left = Math.round((utc(ad.year, ad.month, ad.day) - utc(epoch.year, epoch.month, epoch.day)) / 86400000);
    let year = 2000;
    while (pack.days[String(year)] && left >= pack.days[String(year)].reduce((sum, days) => sum + days, 0)) {
      left -= pack.days[String(year)].reduce((sum, days) => sum + days, 0);
      year += 1;
    }
    const row = pack.days[String(year)];
    if (!row) {
      return null;
    }
    let month = 1;
    for (let index = 0; index < row.length; index += 1) {
      if (left < row[index]) {
        month = index + 1;
        break;
      }
      left -= row[index];
    }
    return { year: year, month: month, day: left + 1 };
  }

  function bsToAd(year, month, day) {
    const epoch = parseIso(pack.epoch);
    if (!epoch || !pack.days[String(year)]) {
      return '';
    }
    let total = 0;
    for (let y = 2000; y < year; y += 1) {
      if (!pack.days[String(y)]) {
        return '';
      }
      total += pack.days[String(y)].reduce((sum, days) => sum + days, 0);
    }
    for (let m = 1; m < month; m += 1) {
      total += daysInBs(year, m);
    }
    total += day - 1;
    return isoFromUtc(utc(epoch.year, epoch.month, epoch.day) + total * 86400000);
  }

  function label(iso) {
    if (!iso) {
      return '';
    }
    const ad = parseIso(iso);
    if (!ad) {
      return iso;
    }
    if (mode() === 'ad') {
      return ad.day + ' ' + adMonths[ad.month - 1] + ' ' + ad.year;
    }
    const bs = adToBs(iso);
    if (!bs) {
      return iso;
    }
    const month = uiLang() === 'np' ? bsNp[bs.month - 1] : (pack.months[bs.month - 1] || '');
    return digits(bs.day) + ' ' + month + ' ' + digits(bs.year);
  }

  function timed(input) {
    return input.dataset.hcTime === '1';
  }

  function fieldLabel(input) {
    const item = input.closest('.form-item, label');
    const label = item ? item.querySelector('label') : null;
    return ((label ? label.textContent : '') + ' ' + (input.getAttribute('aria-label') || '')).toLowerCase();
  }

  function isDateField(input) {
    if (!input || input.disabled || input.type === 'hidden' || input.type === 'checkbox' || input.type === 'radio' || input.type === 'submit' || input.type === 'button') {
      return false;
    }
    if (input.dataset.hcDate === '1' || input.classList.contains('hc-date-input')) {
      return true;
    }
    if (input.type === 'date' || input.type === 'datetime-local') {
      return true;
    }
    if (input.closest('.js-form-type-datetime, .js-form-type-date')) {
      return true;
    }
    const name = input.getAttribute('name') || '';
    if (/paid_at|expiry|(?:^|\[|_)date(?:_|\]|$)|(?:^|\[)(?:from|to)(?:\]|$)/i.test(name)) {
      return true;
    }
    const label = fieldLabel(input).trim();
    return /date and time/.test(label) || /^date\b/.test(label);
  }

  function clock() {
    if (!popover || !activeInput || !timed(activeInput)) {
      return '';
    }
    return popover.querySelector('[data-cal-hour]').value + ':' + popover.querySelector('[data-cal-minute]').value;
  }

  function paintInput(input) {
    const iso = input.dataset.iso || '';
    const time = input.dataset.time || '';
    const text = iso ? label(iso) : '';
    input.value = text ? (time ? text + ' ' + time : text) : (input.getAttribute('data-placeholder') || input.getAttribute('aria-label') || '');
  }

  function floorIso() {
    if (!activeInput || !activeInput.form) {
      return '';
    }
    const limited = activeInput.name === 'to' || activeInput.hasAttribute('data-range-end');
    if (!limited) {
      return '';
    }
    const from = activeInput.form.querySelector('[name="from"]');
    return from && from.dataset.iso ? from.dataset.iso : '';
  }

  function ensurePopover() {
    if (popover) {
      return popover;
    }
    popover = document.createElement('div');
    popover.className = 'hc-picker';
    popover.hidden = true;
    popover.innerHTML = '<div class="hc-picker-bar"><button type="button" data-cal-prev aria-label="Previous">‹</button><strong data-cal-title></strong><button type="button" data-cal-next aria-label="Next">›</button></div><div class="hc-cal" data-cal-grid></div><div class="hc-cal-time" data-cal-time hidden><span>Time</span><select data-cal-hour></select><select data-cal-minute></select></div>';
    const hour = popover.querySelector('[data-cal-hour]');
    const minute = popover.querySelector('[data-cal-minute]');
    for (let h = 0; h < 24; h += 1) {
      hour.add(new Option(String(h).padStart(2, '0'), String(h).padStart(2, '0')));
    }
    for (let m = 0; m < 60; m += 5) {
      minute.add(new Option(String(m).padStart(2, '0'), String(m).padStart(2, '0')));
    }
    document.body.appendChild(popover);
    popover.addEventListener('change', () => {
      if (activeInput && activeInput.dataset.iso && timed(activeInput)) {
        activeInput.dataset.time = clock();
        paintInput(activeInput);
      }
    });
    popover.addEventListener('click', (event) => {
      event.stopPropagation();
      if (event.target.closest('[data-cal-prev]')) {
        shift(-1);
      }
      else if (event.target.closest('[data-cal-next]')) {
        shift(1);
      }
      const day = event.target.closest('[data-cal-day]');
      if (day && activeInput && !day.classList.contains('is-disabled')) {
        commit(day.getAttribute('data-cal-day'));
      }
    });
    return popover;
  }

  function commit(iso) {
    activeInput.dataset.iso = iso;
    if (timed(activeInput)) {
      activeInput.dataset.time = clock();
    }
    paintInput(activeInput);
    if ((activeInput.name === 'from' || activeInput.hasAttribute('data-range-start')) && activeInput.form) {
      const to = activeInput.form.querySelector('[name="to"]');
      if (to && to.dataset.iso && to.dataset.iso < iso) {
        to.dataset.iso = iso;
        paintInput(to);
      }
    }
    popover.hidden = true;
    activeInput.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function shift(delta) {
    if (mode() === 'ad') {
      const date = new Date(Date.UTC(view.year, view.month - 1 + delta, 1));
      view = { year: date.getUTCFullYear(), month: date.getUTCMonth() + 1 };
    }
    else {
      let month = view.month + delta;
      let year = view.year;
      if (month < 1) {
        month = 12;
        year -= 1;
      }
      if (month > 12) {
        month = 1;
        year += 1;
      }
      view = { year: year, month: month };
    }
    draw();
  }

  function draw() {
    const box = ensurePopover();
    const title = box.querySelector('[data-cal-title]');
    const grid = box.querySelector('[data-cal-grid]');
    const today = new Date();
    const todayIso = isoFromUtc(Date.UTC(today.getFullYear(), today.getMonth(), today.getDate()));
    const selected = activeInput ? activeInput.dataset.iso : '';
    const names = uiLang() === 'np' ? dowNp : dowEn;
    const minimum = floorIso();
    let html = names.map((name) => '<span class="dow">' + name + '</span>').join('');
    if (mode() === 'ad') {
      title.textContent = adMonths[view.month - 1] + ' ' + view.year;
      const first = new Date(Date.UTC(view.year, view.month - 1, 1)).getUTCDay();
      const count = new Date(Date.UTC(view.year, view.month, 0)).getUTCDate();
      html += '<span class="pad"></span>'.repeat(first);
      for (let day = 1; day <= count; day += 1) {
        const iso = isoFromUtc(utc(view.year, view.month, day));
        html += dayCell(String(day), iso, iso === selected, iso === todayIso, minimum !== '' && iso < minimum, '');
      }
    }
    else {
      const monthName = uiLang() === 'np' ? bsNp[view.month - 1] : (pack.months[view.month - 1] || '');
      title.textContent = monthName + ' ' + digits(view.year);
      const anchor = bsToAd(view.year, view.month, 1);
      const first = anchor ? new Date(anchor + 'T00:00:00Z').getUTCDay() : 0;
      html += '<span class="pad"></span>'.repeat(first);
      const count = daysInBs(view.year, view.month);
      for (let day = 1; day <= count; day += 1) {
        const iso = bsToAd(view.year, view.month, day);
        const ad = parseIso(iso);
        html += dayCell(digits(day), iso, iso === selected, iso === todayIso, minimum !== '' && iso < minimum, ad ? String(ad.day) : '');
      }
    }
    grid.innerHTML = html;
  }

  function dayCell(day, iso, selected, today, disabled, sub) {
    const classes = (selected ? ' is-selected' : '') + (today ? ' is-today' : '') + (disabled ? ' is-disabled' : '');
    const attr = disabled ? '' : ' data-cal-day="' + iso + '"';
    const under = sub ? '<small>' + sub + '</small>' : '';
    return '<button type="button" class="hc-day' + classes + '"' + attr + '><b>' + day + '</b>' + under + '</button>';
  }

  function open(input) {
    activeInput = input;
    const iso = input.dataset.iso || isoFromUtc(Date.UTC(new Date().getFullYear(), new Date().getMonth(), new Date().getDate()));
    if (mode() === 'bs') {
      const bs = adToBs(iso);
      view = bs ? { year: bs.year, month: bs.month } : { year: 2083, month: 8 };
    }
    else {
      const ad = parseIso(iso);
      view = ad ? { year: ad.year, month: ad.month } : { year: new Date().getFullYear(), month: new Date().getMonth() + 1 };
    }
    const box = ensurePopover();
    const timeRow = box.querySelector('[data-cal-time]');
    timeRow.hidden = !timed(input);
    const stored = (input.dataset.time || '00:00').split(':');
    box.querySelector('[data-cal-hour]').value = stored[0] || '00';
    const snapped = String(Math.min(55, Math.round(Number(stored[1] || 0) / 5) * 5)).padStart(2, '0');
    box.querySelector('[data-cal-minute]').value = snapped;
    draw();
    const rect = input.getBoundingClientRect();
    box.hidden = false;
    box.style.top = (window.scrollY + rect.bottom + 6) + 'px';
    box.style.left = Math.max(8, Math.min(window.scrollX + rect.left, window.scrollX + window.innerWidth - 340)) + 'px';
  }

  function upgrade(input) {
    if (input.dataset.hcReady === '1' || input.closest('.hc-picker')) {
      return;
    }
    input.dataset.hcReady = '1';
    const stamp = (input.value || '').trim().match(/^(\d{4}-\d{2}-\d{2})(?:[ T](\d{2}):(\d{2}))?/);
    input.dataset.iso = stamp ? stamp[1] : (input.dataset.iso || '');
    if (stamp && stamp[2]) {
      input.dataset.time = stamp[2] + ':' + stamp[3];
      input.dataset.hcTime = '1';
    }
    if (input.type === 'datetime-local' || input.dataset.hcTime === '1' || /time/.test(fieldLabel(input)) || /paid_at/.test(input.getAttribute('name') || '')) {
      input.dataset.hcTime = '1';
    }
    const original = input.value;
    input.type = 'text';
    input.readOnly = true;
    input.classList.add('hc-date-input');
    input.setAttribute('autocomplete', 'off');
    if (input.dataset.iso || original === '') {
      paintInput(input);
    }
    else {
      input.value = original;
    }
    if (!input.parentElement.classList.contains('hc-date-wrap')) {
      const wrap = document.createElement('span');
      wrap.className = 'hc-date-wrap';
      input.parentNode.insertBefore(wrap, input);
      wrap.appendChild(input);
      const icon = document.createElement('button');
      icon.type = 'button';
      icon.className = 'hc-date-icon';
      icon.setAttribute('aria-label', 'Open calendar');
      icon.textContent = '📅';
      icon.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        open(input);
      });
      wrap.appendChild(icon);
    }
    input.addEventListener('click', () => open(input));
    input.addEventListener('focus', () => open(input));
    input.addEventListener('keydown', (event) => {
      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        open(input);
      }
    });
  }

  function repaint() {
    document.querySelectorAll('.hc-date-input').forEach(paintInput);
    if (popover && !popover.hidden) {
      draw();
    }
  }

  Drupal.behaviors.hamroCalendar = {
    attach(context) {
      const scope = context && context.querySelectorAll ? context : document;
      const fields = new Set();
      if (scope.matches && scope.matches('input') && isDateField(scope)) {
        fields.add(scope);
      }
      scope.querySelectorAll('input').forEach((input) => {
        if (isDateField(input)) {
          fields.add(input);
        }
      });
      fields.forEach(upgrade);
    },
  };

  document.addEventListener('submit', (event) => {
    if (!event.target || !event.target.querySelectorAll) {
      return;
    }
    event.target.querySelectorAll('.hc-date-input').forEach((input) => {
      if (input.name === 'to' && input.form) {
        const from = input.form.querySelector('[name="from"]');
        if (from && from.dataset.iso && input.dataset.iso && input.dataset.iso < from.dataset.iso) {
          input.dataset.iso = from.dataset.iso;
        }
      }
      const time = input.dataset.time || '';
      input.value = time ? (input.dataset.iso || '') + ' ' + time : (input.dataset.iso || '');
    });
  }, true);

  document.addEventListener('click', (event) => {
    if (!popover || popover.hidden) {
      return;
    }
    if (event.target.closest('.hc-picker, .hc-date-input, .hc-date-icon, .hc-date-wrap')) {
      return;
    }
    popover.hidden = true;
  });

  document.addEventListener('hc-calendar', repaint);
  document.addEventListener('hc-lang', repaint);
})(Drupal, drupalSettings);
