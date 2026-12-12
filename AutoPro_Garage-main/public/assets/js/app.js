/* Global UI behaviour: toasts, sidebar, confirm modal, loading state, table filter. Vanilla ES6+. */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  /* ---- toasts ---- */
  function toast(message, type = 'info', ms = 6000) {
    const root = $('#toast-root'); if (!root) return;
    const t = document.createElement('div');
    t.className = 'toast ' + type; t.setAttribute('role', type === 'error' ? 'alert' : 'status');
    const span = document.createElement('span'); span.textContent = message;
    const x = document.createElement('button'); x.type = 'button'; x.setAttribute('aria-label', 'Dismiss'); x.textContent = '×';
    x.addEventListener('click', () => t.remove());
    t.append(span, x); root.append(t);
    if (ms) setTimeout(() => t.remove(), ms);
  }
  window.GMS = { toast };
  try {
    const root = $('#toast-root');
    (JSON.parse(root.dataset.flash || '[]')).forEach(f => toast(f.message, f.type));
  } catch (e) { /* ignore malformed flash */ }

  /* ---- sidebar (mobile) ---- */
  const sb = $('#sidebar'), bd = $('#sidebar-backdrop'), mb = $('#menu-btn');
  const setSidebar = open => { if (!sb) return; sb.classList.toggle('open', open); bd && bd.classList.toggle('show', open); };
  const setSidebarState = open => {
    setSidebar(open);
    if (mb) {
      mb.setAttribute('aria-expanded', String(open));
      mb.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    }
  };
  mb && mb.setAttribute('aria-expanded', 'false');
  mb && mb.addEventListener('click', () => setSidebarState(!sb.classList.contains('open')));
  bd && bd.addEventListener('click', () => setSidebarState(false));
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
      const wasOpen = !!sb && sb.classList.contains('open');
      setSidebarState(false);
      if (wasOpen && mb) mb.focus();
      closeModal();
    }
  });

  /* ---- persistent light/dark theme ---- */
  const themeToggles = $$('.theme-toggle');
  const THEME_KEY = 'gms.theme';
  const themeStore = {
    get() { try { return localStorage.getItem(THEME_KEY); } catch (e) { return null; } },
    set(value) { try { localStorage.setItem(THEME_KEY, value); } catch (e) { /* storage unavailable */ } }
  };
  const savedTheme = themeStore.get();
  const systemPrefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
  const applyTheme = theme => {
    const dark = theme === 'dark';
    document.documentElement.dataset.theme = dark ? 'dark' : 'light';
    themeToggles.forEach(toggle => {
      toggle.setAttribute('aria-pressed', String(dark));
      toggle.setAttribute('aria-label', dark ? 'Switch to light theme' : 'Switch to dark theme');
      toggle.title = dark ? 'Switch to light theme' : 'Switch to dark theme';
      const icon = $('span[aria-hidden="true"]', toggle);
      if (icon) icon.textContent = dark ? '☼' : '◐';
      const label = $('.theme-toggle-label', toggle);
      if (label) {
        const isAm = document.documentElement.lang === 'am';
        label.textContent = dark ? (isAm ? 'ብሩህ ገጽታ' : 'Light mode') : (isAm ? 'ጨለማ ገጽታ' : 'Dark mode');
      }
    });
  };
  applyTheme(savedTheme === 'dark' || savedTheme === 'light' ? savedTheme : (systemPrefersDark ? 'dark' : 'light'));
  themeToggles.forEach(toggle => toggle.addEventListener('click', () => {
    const theme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    themeStore.set(theme);
    applyTheme(theme);
  }));


  /* ---- desktop sidebar collapse (remembered per browser) ---- */
  const tg = $('#sidebar-toggle');
  const KEY = 'gms.sidebar.collapsed';
  const store = { get() { try { return localStorage.getItem(KEY); } catch (e) { return null; } }, set(v) { try { localStorage.setItem(KEY, v); } catch (e) { /* storage unavailable */ } } };
  if (store.get() === '1') document.body.classList.add('sidebar-collapsed');
  tg && tg.addEventListener('click', () => { const c = document.body.classList.toggle('sidebar-collapsed'); store.set(c ? '1' : '0'); });

  /* ---- top-bar search: filters the rows of the first data table on the page ---- */
  const tsWrap = $('#topbar-search'), tsInput = $('#topbar-search-input');
  const pageTable = $('main .table tbody');
  if (tsWrap && tsInput && pageTable) {
    tsWrap.hidden = false;
    tsInput.addEventListener('input', () => {
      const q = tsInput.value.trim().toLowerCase();
      $$('tr', pageTable).forEach(r => { r.hidden = q !== '' && !r.textContent.toLowerCase().includes(q); });
    });
  }

  /* ---- profile dropdown: close on outside click / Escape ---- */
  const um = $('#user-menu');
  if (um) {
    document.addEventListener('click', e => { if (um.open && !um.contains(e.target)) um.open = false; });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && um.open) { um.open = false; $('summary', um).focus(); } });
  }

  /* ---- confirm modal (focus-trapped, restores trigger focus) ---- */
  const modal = $('#modal'); let pendingForm = null; let modalReturnFocus = null;
  const modalFocusables = () => modal
    ? Array.from(modal.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'))
        .filter(el => !el.disabled && el.offsetParent !== null)
    : [];
  function trapModalFocus(e) {
    if (e.key !== 'Tab' || !modal || modal.hidden) return;
    const items = modalFocusables(); if (!items.length) return;
    const first = items[0], last = items[items.length - 1];
    if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  }
  function openModal(text, form) {
    if (!modal) return form.submit();
    modalReturnFocus = document.activeElement;
    pendingForm = form; $('#modal-text').textContent = text; modal.hidden = false; $('#modal-ok').focus();
  }
  function closeModal() {
    if (modal && !modal.hidden) {
      modal.hidden = true; pendingForm = null;
      if (modalReturnFocus && typeof modalReturnFocus.focus === 'function') modalReturnFocus.focus();
      modalReturnFocus = null;
    }
  }
  modal && modal.addEventListener('keydown', trapModalFocus);
  $('#modal-cancel') && $('#modal-cancel').addEventListener('click', closeModal);
  $('#modal-ok') && $('#modal-ok').addEventListener('click', () => { const f = pendingForm; closeModal(); if (f) { f.dataset.confirmed = '1'; showLoader(); f.submit(); } });
  modal && modal.addEventListener('click', e => { if (e.target === modal) closeModal(); });

  /* ---- loading indicator ---- */
  const loader = $('#loader');
  function showLoader() { loader && (loader.hidden = false); }
  window.addEventListener('pageshow', () => { loader && (loader.hidden = true); $$('.is-loading').forEach(b => b.classList.remove('is-loading')); });

  document.addEventListener('submit', e => {
    const f = e.target;
    if (f.dataset.confirm && !f.dataset.confirmed) { e.preventDefault(); openModal(f.dataset.confirm, f); return; }
    if (e.defaultPrevented) return;                       // validation.js may have blocked it
    const btn = f.querySelector('button[type=submit]:not([data-no-loader])');
    if (btn) btn.classList.add('is-loading');
    if (!f.hasAttribute('data-no-loader')) setTimeout(showLoader, 250);
  });

  /* ---- instant client-side table filter (server-side search still applies for pagination) ---- */
  $$('input[data-table-filter]').forEach(inp => {
    const rows = $$('#' + inp.dataset.tableFilter + ' tbody tr');
    inp.addEventListener('input', () => {
      const q = inp.value.trim().toLowerCase();
      rows.forEach(r => { r.hidden = q !== '' && !r.textContent.toLowerCase().includes(q); });
    });
  });

  /* ---- auto-submit selects used as filters ---- */
  $$('select[data-autosubmit]').forEach(s => s.addEventListener('change', () => s.form.submit()));

  /* ---- multi-part issue estimate (server rechecks all prices and stock) ---- */
  $$('form[data-issue-parts]').forEach(form => {
    const updateIssueEstimate = () => {
      let total = 0;
      const selectedParts = new Set();
      let duplicate = false;
      $$('.issue-part-line', form).forEach(line => {
        const select = $('[data-issue-part]', line);
        const quantity = $('[data-issue-quantity]', line);
        const available = $('[data-issue-available]', line);
        const lineTotal = $('[data-issue-total]', line);
        const option = select.selectedOptions[0];
        const stock = Number(option.dataset.stock || 0);
        const price = Number(option.dataset.unitPrice || 0);
        const count = Number(quantity.value || 0);
        const selected = !!select.value;
        available.textContent = selected ? String(stock) : '—';
        quantity.max = selected ? String(stock) : '100000';
        const amount = selected && Number.isFinite(price * count) ? price * count : 0;
        lineTotal.textContent = amount.toFixed(2);
        total += amount;
        if (selectedParts.has(select.value)) duplicate = true;
        if (selected) selectedParts.add(select.value);
      });
      $('[data-issue-grand-total]', form).textContent = total.toFixed(2);
      return duplicate;
    };
    form.addEventListener('input', updateIssueEstimate);
    form.addEventListener('change', updateIssueEstimate);
    form.addEventListener('submit', event => {
      const duplicate = updateIssueEstimate();
      const selected = $$('[data-issue-part]', form).filter(select => select.value);
      if (!selected.length || duplicate) {
        event.preventDefault();
        toast(duplicate ? 'Choose each part only once per issue.' : 'Select at least one part to issue.', 'error');
      }
    });
    updateIssueEstimate();
  });

  /* ---- print buttons ---- */
  $$('[data-print]').forEach(b => b.addEventListener('click', () => window.print()));

  /* ---- label cells of stacked tables for mobile ---- */
  $$('table.stack').forEach(t => {
    const heads = $$('thead th', t).map(h => h.textContent.trim());
    $$('tbody tr', t).forEach(r => $$('td', r).forEach((td, i) => { if (heads[i]) td.dataset.label = heads[i]; }));
  });

  /* ---- dependent select: vehicles filtered by chosen customer ---- */
  const cust = $('#f_customer_id'), veh = $('#f_vehicle_id');
  if (cust && veh && veh.querySelector('option[data-customer]')) {
    const apply = () => {
      $$('option[data-customer]', veh).forEach(o => { const ok = o.dataset.customer === cust.value; o.hidden = !ok; o.disabled = !ok; });
      const sel = veh.selectedOptions[0];
      if (sel && sel.disabled) veh.value = '';
    };
    cust.addEventListener('change', apply); apply();
  }
  /* ---- password visibility toggle ---- */
  document.addEventListener('click', e => {
    const btn = e.target.closest('.toggle-password');
    if (!btn) return;
    const inp = document.getElementById(btn.dataset.target);
    if (!inp) return;
    const isPass = inp.type === 'password';
    inp.type = isPass ? 'text' : 'password';
    btn.textContent = isPass ? '🔒' : '👁';
    btn.setAttribute('aria-label', isPass ? 'Hide password' : 'Show password');
  });

  // Dropdown + custom text input toggle when "Other" is selected
  const syncCustomSelect = (sel, shouldFocus = false) => {
    const targetId = sel.getAttribute('data-custom-toggle');
    if (!targetId) return;
    const wrap = document.getElementById(targetId + '_wrap');
    const inp = document.getElementById(targetId);
    if (!wrap || !inp) return;
    const triggerVal = sel.getAttribute('data-custom-value');
    const showCustom = triggerVal ? (sel.value === triggerVal) : (sel.value === 'Other' || sel.value === 'other');
    wrap.hidden = !showCustom;
    if (showCustom && shouldFocus) {
      inp.focus();
    }
  };
  document.querySelectorAll('select[data-custom-toggle]').forEach(sel => {
    syncCustomSelect(sel, false);
    sel.addEventListener('change', () => syncCustomSelect(sel, true));
  });

  // Auto-fill amount field when selecting an invoice with data-balance
  document.querySelectorAll('select[data-fill-amount]').forEach(sel => {
    sel.addEventListener('change', () => {
      const targetSel = sel.getAttribute('data-fill-amount');
      const amountInp = targetSel ? document.querySelector(targetSel) : null;
      if (!amountInp) return;
      const opt = sel.options[sel.selectedIndex];
      const bal = opt ? opt.getAttribute('data-balance') : null;
      if (bal !== null && parseFloat(bal) > 0) {
        amountInp.value = bal;
      }
    });
  });

  /* ---- real-time in-app notifications + chime (works on login & while online) ---- */
  const notifMenu = $('#notif-menu');
  if (notifMenu && notifMenu.dataset.notifPoll) {
    const pollUrl = notifMenu.dataset.notifPoll;
    const uid = notifMenu.dataset.userId || '0';
    const soundBtn = $('#notif-sound-toggle');
    const badge = $('#notif-badge');
    const summary = $('#notif-summary');
    const headCount = $('#notif-head-count');
    const listWrap = $('#notif-list');
    const markForm = $('#notif-mark-read-form');

    const SOUND_KEY = 'gms.notif_sound';
    const LAST_ID_KEY = 'gms.notif_last_id.' + uid;

    let soundEnabled = true;
    try {
      soundEnabled = localStorage.getItem(SOUND_KEY) !== 'off';
    } catch (e) { /* storage unavailable */ }

    const syncSoundBtn = () => {
      if (!soundBtn) return;
      soundBtn.setAttribute('aria-pressed', String(soundEnabled));
      soundBtn.textContent = soundEnabled ? '🔔' : '🔕';
      soundBtn.title = soundEnabled ? 'Notification sound: ON' : 'Notification sound: OFF';
    };
    syncSoundBtn();

    let audioCtx = null;
    let pendingChime = false;

    const requestNativePermission = () => {
      if (!('Notification' in window)) return;
      if (Notification.permission === 'default') {
        try { Notification.requestPermission().catch(() => { /* ignore */ }); } catch (e) { /* ignore */ }
      }
    };

    const showDeviceNotification = (title, body, link) => {
      if (!soundEnabled || !('Notification' in window)) return;
      if (Notification.permission !== 'granted') return;
      try {
        const icon = document.querySelector('link[rel="icon"]');
        const n = new Notification(title || 'Alpha Garage Alert', {
          body: body || '',
          icon: icon ? icon.href : undefined,
          silent: false,
          tag: 'gms-' + String(title || 'alert').slice(0, 32),
        });
        n.onclick = () => {
          window.focus();
          if (link) window.location.href = link;
          n.close();
        };
      } catch (e) { /* browser restriction */ }
    };

    const getAudioCtx = () => {
      const Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) return null;
      if (!audioCtx) audioCtx = new Ctx();
      return audioCtx;
    };

    const playToneSequence = ctx => {
      const now = ctx.currentTime;
      const notes = [587.33, 880.0]; // D5 -> A5 pleasant two-tone chime
      notes.forEach((freq, idx) => {
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        const start = now + idx * 0.13;
        osc.type = 'sine';
        osc.frequency.setValueAtTime(freq, start);
        gain.gain.setValueAtTime(0.0001, start);
        gain.gain.exponentialRampToValueAtTime(0.35, start + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.35);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start(start);
        osc.stop(start + 0.38);
      });
    };

    const playChime = () => {
      if (!soundEnabled) return;
      const ctx = getAudioCtx();
      if (!ctx) return;
      if (ctx.state === 'suspended') {
        pendingChime = true;
        ctx.resume().then(() => {
          if (pendingChime && soundEnabled) {
            pendingChime = false;
            playToneSequence(ctx);
          }
        }).catch(() => { /* wait for user gesture */ });
        return;
      }
      pendingChime = false;
      playToneSequence(ctx);
    };

    const unlockAudioOnGesture = () => {
      if (!soundEnabled) return;
      const ctx = getAudioCtx();
      if (!ctx) return;
      if (ctx.state === 'suspended') {
        ctx.resume().then(() => {
          if (pendingChime && soundEnabled) {
            pendingChime = false;
            playToneSequence(ctx);
          }
        }).catch(() => { /* ignore */ });
      } else if (pendingChime) {
        pendingChime = false;
        playToneSequence(ctx);
      }
    };
    document.addEventListener('pointerdown', unlockAudioOnGesture, { passive: true });
    document.addEventListener('keydown', unlockAudioOnGesture, { passive: true });

    if (soundBtn) {
      soundBtn.addEventListener('click', e => {
        e.preventDefault();
        e.stopPropagation();
        soundEnabled = !soundEnabled;
        try { localStorage.setItem(SOUND_KEY, soundEnabled ? 'on' : 'off'); } catch (err) { /* ignore */ }
        syncSoundBtn();
        if (soundEnabled) {
          requestNativePermission();
          playChime();
          showDeviceNotification('Alpha Garage Notifications ON', 'You will receive device alerts with sound.');
        }
      });
    }

    const getLastSeenId = () => {
      try {
        const v = parseInt(sessionStorage.getItem(LAST_ID_KEY) || '0', 10);
        return Number.isFinite(v) ? v : 0;
      } catch (e) { return 0; }
    };
    const setLastSeenId = id => {
      try { sessionStorage.setItem(LAST_ID_KEY, String(id)); } catch (e) { /* ignore */ }
    };

    const renderNotifications = (count, items) => {
      if (badge) {
        badge.textContent = String(count);
        badge.hidden = count <= 0;
      }
      if (summary) {
        summary.setAttribute('aria-label', count > 0 ? `${count} unread alerts` : 'No notifications');
      }
      if (headCount) {
        headCount.textContent = String(count);
      }
      if (markForm) {
        markForm.hidden = count <= 0;
      }
      if (!listWrap) return;
      listWrap.textContent = '';
      if (!items || items.length === 0) {
        const empty = document.createElement('div');
        empty.className = 'notification-empty';
        empty.textContent = 'No unread notifications';
        listWrap.appendChild(empty);
        return;
      }
      items.forEach(nt => {
        const a = document.createElement('a');
        a.className = 'notification-item';
        a.href = nt.link || '#';
        const strong = document.createElement('strong');
        strong.textContent = nt.title || 'Alert';
        const span = document.createElement('span');
        span.textContent = nt.message || '';
        a.append(strong, span);
        listWrap.appendChild(a);
      });
    };

    // Announce unread alerts when user first comes online in this session
    const initialCount = parseInt(notifMenu.dataset.notifCount || '0', 10) || 0;
    const initialLatestId = parseInt(notifMenu.dataset.notifLatestId || '0', 10) || 0;
    if (initialCount > 0 && initialLatestId > getLastSeenId()) {
      setLastSeenId(initialLatestId);
      const firstTitle = notifMenu.querySelector('.notification-item strong');
      const label = firstTitle ? firstTitle.textContent : 'New alert';
      toast(initialCount === 1 ? label : `${initialCount} unread alerts — ${label}`, 'info', 8000);
      playChime();
      showDeviceNotification('Alpha Garage', initialCount === 1 ? label : `${initialCount} unread alerts — ${label}`, '');
    }

    let pollTimer = null;
    const pollNotifications = () => {
      if (document.hidden) return;
      fetch(pollUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(res => {
          if (res.status === 401) {
            if (pollTimer) clearInterval(pollTimer);
            return null;
          }
          return res.ok ? res.json() : null;
        })
        .then(data => {
          if (!data || !data.ok) return;
          const count = parseInt(data.unread_count, 10) || 0;
          const latestId = parseInt(data.latest_id, 10) || 0;
          const items = Array.isArray(data.items) ? data.items : [];
          renderNotifications(count, items);

          const lastSeen = getLastSeenId();
          if (latestId > lastSeen && count > 0) {
            setLastSeenId(latestId);
            const newest = items[0];
            const msg = newest ? `${newest.title}: ${newest.message}` : `${count} unread alert(s)`;
            toast(msg, 'info', 8000);
            playChime();
            showDeviceNotification(newest ? (newest.title || 'Alpha Garage Alert') : 'Alpha Garage Alert', newest ? (newest.message || '') : msg, newest ? (newest.link || '') : '');
          }
        })
        .catch(() => { /* network hiccup: retry on next interval */ });
    };

    pollTimer = setInterval(pollNotifications, 15000);
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden) pollNotifications();
    });
  }
})();
