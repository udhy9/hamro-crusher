(function () {
  const storageKey = 'hc-layout';
  const historyKey = 'hc-nav';

  function applyLayout(layout) {
    document.documentElement.classList.toggle('hc-horizontal', layout === 'horizontal');
  }

  const stored = window.localStorage.getItem(storageKey);
  const fallback = document.documentElement.getAttribute('data-layout') || 'vertical';
  applyLayout(stored || fallback);

  function readHistory() {
    try {
      const parsed = JSON.parse(window.sessionStorage.getItem(historyKey) || '');
      if (parsed && Array.isArray(parsed.stack) && Number.isInteger(parsed.index)) {
        return parsed;
      }
    }
    catch (error) {
      // A fresh session starts with an empty trail.
    }
    return { stack: [], index: -1 };
  }

  function writeHistory(state) {
    window.sessionStorage.setItem(historyKey, JSON.stringify(state));
  }

  function paintHistory(state) {
    document.querySelectorAll('[data-history="back"]').forEach((button) => {
      button.disabled = state.index <= 0;
    });
    document.querySelectorAll('[data-history="forward"]').forEach((button) => {
      button.disabled = state.index < 0 || state.index >= state.stack.length - 1;
    });
  }

  function remember() {
    const state = readHistory();
    const url = window.location.pathname + window.location.search;
    if (state.stack[state.index] === url) {
      paintHistory(state);
      return;
    }
    if (state.stack[state.index + 1] === url) {
      state.index += 1;
    }
    else if (state.stack[state.index - 1] === url) {
      state.index -= 1;
    }
    else {
      state.stack = state.stack.slice(0, state.index + 1);
      state.stack.push(url);
      state.index = state.stack.length - 1;
    }
    writeHistory(state);
    paintHistory(state);
  }

  remember();
  window.addEventListener('pageshow', remember);

  document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-history]');
    if (!button || button.disabled) {
      return;
    }
    if (button.getAttribute('data-history') === 'back') {
      window.history.back();
    }
    else {
      window.history.forward();
    }
  });

  document.addEventListener('change', (event) => {
    const choice = event.target.closest('input[name="default_layout"]');
    if (!choice) {
      return;
    }
    applyLayout(choice.value);
  });

  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!form.classList || !form.classList.contains('hc-settings-form')) {
      return;
    }
    const chosen = form.querySelector('input[name="default_layout"]:checked');
    if (chosen) {
      window.localStorage.setItem(storageKey, chosen.value);
      applyLayout(chosen.value);
    }
  });

  const copy = {
    en: {
      'sec.ops': 'Operations',
      'sec.fin': 'Finance',
      'sec.sys': 'System',
      'nav.dash': 'Dashboard',
      'nav.materials': 'Materials & rates',
      'nav.desk': 'Purchase & sales',
      'nav.yard': 'Fleet, pump & drivers',
      'nav.cash': 'Cash & credit',
      'nav.reports': 'Reports & IRD',
      'nav.settings': 'Settings',
      'tab.sale': 'Site delivery',
      'tab.purchase': 'Purchase',
      'tab.bridge': 'Weighbridge and invoices',
      'tab.fuel': 'Fuel and pump',
      'tab.service': 'Servicing and repair',
      'tab.salary': 'Driver salary and Peski',
      'tab.vehicles': 'Vehicles',
      'tab.bhada': 'Transporter Bhada',
      'tab.returns': 'Credit and debit notes',
      'tab.crush': 'Crushing and transfer',
      'tab.pumpReport': 'Pump-wise report',
      'dash.cashTitle': 'Cash vs credit',
      'dash.received': 'Cash, QR and Cheque received',
      'dash.credit': 'Credit outstanding',
      'dash.today': 'Today',
      'dash.trips': "Today's trips",
      'dash.pump': 'Pump dues',
      'field.site': 'Delivery site',
      'field.party': 'Party',
      'field.supplier': 'Supplier / quarry',
      'field.pay': 'Payment mode',
      'field.cheque': 'Cheque no.',
      'field.peski': 'Driver advance (Peski)',
      'field.driverExpense': 'Driver trip expenses',
      'set.catalog': 'Material catalog',
      'dash.tripsRange': 'Trips in range',
      'filter.today': 'Today',
      'filter.5': 'Last 5 days',
      'filter.10': 'Last 10 days',
      'filter.month': 'This Nepali month',
      'filter.custom': 'Custom',
      'filter.from': 'From',
      'filter.to': 'To',
      'filter.view': 'Filter view',
      'export.reports': 'Export Reports',
      'export.print': 'Print',
      'export.csv': 'Download CSV',
      'dash.cashLabel': 'Cash received',
      'dash.movement': 'On the yard',
      'dash.outTrips': 'Outgoing',
      'dash.inTrips': 'Incoming',
      'dash.spent': 'Spent',
      'dash.material': 'Material',
      'dash.amount': 'Amount',
      'dash.collect': 'Still to collect',
      'dash.noRows': 'No trips in this range.',
      'dash.dayTitle': 'Day details',
      'dash.pickHint': "Click a date to see only that day's trips, cash, and expenses.",
      'dash.dayEmpty': 'Nothing recorded this day.',
      'kind.sale': 'Sale',
      'kind.purchase': 'Purchase',
      'kind.fuel': 'Fuel',
      'kind.service': 'Servicing',
      'kind.repair': 'Repair',
      'kind.payroll': 'Salary',
      'kind.general': 'Expense',
      'status.paid': 'Paid',
      'status.partial': 'Partial',
      'status.credit': 'Credit',
      'dash.tripWord': 'trips in range',
      'dash.pumpShort': 'Pump',
      'dash.in': 'In',
      'dash.out': 'Out',
      'field.bhada': 'Freight / Bhada (NPR)',
      'audit.hisab': 'Copy / WhatsApp summary',
      'audit.hisabTitle': 'Daily hisab',
      'audit.copy': 'Copy',
      'audit.whatsapp': 'Send via WhatsApp',
      'audit.close': 'Close day / handover',
      'audit.closeModal': 'Close',
      'pay.all': 'All',
      'pay.cash': 'Cash',
      'pay.qr': 'QR',
      'pay.cheque': 'Cheque',
      'pay.credit': 'Credit',
      'tab.audit': 'Daily audit',
      'tab.profit': 'Profit and loss',
      'tab.daybook': 'Item daybook',
      'tab.flow': 'Cash flow',
      'tab.ledger': 'Accounts and credits',
      'dt.csv': 'CSV',
      'dt.add': '+ Add',
      'dt.search': 'Search',
      'alert.reviewed': 'Reviewed',
      'alert.empty': 'No warnings',
      'pay.total': 'Total bill',
      'pay.received': 'Received now',
      'pay.due': 'Remaining due',
      'account.profile': 'My account',
      'account.password': 'Change password',
      'account.settings': 'Settings',
      'account.signout': 'Sign out',
      'account.prefs': 'Preferences',
      'account.details': 'Profile details',
    },
    np: {
      'sec.ops': 'सञ्चालन',
      'sec.fin': 'वित्त',
      'sec.sys': 'प्रणाली',
      'nav.dash': 'ड्यासबोर्ड',
      'nav.materials': 'सामग्री र दर',
      'nav.desk': 'खरिद र बिक्री',
      'nav.yard': 'गाडी, पम्प र ड्राइभर',
      'nav.cash': 'नगद र उधारो खाता',
      'nav.reports': 'रिपोर्ट र IRD',
      'nav.settings': 'सेटिङ',
      'tab.sale': 'सामान झारेको साईड',
      'tab.purchase': 'खरिद',
      'tab.bridge': 'धर्मकाँटा र बिल',
      'tab.fuel': 'पम्प र डिजेल/पेट्रोल',
      'tab.service': 'गाडी सर्भिसिङ र मर्मत',
      'tab.salary': 'ड्राइभर तलब र पेश्की',
      'tab.vehicles': 'गाडी सूची',
      'tab.bhada': 'भाडा हिसाब',
      'tab.returns': 'क्रेडिट र डेबिट नोट',
      'tab.crush': 'क्रसिङ र स्टक',
      'tab.pumpReport': 'पम्प रिपोर्ट',
      'dash.cashTitle': 'नगद र उधारो',
      'dash.received': 'नगद, QR र Cheque प्राप्त',
      'dash.credit': 'उधारो बाँकी',
      'dash.today': 'आज',
      'dash.trips': 'आजका ट्रिप',
      'dash.pump': 'पम्प बाँकी',
      'field.site': 'सामान झारेको साईड',
      'field.party': 'पार्टी',
      'field.supplier': 'सप्लायर / खानी',
      'field.pay': 'भुक्तानी',
      'field.cheque': 'Cheque नं.',
      'field.peski': 'ड्राइभरलाई पेश्की',
      'field.driverExpense': 'ड्राइभरले खर्च',
      'set.catalog': 'सामग्री सूची',
      'dash.tripsRange': 'अवधिका ट्रिप',
      'filter.today': 'आज',
      'filter.5': 'पछिल्ला ५ दिन',
      'filter.10': 'पछिल्ला १० दिन',
      'filter.month': 'यो नेपाली महिना',
      'filter.custom': 'आफ्नै मिति',
      'filter.from': 'देखि',
      'filter.to': 'सम्म',
      'filter.view': 'हेर्नुहोस्',
      'export.reports': 'रिपोर्ट निकाल्नुहोस्',
      'export.print': 'प्रिन्ट',
      'export.csv': 'CSV',
      'dash.cashLabel': 'प्राप्त नगद',
      'dash.movement': 'यार्डको हिसाब',
      'dash.outTrips': 'बाहिर',
      'dash.inTrips': 'भित्र',
      'dash.spent': 'खर्च',
      'dash.material': 'सामग्री',
      'dash.amount': 'रकम',
      'dash.collect': 'उठाउन बाँकी',
      'dash.noRows': 'यो अवधिमा ट्रिप छैन।',
      'dash.dayTitle': 'दिनको विवरण',
      'dash.pickHint': 'मिति थिचेपछि त्यस दिनको ट्रिप, नगद र खर्च मात्र देखिन्छ।',
      'dash.dayEmpty': 'यो दिन कुनै कारोबार छैन।',
      'kind.sale': 'बिक्री',
      'kind.purchase': 'खरिद',
      'kind.fuel': 'पम्प',
      'kind.service': 'सर्भिस',
      'kind.repair': 'मर्मत',
      'kind.payroll': 'तलब',
      'kind.general': 'खर्च',
      'status.paid': 'तिरिएको',
      'status.partial': 'आंशिक',
      'status.credit': 'उधारो',
      'dash.tripWord': 'ट्रिप',
      'dash.pumpShort': 'पम्प',
      'dash.in': 'आम्दानी',
      'dash.out': 'खर्च',
      'field.bhada': 'भाडा (NPR)',
      'audit.hisab': 'हिसाब कपी / WhatsApp',
      'audit.hisabTitle': 'दैनिक हिसाब',
      'audit.copy': 'कपी',
      'audit.whatsapp': 'WhatsApp पठाउनुहोस्',
      'audit.close': 'दिन बन्द / गल्ला',
      'audit.closeModal': 'बन्द',
      'pay.all': 'सबै',
      'pay.cash': 'नगद',
      'pay.qr': 'QR',
      'pay.cheque': 'Cheque',
      'pay.credit': 'उधारो',
      'tab.audit': 'दैनिक अडिट',
      'tab.profit': 'नाफा नोक्सान',
      'tab.daybook': 'सामग्री डे-बुक',
      'tab.flow': 'नगद प्रवाह',
      'tab.ledger': 'खाता र उधारो',
      'dt.csv': 'CSV',
      'dt.add': '+ थप्नुहोस्',
      'dt.search': 'खोज',
      'alert.reviewed': 'हेरियो',
      'alert.empty': 'कुनै चेतावनी छैन',
      'pay.total': 'कुल रकम',
      'pay.received': 'प्राप्त रकम',
      'pay.due': 'बाँकी उधारो',
      'account.profile': 'मेरो खाता',
      'account.password': 'पासवर्ड बदल्नुहोस्',
      'account.settings': 'सेटिङ',
      'account.signout': 'बाहिरिनुहोस्',
      'account.prefs': 'रुचि',
      'account.details': 'प्रोफाइल',
    },
  };

  function applyLang(lang) {
    const pack = copy[lang] || copy.en;
    document.documentElement.setAttribute('lang', lang === 'np' ? 'ne' : 'en');
    document.documentElement.setAttribute('data-lang', lang === 'np' ? 'np' : 'en');
    document.dispatchEvent(new CustomEvent('hc-lang'));
    document.querySelectorAll('[data-i18n]').forEach((node) => {
      const key = node.getAttribute('data-i18n');
      if (pack[key]) {
        node.textContent = pack[key];
      }
    });
    document.querySelectorAll('[data-i18n-label]').forEach((field) => {
      const key = field.getAttribute('data-i18n-label');
      if (!pack[key]) {
        return;
      }
      if (field.matches('input[type="radio"], input[type="checkbox"]')) {
        const legend = field.closest('fieldset');
        const title = legend ? legend.querySelector('legend span, legend') : null;
        if (title && title.dataset.i18nApplied !== key) {
          title.textContent = pack[key];
          title.dataset.i18nApplied = key;
        }
        return;
      }
      const label = field.id ? document.querySelector('label[for="' + field.id + '"]') : null;
      if (label) {
        label.textContent = pack[key];
      }
    });
    document.querySelectorAll('[data-i18n-placeholder]').forEach((node) => {
      const key = node.getAttribute('data-i18n-placeholder');
      if (pack[key]) {
        node.setAttribute('placeholder', pack[key]);
      }
    });
    document.querySelectorAll('[data-alert-en]').forEach((node) => {
      node.hidden = lang === 'np';
    });
    document.querySelectorAll('[data-alert-np]').forEach((node) => {
      node.hidden = lang !== 'np';
    });
    document.querySelectorAll('[data-lang-toggle]').forEach((button) => {
      button.textContent = lang === 'np' ? '🇳🇵 ने' : '🇬🇧 EN';
    });
  }

  function applyCalendar(mode) {
    document.documentElement.setAttribute('data-calendar', mode);
    document.querySelectorAll('[data-ad][data-bs]').forEach((node) => {
      if (node.matches('input, textarea, button')) {
        return;
      }
      node.textContent = mode === 'ad' ? node.getAttribute('data-ad') : node.getAttribute('data-bs');
    });
    document.querySelectorAll('[data-calendar-toggle]').forEach((button) => {
      const ad = button.getAttribute('data-ad');
      const bs = button.getAttribute('data-bs');
      button.textContent = mode === 'ad' ? ad + ' AD' : bs + ' BS';
    });
    document.dispatchEvent(new CustomEvent('hc-calendar', { detail: mode }));
  }

  function applyTheme(theme) {
    const dark = theme === 'dark';
    document.documentElement.classList.toggle('hc-dark', dark);
    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
      button.textContent = dark ? '☀️' : '🌙';
    });
    if (window.Apex) {
      window.Apex = Object.assign(window.Apex, { theme: { mode: dark ? 'dark' : 'light' } });
    }
  }

  function savePreference(lang, theme, calendar) {
    window.localStorage.setItem('hc-lang', lang);
    window.localStorage.setItem('hc-theme', theme);
    window.localStorage.setItem('hc-calendar', calendar);
    fetch('/crusher/ui-preference', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ lang: lang, theme: theme, calendar: calendar }),
    }).catch(function () {});
  }

  let lang = window.localStorage.getItem('hc-lang') || 'en';
  let theme = window.localStorage.getItem('hc-theme') || 'light';
  let calendar = window.localStorage.getItem('hc-calendar') || document.documentElement.getAttribute('data-calendar') || 'bs';
  applyLang(lang);
  applyTheme(theme);
  applyCalendar(calendar);

  if (!window.localStorage.getItem('hc-lang') || !window.localStorage.getItem('hc-theme') || !window.localStorage.getItem('hc-calendar')) {
    fetch('/crusher/ui-preference', { credentials: 'same-origin' })
      .then((response) => response.ok ? response.json() : null)
      .then((saved) => {
        if (!saved) {
          return;
        }
        if (!window.localStorage.getItem('hc-lang')) {
          lang = saved.lang === 'np' ? 'np' : lang;
        }
        if (!window.localStorage.getItem('hc-theme')) {
          theme = saved.theme === 'dark' ? 'dark' : theme;
        }
        if (!window.localStorage.getItem('hc-calendar') && (saved.calendar === 'ad' || saved.calendar === 'bs')) {
          calendar = saved.calendar;
        }
        applyLang(lang);
        applyTheme(theme);
        applyCalendar(calendar);
      })
      .catch(function () {});
  }

  document.addEventListener('click', (event) => {
    if (event.target.closest('[data-lang-toggle]')) {
      lang = lang === 'np' ? 'en' : 'np';
      applyLang(lang);
      savePreference(lang, theme, calendar);
    }
    if (event.target.closest('[data-theme-toggle]')) {
      theme = theme === 'dark' ? 'light' : 'dark';
      applyTheme(theme);
      savePreference(lang, theme, calendar);
    }
    if (event.target.closest('[data-calendar-toggle]')) {
      calendar = calendar === 'ad' ? 'bs' : 'ad';
      applyCalendar(calendar);
      savePreference(lang, theme, calendar);
    }
    const review = event.target.closest('[data-alert-review]');
    if (review) {
      const article = review.closest('article');
      fetch('/crusher/alerts/review', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: review.getAttribute('data-alert-review') }),
      }).then(() => {
        if (article) {
          article.remove();
        }
        const count = document.querySelector('.hc-badge-count');
        if (count) {
          const left = document.querySelectorAll('.hc-bell-panel article').length;
          count.hidden = left === 0;
          count.textContent = String(left);
        }
      }).catch(function () {});
    }
    if (!event.hcMenuDone) {
      event.hcMenuDone = true;
      const bell = event.target.closest ? event.target.closest('[data-bell]') : null;
      const account = event.target.closest ? event.target.closest('[data-account]') : null;
      if (bell) {
        setMenuOpen(bell, bell.getAttribute('aria-expanded') !== 'true');
        closeMenu('[data-account]');
      }
      else if (account) {
        setMenuOpen(account, account.getAttribute('aria-expanded') !== 'true');
        closeMenu('[data-bell]');
      }
      else if (!event.target.closest('.hc-bell') && !event.target.closest('.hc-account')) {
        closeMenu('[data-bell]');
        closeMenu('[data-account]');
      }
    }
    const opener = event.target.closest('[data-modal-open]');
    if (opener) {
      openOverlay(document.getElementById(opener.getAttribute('data-modal-open')));
    }
    if (event.target.closest('[data-modal-close]')) {
      closeOverlay(event.target.closest('.hc-modal') || event.target.closest('dialog') || document.getElementById('hc-wipe-dialog'));
    }
    const copy = event.target.closest('[data-hisab-copy]');
    if (copy) {
      const text = document.querySelector('[data-hisab-text]');
      const value = text ? text.textContent : '';
      const done = () => {
        copy.textContent = lang === 'np' ? 'कपी भयो' : 'Copied';
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(value).then(done).catch(done);
      }
      else {
        done();
      }
    }
    const toggle = event.target.closest('[data-export-toggle]');
    if (toggle) {
      const menu = toggle.parentElement.querySelector('.hc-export-menu');
      if (menu) {
        menu.hidden = !menu.hidden;
      }
    }
    else if (!event.target.closest('.hc-export')) {
      document.querySelectorAll('.hc-export-menu').forEach((menu) => {
        menu.hidden = true;
      });
    }
    if (event.target.closest('[data-export-print]')) {
      window.print();
    }
    if (event.target.closest('[data-export-csv]')) {
      const lines = ['Label,Value'];
      document.querySelectorAll('.hc-kpi-value').forEach((node) => {
        const label = node.previousElementSibling ? node.previousElementSibling.textContent.trim() : 'Value';
        lines.push('"' + label.replace(/"/g, '') + '","' + node.textContent.trim().replace(/"/g, '') + '"');
      });
      const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
      const link = document.createElement('a');
      link.href = URL.createObjectURL(blob);
      link.download = 'hamro-crusher-report.csv';
      link.click();
      URL.revokeObjectURL(link.href);
    }
  });

  let pickedDay = '';

  function showDay(day, scroll) {
    const node = document.getElementById('hc-daybook');
    const sheet = document.getElementById('hc-daysheet');
    if (!node || !sheet) {
      return;
    }
    let book;
    try {
      book = JSON.parse(node.textContent);
    }
    catch (error) {
      return;
    }
    const info = book.days && book.days[String(day)];
    if (!info) {
      return;
    }
    pickedDay = String(day);
    const lang = document.documentElement.getAttribute('data-lang') === 'np' ? 'np' : 'en';
    const words = copy[lang] || copy.en;
    const digits = (value) => (lang === 'np' ? String(value).replace(/\d/g, (digit) => '०१२३४५६७८९'[digit]) : String(value));
    const title = sheet.querySelector('[data-day-title]');
    if (title) {
      title.removeAttribute('data-i18n');
      title.textContent = digits(day) + ' ' + (lang === 'np' ? book.month_np : book.month_en) + ' ' + digits(book.year);
    }
    const hint = sheet.querySelector('[data-day-hint]');
    const body = sheet.querySelector('[data-day-body]');
    if (hint) {
      hint.hidden = true;
    }
    if (body) {
      body.hidden = false;
    }
    const out = sheet.querySelector('[data-day-out]');
    const incoming = sheet.querySelector('[data-day-in]');
    const cash = sheet.querySelector('[data-day-cash]');
    const spent = sheet.querySelector('[data-day-spent]');
    if (out) {
      out.textContent = digits(info.out);
    }
    if (incoming) {
      incoming.textContent = digits(info.in);
    }
    if (cash) {
      cash.textContent = info.cash;
    }
    if (spent) {
      spent.textContent = info.spent;
    }
    const rows = sheet.querySelector('[data-day-rows]');
    const empty = sheet.querySelector('[data-day-empty]');
    const table = sheet.querySelector('table');
    const list = info.rows || [];
    if (rows) {
      rows.replaceChildren();
      list.forEach((row) => {
        const tr = document.createElement('tr');
        const who = document.createElement('td');
        who.textContent = row.who || '';
        if (row.site) {
          const small = document.createElement('small');
          small.textContent = row.site;
          who.appendChild(small);
        }
        const what = document.createElement('td');
        const expenseKind = ['fuel', 'service', 'repair', 'payroll', 'general'].indexOf(row.kind) !== -1;
        what.textContent = expenseKind ? (words['kind.' + row.kind] || row.what || '') : (row.what || '');
        if (row.meta) {
          const small = document.createElement('small');
          small.textContent = row.meta;
          what.appendChild(small);
        }
        const amount = document.createElement('td');
        amount.textContent = row.amount || '';
        const status = document.createElement('td');
        const badge = document.createElement('span');
        badge.className = 'hc-status is-' + (row.tag || '');
        badge.textContent = words['status.' + row.tag] || words['kind.' + row.tag] || row.tag || '';
        status.appendChild(badge);
        tr.append(who, what, amount, status);
        rows.appendChild(tr);
      });
    }
    if (empty) {
      empty.hidden = list.length > 0;
    }
    if (table) {
      table.hidden = list.length === 0;
    }
    document.querySelectorAll('.hc-cal button[data-day]').forEach((button) => {
      button.classList.toggle('is-picked', button.getAttribute('data-day') === pickedDay);
    });
    if (scroll) {
      sheet.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }
  }

  document.addEventListener('click', (event) => {
    const dayButton = event.target.closest ? event.target.closest('.hc-cal button[data-day]') : null;
    if (dayButton) {
      showDay(dayButton.getAttribute('data-day'), true);
    }
  });

  document.addEventListener('hc-lang', () => {
    if (pickedDay) {
      showDay(pickedDay, false);
    }
  });

  document.querySelectorAll('.hc-secret').forEach((secret) => {
    const input = secret.querySelector('input');
    const reveal = secret.querySelector('.hc-reveal');
    if (!input || !reveal) {
      return;
    }
    let box = input.parentElement;
    if (!box || !box.classList.contains('hc-secret-box')) {
      box = document.createElement('div');
      box.className = 'hc-secret-box';
      input.parentElement.insertBefore(box, input);
      box.appendChild(input);
    }
    box.appendChild(reveal);
  });

  document.addEventListener('click', (event) => {
    const reveal = event.target.closest ? event.target.closest('[data-reveal]') : null;
    if (!reveal) {
      return;
    }
    const input = reveal.parentElement ? reveal.parentElement.querySelector('input') : null;
    if (!input) {
      return;
    }
    event.preventDefault();
    const showing = input.type === 'text';
    input.type = showing ? 'password' : 'text';
    reveal.textContent = showing ? 'Show' : 'Hide';
  });

  function otaToken() {
    return fetch('/session/token', { credentials: 'same-origin' }).then((response) => response.text()).then((text) => text.trim());
  }

  function paintOta(card, data, fresh) {
    if (!card) {
      return;
    }
    const pill = card.querySelector('.hc-ota-pill');
    const banner = card.querySelector('.hc-ota-banner');
    const current = data.current || '1.0.0';
    if (pill) {
      pill.classList.toggle('is-online', !!data.online);
      pill.classList.toggle('is-offline', !data.online);
      pill.textContent = data.online ? '● Server: Online' : '● Server: Offline';
    }
    if (!banner) {
      return;
    }
    banner.hidden = false;
    banner.className = 'hc-ota-banner';
    banner.replaceChildren();
    if (!data.online) {
      banner.classList.add('is-offline');
      banner.textContent = 'Server is offline — working in local mode on v' + current + '.';
      return;
    }
    if (data.update_available) {
      banner.classList.add('is-update');
      const title = document.createElement('strong');
      title.textContent = 'Version ' + (data.latest || '') + ' is ready.';
      const notes = document.createElement('p');
      notes.textContent = data.notes || '';
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'hc-ota-install';
      button.setAttribute('data-ota-install', '1');
      button.textContent = 'Download & Install Update';
      banner.append(title, notes, button);
      return;
    }
    banner.classList.add('is-ok');
    banner.textContent = "✓ You're up to date — Hamro Crusher v" + current + ' is the latest version' + (fresh ? ' (Checked just now).' : '.');
  }

  document.addEventListener('click', (event) => {
    const check = event.target.closest ? event.target.closest('[data-ota-check]') : null;
    if (check) {
      event.preventDefault();
      if (check.disabled) {
        return;
      }
      const label = check.textContent;
      const card = check.closest('.hc-setting-card');
      const top = window.scrollY;
      check.disabled = true;
      check.classList.add('is-busy');
      check.textContent = 'Checking...';
      otaToken().then((token) => fetch('/settings/ota/check', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-CSRF-Token': token },
      })).then((response) => {
        if (!response.ok) {
          throw new Error('check failed');
        }
        return response.json();
      }).then((data) => {
        paintOta(card, data, true);
      }).catch(() => {
        paintOta(card, { online: false, current: '1.0.0' }, true);
      }).finally(() => {
        check.disabled = false;
        check.classList.remove('is-busy');
        check.textContent = label || 'Check for Updates';
        window.scrollTo(0, top);
      });
      return;
    }
    const install = event.target.closest ? event.target.closest('[data-ota-install]') : null;
    if (!install || install.disabled) {
      return;
    }
    event.preventDefault();
    const banner = install.closest('[data-ota-banner]');
    install.disabled = true;
    install.textContent = 'Installing...';
    otaToken().then((token) => fetch('/settings/ota/install', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'X-CSRF-Token': token },
    })).then((response) => response.json()).then((data) => {
      if (data && data.ok) {
        window.location.reload();
        return;
      }
      install.disabled = false;
      install.textContent = 'Download & Install Update';
      if (banner) {
        const note = document.createElement('p');
        note.textContent = (data && data.message) || 'The update was not installed.';
        banner.append(note);
      }
    }).catch(() => {
      install.disabled = false;
      install.textContent = 'Download & Install Update';
    });
  });

  document.addEventListener('input', (event) => {
    const input = event.target.closest ? event.target.closest('[data-counted]') : null;
    if (!input) {
      return;
    }
    const expected = parseFloat(input.getAttribute('data-expected') || '0');
    const counted = parseFloat(input.value);
    const note = document.querySelector('[data-variance]');
    if (!note || !Number.isFinite(counted)) {
      return;
    }
    const diff = Math.round((counted - expected) * 100) / 100;
    note.classList.remove('is-match', 'is-short', 'is-over');
    if (Math.abs(diff) < 0.01) {
      note.textContent = 'Exact match';
      note.classList.add('is-match');
    }
    else if (diff < 0) {
      note.textContent = 'Shortage ' + Math.abs(diff).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      note.classList.add('is-short');
    }
    else {
      note.textContent = 'Excess ' + diff.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      note.classList.add('is-over');
    }
  });

  function rupees(amount) {
    const whole = Math.abs(amount - Math.round(amount)) < 0.001;
    const sign = amount < 0 ? '-' : '';
    return sign + 'रू ' + Math.abs(amount).toLocaleString('en-IN', {
      minimumFractionDigits: whole ? 0 : 2,
      maximumFractionDigits: 2,
    });
  }

  function paintNet(form) {
    const bar = form.querySelector('[data-net-payout]');
    if (!bar) {
      return;
    }
    const value = (name) => {
      const field = form.querySelector('[name="' + name + '"]');
      const number = field ? parseFloat(field.value) : 0;
      return Number.isFinite(number) ? number : 0;
    };
    const net = value('base_salary') + value('bhatta') - value('peski');
    bar.textContent = 'Salary + Bhatta − Peski already given = ' + rupees(net);
  }

  function paintReturn(form) {
    const select = form.querySelector('[name="bill"]');
    const strip = form.querySelector('[data-bill-strip]');
    const preview = form.querySelector('[data-return-preview]');
    const amount = form.querySelector('[name="amount"]');
    if (!select || !strip) {
      return;
    }
    let bills = {};
    try {
      bills = JSON.parse(select.getAttribute('data-bills') || '{}');
    }
    catch (error) {
      bills = {};
    }
    const bill = bills[select.value];
    if (!bill) {
      strip.hidden = true;
      if (preview) {
        preview.hidden = true;
      }
      return;
    }
    strip.hidden = false;
    strip.innerHTML = '<div><span>Party</span><b>' + bill.party + '</b></div><div><span>Material</span><b>' + bill.material + '</b></div><div><span>Quantity</span><b>' + bill.qty + '</b></div><div><span>Rate</span><b>' + rupees(bill.rate) + '</b></div><div><span>Original total</span><b>' + rupees(bill.total) + '</b></div>';
    const partial = form.querySelector('input[name="scope"][value="partial"]')?.checked;
    const qty = partial ? parseFloat(form.querySelector('[name="return_qty"]')?.value || '0') : bill.qty;
    const share = bill.qty > 0 ? Math.min(1, (Number.isFinite(qty) ? qty : 0) / bill.qty) : (partial ? 0 : 1);
    const total = bill.total * share;
    if (amount) {
      amount.value = String(Math.round(total));
    }
    if (preview) {
      const vat = bill.vat ? total * 13 / 113 : 0;
      const stock = (share * bill.qty).toLocaleString('en-IN', { maximumFractionDigits: 2 });
      const back = bill.kind === 'sale' ? '+' + stock + ' added back to ' + bill.material + ' stock' : stock + ' removed from ' + bill.material + ' stock';
      preview.hidden = false;
      preview.textContent = back + ' · ' + rupees(total) + ' deducted from party udharo' + (vat ? ' · VAT reversal ' + rupees(vat) : '');
    }
  }

  document.addEventListener('input', (event) => {
    const form = event.target.form;
    if (form && form.querySelector('[data-net-payout]')) {
      paintNet(form);
    }
    if (form && form.hasAttribute('data-return-form')) {
      paintReturn(form);
    }
  });
  document.addEventListener('change', (event) => {
    const fleet = event.target.closest ? event.target.closest('[data-salary-fleet]') : null;
    if (fleet && fleet.form) {
      let map = {};
      try {
        map = JSON.parse(fleet.getAttribute('data-salary-fleet') || '{}');
      }
      catch (error) {
        map = {};
      }
      const row = map[fleet.value] || {};
      const driver = fleet.form.querySelector('[name="driver_name"]');
      const peski = fleet.form.querySelector('[name="peski"]');
      if (driver && row.driver) {
        driver.value = row.driver;
      }
      if (peski && row.peski) {
        peski.value = String(row.peski);
      }
      paintNet(fleet.form);
    }
    const form = event.target.form;
    if (form && form.hasAttribute('data-return-form')) {
      paintReturn(form);
    }
    if (event.target.name === 'wipe_yes' || event.target.name === 'wipe_keyword') {
      syncWipe();
    }
  });
  document.addEventListener('click', (event) => {
    const chip = event.target.closest ? event.target.closest('[data-reason-chips] button') : null;
    if (chip) {
      const reason = chip.closest('form')?.querySelector('[name="reason"]');
      if (reason) {
        reason.value = chip.textContent.trim();
      }
    }
    const open = event.target.closest ? event.target.closest('[data-wipe-open]') : null;
    if (open) {
      event.preventDefault();
      openOverlay(document.getElementById('hc-wipe-dialog'));
    }
  });
  document.addEventListener('input', (event) => {
    if (event.target.name === 'wipe_keyword') {
      syncWipe();
    }
  });

  function setMenuOpen(button, open) {
    const panel = button.parentElement ? button.parentElement.querySelector('.hc-bell-panel, .hc-account-panel') : null;
    if (panel) {
      panel.hidden = !open;
    }
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  function closeMenu(selector) {
    document.querySelectorAll(selector).forEach((button) => setMenuOpen(button, false));
  }

  function openOverlay(dialog) {
    if (!dialog) {
      return;
    }
    dialog.classList.remove('is-closed');
    if (dialog.showModal && !dialog.open) {
      dialog.showModal();
    }
    syncWipe();
  }

  function closeOverlay(dialog) {
    if (!dialog) {
      return;
    }
    if (dialog.close && dialog.open) {
      dialog.close();
    }
    dialog.classList.add('is-closed');
  }

  function syncWipe() {
    const keyword = document.querySelector('[name="wipe_keyword"]');
    const choice = document.querySelector('[name="wipe_yes"]');
    const button = document.querySelector('[data-wipe-go]');
    if (!button) {
      return;
    }
    const word = keyword && keyword.value === 'Confirm Delete';
    const yes = choice && choice.value === 'YES';
    button.disabled = !(word && yes);
  }

  function paintSwitch(input) {
    const item = input.closest('.form-type-checkbox');
    if (!item) {
      return;
    }
    const on = input.checked;
    item.classList.toggle('is-on', on);
    const badge = item.querySelector('.hc-switch-badge');
    const title = (item.querySelector('.hc-switch-name') ? item.querySelector('.hc-switch-name').textContent : '').trim().toLowerCase();
    if (badge) {
      badge.textContent = title === 'active' ? (on ? 'Active' : 'Inactive') : (on ? 'On' : 'Off');
    }
  }

  function upgradeSwitch(item) {
    if (!item || item.dataset.hcSwitch === '1') {
      return;
    }
    const input = item.querySelector('input[type="checkbox"]');
    if (!input) {
      return;
    }
    item.dataset.hcSwitch = '1';
    input.classList.add('hc-ios');
    const label = item.querySelector('label');
    if (label && input.id && !label.contains(input)) {
      label.htmlFor = input.id;
    }
    if (label && !label.querySelector('.hc-switch-ui')) {
      const track = document.createElement('span');
      track.className = 'hc-switch-ui';
      track.setAttribute('aria-hidden', 'true');
      label.insertBefore(track, label.firstChild);
    }
    if (label && !label.querySelector('.hc-switch-name')) {
      const name = document.createElement('span');
      name.className = 'hc-switch-name';
      const bits = [];
      Array.from(label.childNodes).forEach((node) => {
        if (node.nodeType === Node.TEXT_NODE && node.textContent.trim()) {
          bits.push(node.textContent.trim());
          node.textContent = '';
        }
      });
      name.textContent = bits.join(' ');
      label.appendChild(name);
    }
    if (label && !label.querySelector('.hc-switch-badge')) {
      const badge = document.createElement('span');
      badge.className = 'hc-switch-badge';
      badge.setAttribute('aria-hidden', 'true');
      label.appendChild(badge);
    }
    input.addEventListener('change', () => paintSwitch(input));
    paintSwitch(input);
  }

  function upgradeSwitches(context) {
    const root = context && context.querySelectorAll ? context : document;
    root.querySelectorAll('.form-type-checkbox').forEach(upgradeSwitch);
    if (root.matches && root.matches('.form-type-checkbox')) {
      upgradeSwitch(root);
    }
  }

  upgradeSwitches(document);

  if (window.Drupal && window.once) {
    window.Drupal.behaviors.hcSwitch = {
      attach(context) {
        window.once('hc-switch', '.form-type-checkbox', context).forEach(upgradeSwitch);
      },
    };
    window.Drupal.behaviors.hcUserMenu = {
      attach(context) {
        window.once('hc-user-menu', '[data-account], [data-bell]', context).forEach((button) => {
          if (!button.hasAttribute('aria-expanded')) {
            button.setAttribute('aria-expanded', 'false');
          }
        });
        window.once('hc-user-menu-keys', 'html', context).forEach(() => {
          document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') {
              return;
            }
            closeMenu('[data-bell]');
            closeMenu('[data-account]');
            closeOverlay(document.getElementById('hc-wipe-dialog'));
          });
        });
      },
    };
  }
})();
