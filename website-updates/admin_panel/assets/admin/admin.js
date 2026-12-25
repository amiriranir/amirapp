/* ASAM PING Professional Admin Panel — Core Runtime (Zero CDN, CSP-Safe) */
(function () {
  'use strict';

  const state = {
    csrf: (document.querySelector('meta[name="csrf-token"]') || {}).content || '',
    admin: null,
    route: 'dashboard',
    serversCache: [],
    searchTimer: null,
  };

  function esc(v) {
    return String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  function fmtNum(n) {
    const num = Number(n || 0);
    return Number.isFinite(num) ? num.toLocaleString('en-US') : '0';
  }

  function fmtToman(n) {
    return fmtNum(n) + ' تومان';
  }

  function fmtBytes(bytes) {
    const b = Number(bytes || 0);
    if (!Number.isFinite(b) || b <= 0) return '0 B';
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    const i = Math.min(units.length - 1, Math.floor(Math.log(b) / Math.log(1024)));
    return (b / Math.pow(1024, i)).toFixed(i >= 2 ? 2 : 0) + ' ' + units[i];
  }

  function randKey(prefix) {
    const arr = new Uint8Array(12);
    (window.crypto || window.msCrypto).getRandomValues(arr);
    return (prefix || 'id') + '_' + Array.from(arr, (x) => x.toString(16).padStart(2, '0')).join('');
  }

  function safeUrl(url) {
    const s = String(url || '').trim();
    if (/^(https?:\/\/|vless:\/\/|vmess:\/\/|trojan:\/\/|ss:\/\/)/i.test(s)) return s;
    return '';
  }

  function toast(msg, type) {
    const root = document.getElementById('toastRoot');
    if (!root) return;
    const el = document.createElement('div');
    el.className = 'toast ' + (type === 'err' ? 'err' : 'ok');
    el.textContent = String(msg || '');
    root.appendChild(el);
    setTimeout(() => { el.remove(); }, 4200);
  }

  async function api(action, opts) {
    const o = opts || {};
    const method = o.method || 'GET';
    let url = 'admin_api.php?action=' + encodeURIComponent(action);
    const fetchOpts = {
      method,
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-CSRF-Token': state.csrf },
    };
    if (method === 'GET' && o.params) {
      const qs = new URLSearchParams();
      Object.entries(o.params).forEach(([k, v]) => {
        if (v !== undefined && v !== null && v !== '') qs.set(k, String(v));
      });
      if (qs.toString()) url += '&' + qs.toString();
    } else if (method === 'POST') {
      fetchOpts.headers['Content-Type'] = 'application/json';
      fetchOpts.body = JSON.stringify(o.body || {});
    }

    const res = await fetch(url, fetchOpts);
    const data = await res.json().catch(() => ({ ok: false, message: 'پاسخ نامعتبر از سرور (' + res.status + ')' }));
    if (data && data.csrf) {
      state.csrf = data.csrf;
    }
    if (res.status === 401 && !['login', 'verify_2fa', 'auth_status'].includes(action)) {
      showAuth(false);
      throw new Error(data.message || 'نشست منقضی شد.');
    }
    if (!res.ok || data.ok === false) {
      throw new Error(data.message || 'خطا در اجرای درخواست');
    }
    return data;
  }

  function openModal(title, html, onReady) {
    document.getElementById('modalTitle').textContent = title;
    const body = document.getElementById('modalBody');
    body.innerHTML = html;
    document.getElementById('modalRoot').classList.remove('hidden');
    if (typeof onReady === 'function') onReady(body);
  }

  function closeModal() {
    document.getElementById('modalRoot').classList.add('hidden');
    document.getElementById('modalBody').innerHTML = '';
  }

  function openDrawer(title, html, onReady) {
    document.getElementById('drawerTitle').textContent = title;
    const body = document.getElementById('drawerBody');
    body.innerHTML = html;
    document.getElementById('drawerRoot').classList.remove('hidden');
    if (typeof onReady === 'function') onReady(body);
  }

  function closeDrawer() {
    document.getElementById('drawerRoot').classList.add('hidden');
    document.getElementById('drawerBody').innerHTML = '';
  }

  function confirmDialog(title, message, dangerLabel, onConfirm) {
    openModal(title, `
      <div class="notice warn">${esc(message)}</div>
      <div class="row-actions" style="justify-content:flex-end">
        <button type="button" class="btn btn-ghost" data-action="close-modal">انصراف</button>
        <button type="button" class="btn btn-danger" id="confirmProceedBtn">${esc(dangerLabel || 'تأیید و ادامه')}</button>
      </div>
    `, (body) => {
      body.querySelector('#confirmProceedBtn').addEventListener('click', async () => {
        closeModal();
        try { await onConfirm(); } catch (e) { toast(e.message, 'err'); }
      });
    });
  }

  function renderQr(container, text, size) {
    if (!container) return;
    container.innerHTML = '';
    if (typeof window.APQRCode === 'function') {
      try {
        const qr = new window.APQRCode(-1, 1);
        qr.addData(String(text || ''));
        qr.make();
        const n = qr.getModuleCount();
        const quiet = 4;
        const target = Math.max(120, Number(size || 200));
        const scale = Math.max(2, Math.floor(target / (n + quiet * 2)));
        const dim = (n + quiet * 2) * scale;
        const c = document.createElement('canvas');
        c.width = dim;
        c.height = dim;
        c.style.maxWidth = '100%';
        c.style.height = 'auto';
        const ctx = c.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, dim, dim);
        ctx.fillStyle = '#070516';
        for (let r = 0; r < n; r++) {
          for (let col = 0; col < n; col++) {
            if (qr.isDark(r, col)) {
              ctx.fillRect((col + quiet) * scale, (r + quiet) * scale, scale, scale);
            }
          }
        }
        container.appendChild(c);
        return;
      } catch (e) {}
    }
    container.textContent = 'ماژول QR در دسترس نیست.';
  }

  function copyText(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(String(text || '')).then(() => toast('کپی شد')).catch(() => fallbackCopy(text));
    } else {
      fallbackCopy(text);
    }
  }

  function fallbackCopy(text) {
    const ta = document.createElement('textarea');
    ta.value = String(text || '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); toast('کپی شد'); } catch (e) { toast('کپی ناموفق بود', 'err'); }
    ta.remove();
  }

  function renderAreaChart(series, key, color, formatFn) {
    if (!Array.isArray(series) || !series.length) {
      return '<div class="empty-state">داده‌ای برای نمایش نمودار ثبت نشده است.</div>';
    }
    const w = 640, h = 210, padL = 12, padR = 12, padT = 18, padB = 30;
    const vals = series.map((s) => Number(s[key] || 0));
    const maxV = Math.max(1, ...vals);
    const stepX = (w - padL - padR) / Math.max(1, series.length - 1);
    const pts = series.map((s, i) => {
      const x = padL + i * stepX;
      const y = h - padB - (Number(s[key] || 0) / maxV) * (h - padT - padB);
      return { x, y, s };
    });
    const lineD = pts.map((p, i) => (i === 0 ? 'M' : 'L') + p.x.toFixed(1) + ',' + p.y.toFixed(1)).join(' ');
    const areaD = lineD + ` L${pts[pts.length - 1].x.toFixed(1)},${(h - padB).toFixed(1)} L${pts[0].x.toFixed(1)},${(h - padB).toFixed(1)} Z`;
    const gid = 'grad_' + key;
    const circles = pts.map((p) =>
      `<circle cx="${p.x.toFixed(1)}" cy="${p.y.toFixed(1)}" r="3.5" fill="${color}"><title>${esc(p.s.label)}: ${esc(formatFn(p.s[key]))}</title></circle>`
    ).join('');
    const labels = pts.filter((_, i) => i === 0 || i === pts.length - 1 || i % 3 === 0).map((p) =>
      `<text x="${p.x.toFixed(1)}" y="${h - 8}" text-anchor="middle" fill="#a8a3c7" font-size="10.5">${esc(p.s.label)}</text>`
    ).join('');
    return `
      <svg class="svg-chart" viewBox="0 0 ${w} ${h}" preserveAspectRatio="none">
        <defs>
          <linearGradient id="${gid}" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stop-color="${color}" stop-opacity="0.38"/>
            <stop offset="100%" stop-color="${color}" stop-opacity="0.02"/>
          </linearGradient>
        </defs>
        <line x1="${padL}" y1="${h - padB}" x2="${w - padR}" y2="${h - padB}" stroke="rgba(255,255,255,0.12)" stroke-width="1"/>
        <path d="${areaD}" fill="url(#${gid})"/>
        <path d="${lineD}" fill="none" stroke="${color}" stroke-width="2.5" stroke-linejoin="round"/>
        ${circles}
        ${labels}
      </svg>
    `;
  }

  function showAuth(pending2fa) {
    document.getElementById('appShell').classList.add('hidden');
    document.getElementById('authView').classList.remove('hidden');
    document.getElementById('loginForm').classList.toggle('hidden', !!pending2fa);
    document.getElementById('totpForm').classList.toggle('hidden', !pending2fa);
    document.getElementById('authError').classList.add('hidden');
  }

  function showApp(admin) {
    state.admin = admin;
    document.getElementById('authView').classList.add('hidden');
    document.getElementById('appShell').classList.remove('hidden');
    document.getElementById('adminName').textContent = admin.display_name || admin.username || 'مدیر';
    document.getElementById('adminRole').textContent = admin.role_label || admin.role || '';
    document.getElementById('adminAvatar').textContent = String(admin.display_name || admin.username || 'M').slice(0, 1).toUpperCase();
    navigate(state.route || 'dashboard');
  }

  function navigate(route) {
    state.route = route;
    document.querySelectorAll('#sideNav .nav-item[data-route]').forEach((btn) => {
      btn.classList.toggle('active', btn.dataset.route === route);
    });
    closeSidebar();
    const views = window.APViews || {};
    const root = document.getElementById('viewRoot');
    root.innerHTML = '<div class="loading-box"><div class="spinner"></div><span>در حال دریافت اطلاعات...</span></div>';
    if (typeof views[route] === 'function') {
      Promise.resolve(views[route](root)).catch((e) => {
        root.innerHTML = `<div class="card"><div class="notice err">${esc(e.message)}</div></div>`;
      });
    } else {
      root.innerHTML = '<div class="card"><div class="empty-state">بخش انتخاب‌شده یافت نشد.</div></div>';
    }
  }

  function closeSidebar() {
    document.getElementById('sidebar').classList.remove('open');
    document.getElementById('sidebarScrim').classList.add('hidden');
  }

  function updateHeaderBadges(kpis) {
    const bo = document.getElementById('badgeOrders');
    const pend = Number((kpis.pending_charges || 0) + (kpis.pending_orders || 0));
    if (bo) {
      bo.textContent = String(pend);
      bo.classList.toggle('hidden', pend <= 0);
    }
    const bt = document.getElementById('badgeTickets');
    const tix = Number(kpis.open_tickets || 0);
    if (bt) {
      bt.textContent = String(tix);
      bt.classList.toggle('hidden', tix <= 0);
    }
    const pill = document.getElementById('serverStatusPill');
    if (pill) {
      if ((kpis.servers_total || 0) === 0) {
        pill.className = 'status-pill warn';
        pill.textContent = '● سرور تعریف نشده';
      } else if ((kpis.servers_offline || 0) > 0 && (kpis.servers_online || 0) === 0) {
        pill.className = 'status-pill err';
        pill.textContent = '● سرور آفلاین (' + kpis.servers_offline + ')';
      } else if ((kpis.servers_online || 0) > 0) {
        pill.className = 'status-pill ok';
        pill.textContent = '● سرور آنلاین: ' + kpis.servers_online + '/' + kpis.servers_total;
      } else {
        pill.className = 'status-pill warn';
        pill.textContent = '● سرور بررسی نشده (' + kpis.servers_total + ')';
      }
    }
  }

  async function runGlobalSearch(q) {
    const box = document.getElementById('globalSearchResults');
    if (!q || q.trim().length < 2) {
      box.classList.add('hidden');
      box.innerHTML = '';
      return;
    }
    try {
      const data = await api('global_search', { params: { q: q.trim() } });
      const parts = [];
      if (data.users && data.users.length) {
        parts.push('<div class="sr-group">کاربران</div>');
        data.users.forEach((u) => {
          parts.push(`<button type="button" class="sr-item" data-sr-user="${u.id}"><span>${esc(u.username)} <small class="muted">#${u.id}${u.mobile ? ' · ' + esc(u.mobile) : ''}</small></span><span class="badge badge-info">${esc(fmtToman(u.balance))}</span></button>`);
        });
      }
      if (data.configs && data.configs.length) {
        parts.push('<div class="sr-group">کانفیگ‌ها / UUID</div>');
        data.configs.forEach((c) => {
          parts.push(`<button type="button" class="sr-item" data-sr-route="configs" data-sr-q="${esc(c.vpn_username)}"><span class="ltr">${esc(c.vpn_username)}</span><small class="muted">${esc(c.username || c.service_code)}</small></button>`);
        });
      }
      if (data.orders && data.orders.length) {
        parts.push('<div class="sr-group">سفارش‌ها</div>');
        data.orders.forEach((o) => {
          parts.push(`<button type="button" class="sr-item" data-sr-route="orders"><span class="ltr">${esc(o.order_code)}</span><span class="badge badge-muted">${esc(o.status)}</span></button>`);
        });
      }
      if (data.transactions && data.transactions.length) {
        parts.push('<div class="sr-group">تراکنش‌ها</div>');
        data.transactions.forEach((t) => {
          parts.push(`<button type="button" class="sr-item" data-sr-route="wallet"><span class="ltr">${esc(t.tx_code)}</span><small>${esc(fmtToman(t.amount))}</small></button>`);
        });
      }
      if (data.servers && data.servers.length) {
        parts.push('<div class="sr-group">سرورها</div>');
        data.servers.forEach((s) => {
          parts.push(`<button type="button" class="sr-item" data-sr-route="servers"><span>${esc(s.name)}</span><span class="badge ${s.last_status === 'online' ? 'badge-ok' : 'badge-muted'}">${esc(s.last_status)}</span></button>`);
        });
      }
      box.innerHTML = parts.length ? parts.join('') : '<div class="empty-state" style="padding:14px">نتیجه‌ای یافت نشد.</div>';
      box.classList.remove('hidden');
    } catch (e) {
      box.classList.add('hidden');
    }
  }

  function bindEvents() {
    // Login
    document.getElementById('loginForm').addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const errEl = document.getElementById('authError');
      errEl.classList.add('hidden');
      const btn = document.getElementById('loginSubmit');
      btn.disabled = true;
      try {
        const res = await api('login', {
          method: 'POST',
          body: {
            username: document.getElementById('loginUsername').value.trim(),
            password: document.getElementById('loginPassword').value,
          },
        });
        if (res.state === '2fa_required') {
          showAuth(true);
        } else {
          showApp(res.admin);
        }
      } catch (e) {
        errEl.textContent = e.message;
        errEl.classList.remove('hidden');
      } finally {
        btn.disabled = false;
      }
    });

    // 2FA
    document.getElementById('totpForm').addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const errEl = document.getElementById('authError');
      errEl.classList.add('hidden');
      try {
        const res = await api('verify_2fa', {
          method: 'POST',
          body: { code: document.getElementById('totpCode').value.trim() },
        });
        showApp(res.admin);
      } catch (e) {
        errEl.textContent = e.message;
        errEl.classList.remove('hidden');
      }
    });

    // Sidebar navigation
    document.getElementById('sideNav').addEventListener('click', (ev) => {
      const btn = ev.target.closest('button[data-route]');
      if (btn) navigate(btn.dataset.route);
    });

    // Global Search input + Ctrl+K
    const sInput = document.getElementById('globalSearchInput');
    sInput.addEventListener('input', () => {
      clearTimeout(state.searchTimer);
      state.searchTimer = setTimeout(() => runGlobalSearch(sInput.value), 250);
    });
    document.addEventListener('keydown', (ev) => {
      if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') {
        ev.preventDefault();
        sInput.focus();
      }
      if (ev.key === 'Escape') {
        closeModal();
        closeDrawer();
        document.getElementById('quickMenu').classList.add('hidden');
        document.getElementById('globalSearchResults').classList.add('hidden');
      }
    });

    document.getElementById('globalSearchResults').addEventListener('click', (ev) => {
      const btn = ev.target.closest('.sr-item');
      if (!btn) return;
      document.getElementById('globalSearchResults').classList.add('hidden');
      if (btn.dataset.srUser && window.APViews && window.APViews.openUserProfile) {
        window.APViews.openUserProfile(Number(btn.dataset.srUser));
      } else if (btn.dataset.srRoute) {
        navigate(btn.dataset.srRoute);
      }
    });

    // Delegated UI actions
    document.addEventListener('click', async (ev) => {
      const qMenu = document.getElementById('quickMenu');
      if (!ev.target.closest('.dropdown') && qMenu) {
        qMenu.classList.add('hidden');
      }
      const el = ev.target.closest('[data-action]');
      if (!el) return;
      const act = el.dataset.action;
      if (act === 'close-modal') closeModal();
      else if (act === 'close-drawer') closeDrawer();
      else if (act === 'open-sidebar') {
        document.getElementById('sidebar').classList.add('open');
        document.getElementById('sidebarScrim').classList.remove('hidden');
      } else if (act === 'close-sidebar') closeSidebar();
      else if (act === 'toggle-quick-menu') qMenu.classList.toggle('hidden');
      else if (act === 'refresh-view') navigate(state.route);
      else if (act === 'back-to-login') showAuth(false);
      else if (act === 'logout') {
        try { await api('logout', { method: 'POST' }); } catch (e) {}
        showAuth(false);
      } else if (act === 'quick-create-config') {
        qMenu.classList.add('hidden');
        window.APViews.openCreateConfigModal();
      } else if (act === 'quick-charge-wallet') {
        qMenu.classList.add('hidden');
        window.APViews.openWalletModal();
      } else if (act === 'quick-create-user') {
        qMenu.classList.add('hidden');
        window.APViews.openCreateUserModal();
      } else if (act === 'quick-telegram') {
        qMenu.classList.add('hidden');
        navigate('telegram');
      } else if (act === 'quick-backup') {
        qMenu.classList.add('hidden');
        try {
          const r = await api('backup_run', { method: 'POST' });
          toast(r.message || 'پشتیبان‌گیری انجام شد');
        } catch (e) { toast(e.message, 'err'); }
      }
    });

    // Click outside modal/drawer backdrops closes them
    document.getElementById('modalRoot').addEventListener('click', (ev) => {
      if (ev.target.id === 'modalRoot') closeModal();
    });
    document.getElementById('drawerRoot').addEventListener('click', (ev) => {
      if (ev.target.id === 'drawerRoot') closeDrawer();
    });
  }

  async function init() {
    bindEvents();
    try {
      const st = await api('auth_status');
      if (st.authenticated && st.admin) {
        showApp(st.admin);
      } else {
        showAuth(!!st.pending_2fa);
      }
    } catch (e) {
      showAuth(false);
    }
  }

  window.AP = { state, esc, fmtNum, fmtToman, fmtBytes, randKey, safeUrl, toast, api, openModal, closeModal, openDrawer, closeDrawer, confirmDialog, renderQr, copyText, renderAreaChart, navigate, updateHeaderBadges };
  document.addEventListener('DOMContentLoaded', init);
})();
