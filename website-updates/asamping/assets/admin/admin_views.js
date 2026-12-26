/* ASAM PING Professional Admin Panel — All Module Views (CSP-Safe, Zero Inline Handlers) */
(function () {
  'use strict';

  const { esc, fmtNum, fmtToman, fmtBytes, randKey, safeUrl, toast, api, openModal, closeModal, openDrawer, confirmDialog, renderQr, copyText, renderAreaChart, updateHeaderBadges, navigate } = window.AP;

  const Views = {};

  function statusBadge(st) {
    const map = {
      online: ['badge-ok', 'آنلاین'],
      offline: ['badge-err', 'آفلاین'],
      active: ['badge-ok', 'فعال'],
      disabled: ['badge-err', 'غیرفعال'],
      approved: ['badge-ok', 'تأییدشده'],
      pending: ['badge-warn', 'در انتظار'],
      rejected: ['badge-err', 'ردشده'],
      open: ['badge-warn', 'باز'],
      answered: ['badge-ok', 'پاسخ‌داده‌شده'],
      waiting: ['badge-info', 'در انتظار بررسی'],
      closed: ['badge-muted', 'بسته'],
      unknown: ['badge-muted', 'نامشخص'],
    };
    const m = map[String(st || '').toLowerCase()] || ['badge-muted', String(st || '—')];
    return `<span class="badge ${m[0]}">${esc(m[1])}</span>`;
  }

  /* ================= 1. DASHBOARD ================= */
  Views.dashboard = async function (root) {
    const d = await api('dashboard');
    const k = d.kpis || {};
    updateHeaderBadges(k);

    const kpiCards = [
      ['کل کاربران', fmtNum(k.users_total), `فعال: ${fmtNum(k.users_active)} · تعلیق: ${fmtNum(k.users_suspended)}`],
      ['کانفیگ‌های فعال', fmtNum(k.active_configs), `منقضی: ${fmtNum(k.expired_configs)} · نزدیک انقضا: ${fmtNum(k.expiring_soon)}`],
      ['مصرف کل ثبت‌شده', fmtBytes(k.total_used_bytes), 'بر اساس آخرین همگام‌سازی سرور'],
      ['درآمد امروز', fmtToman(k.daily_revenue), `ماهانه (۳۰ روز): ${fmtToman(k.monthly_revenue)}`],
      ['مجموع کیف پول‌ها', fmtToman(k.wallet_total), 'اعتبار کل کاربران'],
      ['وضعیت سرورها', `${fmtNum(k.servers_online)} / ${fmtNum(k.servers_total)}`, `آفلاین: ${fmtNum(k.servers_offline)}`],
      ['سفارش و شارژ در انتظار', fmtNum((k.pending_charges || 0) + (k.pending_orders || 0)), `تیکت باز: ${fmtNum(k.open_tickets)}`],
    ];

    root.innerHTML = `
      <div class="page-head">
        <div><h1>داشبورد مدیریت ASAM PING</h1><p>آمار لحظه‌ای کاربران، فروش، کیف پول و زیرساخت متصل</p></div>
        <div class="row-actions">
          <button type="button" class="btn btn-primary btn-sm" id="dashNewCfg">＋ کانفیگ جدید</button>
          <button type="button" class="btn btn-sm" id="dashWallet">💳 شارژ کیف پول</button>
        </div>
      </div>

      <div class="kpi-grid">
        ${kpiCards.map(([lbl, val, sub]) => `
          <div class="kpi-card">
            <div class="kpi-label"><span>${esc(lbl)}</span></div>
            <div class="kpi-val">${esc(val)}</div>
            <div class="kpi-sub">${esc(sub)}</div>
          </div>
        `).join('')}
      </div>

      <div class="grid-2">
        <div class="card">
          <div class="card-head"><h3>نمودار درآمد ۱۴ روز اخیر (تومان)</h3><span class="badge badge-info">داده واقعی DB</span></div>
          ${renderAreaChart(d.chart, 'revenue', '#c026ff', fmtToman)}
        </div>
        <div class="card">
          <div class="card-head"><h3>ثبت‌نام کاربران جدید (۱۴ روز)</h3><span class="badge badge-ok">داده واقعی DB</span></div>
          ${renderAreaChart(d.chart, 'signups', '#22d3ee', (v) => fmtNum(v) + ' کاربر')}
        </div>
      </div>

      <div class="grid-2">
        <div class="card">
          <div class="card-head"><h3>خریدهای اخیر</h3><button type="button" class="btn btn-ghost btn-sm" id="dashGoConfigs">مشاهده همه</button></div>
          <div class="table-wrap"><table>
            <thead><tr><th>کانفیگ</th><th>کاربر</th><th>مبلغ</th><th>تاریخ</th></tr></thead>
            <tbody>
              ${(d.recent_purchases || []).length ? d.recent_purchases.map((p) => `
                <tr>
                  <td class="ltr mono">${esc(p.vpn_username)}</td>
                  <td>${esc(p.username || '—')}</td>
                  <td>${esc(fmtToman(p.price))}</td>
                  <td class="muted">${esc(p.created_jalali)}</td>
                </tr>`).join('') : '<tr><td colspan="4" class="empty-state">خریدی ثبت نشده است.</td></tr>'}
            </tbody>
          </table></div>
        </div>
        <div class="card">
          <div class="card-head"><h3>فعالیت‌های اخیر ادمین</h3></div>
          <div class="table-wrap"><table>
            <thead><tr><th>مدیر</th><th>عملیات</th><th>جزئیات</th><th>زمان</th></tr></thead>
            <tbody>
              ${(d.recent_audits || []).length ? d.recent_audits.map((a) => `
                <tr>
                  <td>${esc(a.actor)}</td>
                  <td><span class="badge badge-muted ltr">${esc(a.action)}</span></td>
                  <td>${esc(a.detail)}</td>
                  <td class="muted">${esc(a.created_jalali)}</td>
                </tr>`).join('') : '<tr><td colspan="4" class="empty-state">گزارشی ثبت نشده است.</td></tr>'}
            </tbody>
          </table></div>
        </div>
      </div>
    `;
    root.querySelector('#dashNewCfg').addEventListener('click', () => Views.openCreateConfigModal());
    root.querySelector('#dashWallet').addEventListener('click', () => Views.openWalletModal());
    root.querySelector('#dashGoConfigs').addEventListener('click', () => navigate('configs'));
  };

  /* ================= 2. USERS ================= */
  let usersState = { q: '', filter: 'all', page: 1 };
  Views.users = async function (root) {
    const d = await api('users_list', { params: usersState });
    const pages = Math.max(1, Math.ceil((d.total || 0) / (d.per_page || 25)));

    root.innerHTML = `
      <div class="page-head">
        <div><h1>مدیریت پیشرفته کاربران</h1><p>جستجو بر اساس نام کاربری، ID، موبایل، نام کانفیگ، UUID و لینک اشتراک</p></div>
        <div class="row-actions">
          <a class="btn btn-sm" href="admin_api.php?action=export_csv&type=users">خروجی CSV</a>
          <button type="button" class="btn btn-primary btn-sm" id="btnAddUser">＋ کاربر جدید</button>
        </div>
      </div>
      <div class="card">
        <div class="toolbar">
          <input id="usersSearch" type="search" value="${esc(usersState.q)}" placeholder="نام کاربری، ID، موبایل، UUID...">
          <select id="usersFilter">
            <option value="all"${usersState.filter === 'all' ? ' selected' : ''}>همه</option>
            <option value="active"${usersState.filter === 'active' ? ' selected' : ''}>فعال</option>
            <option value="suspended"${usersState.filter === 'suspended' ? ' selected' : ''}>تعلیق‌شده</option>
            <option value="reseller"${usersState.filter === 'reseller' ? ' selected' : ''}>نمایندگان</option>
          </select>
          <button type="button" class="btn btn-sm" id="usersSearchBtn">جستجو</button>
        </div>
        <div class="table-wrap"><table>
          <thead><tr><th>ID</th><th>نام کاربری</th><th>موبایل</th><th>کیف پول</th><th>کانفیگ فعال</th><th>مصرف</th><th>وضعیت</th><th>تاریخ ثبت</th><th>عملیات</th></tr></thead>
          <tbody>
            ${(d.items || []).length ? d.items.map((u) => `
              <tr>
                <td class="mono">${u.id}</td>
                <td><strong>${esc(u.username)}</strong>${u.is_rep ? ' <span class="badge badge-info">نماینده</span>' : ''}</td>
                <td class="ltr">${esc(u.mobile || '—')}</td>
                <td>${esc(fmtToman(u.balance))}</td>
                <td>${fmtNum(u.active_configs)}</td>
                <td class="ltr">${esc(fmtBytes(u.used_bytes))}</td>
                <td>${statusBadge(u.disabled ? 'disabled' : 'active')}</td>
                <td class="muted">${esc(u.created_jalali)}</td>
                <td><div class="row-actions">
                  <button type="button" class="btn btn-sm" data-u-prof="${u.id}">پروفایل</button>
                  <button type="button" class="btn btn-sm btn-ok" data-u-wallet="${u.id}" data-u-name="${esc(u.username)}">کیف پول</button>
                  <button type="button" class="btn btn-sm ${u.disabled ? 'btn-ok' : 'btn-danger'}" data-u-toggle="${u.id}">${u.disabled ? 'فعال‌سازی' : 'تعلیق'}</button>
                </div></td>
              </tr>`).join('') : '<tr><td colspan="9" class="empty-state">کاربری یافت نشد.</td></tr>'}
          </tbody>
        </table></div>
        <div class="pager">
          <span>کل: ${fmtNum(d.total)} کاربر · صفحه ${usersState.page} از ${pages}</span>
          <div class="pager-btns">
            <button type="button" class="btn btn-sm" id="uPrev"${usersState.page <= 1 ? ' disabled' : ''}>قبلی</button>
            <button type="button" class="btn btn-sm" id="uNext"${usersState.page >= pages ? ' disabled' : ''}>بعدی</button>
          </div>
        </div>
      </div>
    `;

    root.querySelector('#btnAddUser').addEventListener('click', Views.openCreateUserModal);
    const apply = () => {
      usersState.q = root.querySelector('#usersSearch').value.trim();
      usersState.filter = root.querySelector('#usersFilter').value;
      usersState.page = 1;
      Views.users(root);
    };
    root.querySelector('#usersSearchBtn').addEventListener('click', apply);
    root.querySelector('#usersFilter').addEventListener('change', apply);
    root.querySelector('#uPrev').addEventListener('click', () => { usersState.page--; Views.users(root); });
    root.querySelector('#uNext').addEventListener('click', () => { usersState.page++; Views.users(root); });
    root.querySelectorAll('[data-u-prof]').forEach((b) => b.addEventListener('click', () => Views.openUserProfile(Number(b.dataset.uProf))));
    root.querySelectorAll('[data-u-wallet]').forEach((b) => b.addEventListener('click', () => Views.openWalletModal(Number(b.dataset.uWallet), b.dataset.uName)));
    root.querySelectorAll('[data-u-toggle]').forEach((b) => b.addEventListener('click', async () => {
      try {
        const r = await api('user_toggle', { method: 'POST', body: { id: Number(b.dataset.uToggle) } });
        toast(r.message);
        Views.users(root);
      } catch (e) { toast(e.message, 'err'); }
    }));
  };

  Views.openCreateUserModal = function () {
    openModal('ایجاد کاربر جدید', `
      <form id="fCreateUser" class="auth-form">
        <div class="field"><label>نام کاربری (انگلیسی)</label><input name="username" required dir="ltr" placeholder="ali_reza"></div>
        <div class="field"><label>موبایل (اختیاری)</label><input name="mobile" dir="ltr" placeholder="0912..."></div>
        <div class="field"><label>رمز عبور (خالی = تولید خودکار)</label><input name="password" type="text" dir="ltr"></div>
        <label class="check-row"><input type="checkbox" name="is_rep"> ثبت به عنوان نماینده فروش</label>
        <button type="submit" class="btn btn-primary">ایجاد کاربر</button>
      </form>
    `, (body) => {
      body.querySelector('#fCreateUser').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const fd = new FormData(ev.target);
        try {
          const r = await api('user_create', { method: 'POST', body: {
            username: fd.get('username'), mobile: fd.get('mobile'), password: fd.get('password'), is_rep: fd.get('is_rep') === 'on',
          }});
          closeModal();
          toast(`${r.message} (رمز: ${r.generated_password})`);
          navigate('users');
        } catch (e) { toast(e.message, 'err'); }
      });
    });
  };

  Views.openUserProfile = async function (userId) {
    openDrawer('در حال دریافت پروفایل...', '<div class="loading-box"><div class="spinner"></div></div>');
    try {
      const d = await api('user_detail', { params: { id: userId } });
      const u = d.user;
      openDrawer(`پروفایل کاربر: ${u.username} (#${u.id})`, `
        <div class="kpi-grid" style="grid-template-columns:repeat(2,1fr)">
          <div class="kpi-card"><div class="kpi-label">موجودی کیف پول</div><div class="kpi-val">${esc(fmtToman(u.balance))}</div></div>
          <div class="kpi-card"><div class="kpi-label">وضعیت</div><div class="kpi-val" style="font-size:16px">${statusBadge(u.disabled ? 'disabled' : 'active')} ${u.is_rep ? '<span class="badge badge-info">نماینده</span>' : ''}</div><div class="kpi-sub">ثبت: ${esc(u.created_jalali)}</div></div>
        </div>
        <div class="row-actions">
          <button type="button" class="btn btn-primary btn-sm" id="profNewCfg">＋ ساخت کانفیگ</button>
          <button type="button" class="btn btn-ok btn-sm" id="profWallet">💳 تغییر موجودی</button>
          <button type="button" class="btn btn-sm" id="profToggle">${u.disabled ? 'فعال‌سازی حساب' : 'تعلیق حساب'}</button>
          <button type="button" class="btn btn-danger btn-sm" id="profDelete">حذف کاربر</button>
        </div>

        <form id="fProfEdit" class="card">
          <div class="card-head"><h3>ویرایش اطلاعات</h3></div>
          <div class="form-grid">
            <div class="field"><label>موبایل</label><input name="mobile" dir="ltr" value="${esc(u.mobile || '')}"></div>
            <div class="field"><label>قیمت اختصاصی هر گیگ (تومان)</label><input name="custom_price_per_gb" type="number" dir="ltr" value="${esc(u.custom_price_per_gb || '')}"></div>
            <div class="field"><label>رمز عبور جدید (اختیاری)</label><input name="new_password" type="password" dir="ltr"></div>
          </div>
          <label class="check-row" style="margin:10px 0"><input type="checkbox" name="is_rep"${u.is_rep ? ' checked' : ''}> دسترسی نماینده فروش</label>
          <button type="submit" class="btn btn-primary btn-sm">ذخیره تغییرات</button>
        </form>

        <div class="card">
          <div class="card-head"><h3>سرویس‌ها و کانفیگ‌های VPN (${(d.services || []).length})</h3></div>
          <div class="table-wrap"><table>
            <thead><tr><th>نام</th><th>مصرف</th><th>انقضا</th><th>وضعیت</th></tr></thead>
            <tbody>
              ${(d.services || []).length ? d.services.map((s) => `
                <tr>
                  <td class="ltr mono">${esc(s.vpn_username)}</td>
                  <td class="ltr">${esc(fmtBytes(s.used_bytes || 0))} / ${s.gb ? s.gb + ' GB' : '∞'}</td>
                  <td class="muted">${esc(s.expire_jalali)}</td>
                  <td>${statusBadge(s.remote_status || 'unknown')}</td>
                </tr>`).join('') : '<tr><td colspan="4" class="empty-state">سرویسی ثبت نشده است.</td></tr>'}
            </tbody>
          </table></div>
        </div>

        <div class="card">
          <div class="card-head"><h3>یادداشت‌های مدیریتی</h3></div>
          <form id="fProfNote" class="toolbar">
            <input name="note" required placeholder="یادداشت داخلی برای این کاربر..." style="flex:1">
            <button type="submit" class="btn btn-sm btn-primary">ثبت</button>
          </form>
          ${(d.notes || []).map((n) => `<div class="msg-bubble note"><div class="msg-meta">${esc(n.actor)} · ${esc(n.created_jalali)}</div>${esc(n.note)}</div>`).join('') || '<p class="muted">یادداشتی ثبت نشده است.</p>'}
        </div>

        <div class="card">
          <div class="card-head"><h3>تاریخچه تراکنش‌ها</h3></div>
          <div class="table-wrap"><table>
            <thead><tr><th>کد</th><th>نوع</th><th>مبلغ</th><th>توضیح</th><th>تاریخ</th></tr></thead>
            <tbody>
              ${(d.transactions || []).length ? d.transactions.map((t) => `
                <tr><td class="ltr mono">${esc(t.tx_code)}</td><td>${esc(t.type)}</td><td class="${Number(t.amount) >= 0 ? 'text-ok' : 'text-err'}">${esc(fmtToman(t.amount))}</td><td>${esc(t.description)}</td><td class="muted">${esc(t.created_jalali)}</td></tr>`).join('') : '<tr><td colspan="5" class="empty-state">تراکنشی ثبت نشده.</td></tr>'}
            </tbody>
          </table></div>
        </div>
      `, (body) => {
        body.querySelector('#profNewCfg').addEventListener('click', () => Views.openCreateConfigModal(u.id, u.username));
        body.querySelector('#profWallet').addEventListener('click', () => Views.openWalletModal(u.id, u.username));
        body.querySelector('#profToggle').addEventListener('click', async () => {
          const r = await api('user_toggle', { method: 'POST', body: { id: u.id } });
          toast(r.message);
          Views.openUserProfile(u.id);
        });
        body.querySelector('#profDelete').addEventListener('click', () => {
          confirmDialog('حذف کاربر', `آیا از حذف حساب «${u.username}» مطمئن هستید؟`, 'حذف قطعی', async () => {
            try {
              const r = await api('user_delete', { method: 'POST', body: { id: u.id, force: true } });
              toast(r.message);
              document.getElementById('drawerRoot').classList.add('hidden');
              navigate('users');
            } catch (e) { toast(e.message, 'err'); }
          });
        });
        body.querySelector('#fProfEdit').addEventListener('submit', async (ev) => {
          ev.preventDefault();
          const fd = new FormData(ev.target);
          try {
            const r = await api('user_update', { method: 'POST', body: {
              id: u.id, mobile: fd.get('mobile'), custom_price_per_gb: fd.get('custom_price_per_gb'), new_password: fd.get('new_password'), is_rep: fd.get('is_rep') === 'on',
            }});
            toast(r.message);
            Views.openUserProfile(u.id);
          } catch (e) { toast(e.message, 'err'); }
        });
        body.querySelector('#fProfNote').addEventListener('submit', async (ev) => {
          ev.preventDefault();
          const fd = new FormData(ev.target);
          try {
            const r = await api('user_note_add', { method: 'POST', body: { user_id: u.id, note: fd.get('note') } });
            toast(r.message);
            Views.openUserProfile(u.id);
          } catch (e) { toast(e.message, 'err'); }
        });
      });
    } catch (e) {
      openDrawer('خطا', `<div class="notice err">${esc(e.message)}</div>`);
    }
  };

  /* ================= 3. WALLET ================= */
  let txState = { q: '', type: 'all', page: 1 };
  let walletSearchTimer = null;
  let walletSearchRequest = 0;
  Views.openWalletModal = function (userId, username) {
    const idem = randKey('wallet');
    openModal('عملیات مالی کیف پول' + (username ? ` — ${username}` : ''), `
      <form id="fWallet" class="auth-form">
        <div class="notice info">تمام عملیات‌های مالی با تراکنش اتمیک دیتابیس و جلوگیری از ثبت تکراری انجام می‌شوند.</div>
        <div class="field wallet-user-field">
          <label for="walletUserSearch">جستجوی کاربر با نام کاربری، موبایل یا شناسه</label>
          <input id="walletUserSearch" type="search" autocomplete="off" placeholder="مثلاً ali، 0912... یا ۱۲۳" aria-controls="walletUserResults">
          <input name="user_id" id="walletUserId" type="hidden" value="">
          <div id="walletUserResults" class="wallet-user-results hidden" role="listbox" aria-label="نتایج کاربران"></div>
          <div id="walletUserSelected" class="wallet-user-selected muted" aria-live="polite">ابتدا کاربر را جستجو و انتخاب کنید.</div>
        </div>
        <div class="form-grid">
          <div class="field"><label>نوع عملیات</label>
            <select name="mode">
              <option value="charge">افزایش موجودی (شارژ دستی)</option>
              <option value="deduct">کسر از موجودی</option>
              <option value="promo">اعتبار هدیه / تبلیغاتی</option>
              <option value="refund">بازگشت وجه (Refund)</option>
            </select>
          </div>
          <div class="field"><label for="walletAmount">مبلغ (تومان)</label><input id="walletAmount" name="amount" type="number" min="1" max="500000000" step="1" inputmode="numeric" dir="ltr" required placeholder="50000"></div>
        </div>
        <div class="field"><label for="walletDescription">توضیحات (الزامی، در گزارش مالی ثبت می‌شود)</label><input id="walletDescription" name="description" required maxlength="200" placeholder="مثلاً: واریز کارت‌به‌کارت / اصلاح حساب"></div>
        <button type="submit" class="btn btn-primary" id="walletSubmit" disabled>ثبت امن تراکنش</button>
      </form>
    `, (body) => {
      const form = body.querySelector('#fWallet');
      const searchInput = body.querySelector('#walletUserSearch');
      const userIdInput = body.querySelector('#walletUserId');
      const resultList = body.querySelector('#walletUserResults');
      const selectedBox = body.querySelector('#walletUserSelected');
      const submitButton = body.querySelector('#walletSubmit');

      const selectUser = (user) => {
        userIdInput.value = String(user.id);
        searchInput.value = `${user.username} (#${user.id})`;
        selectedBox.className = 'wallet-user-selected';
        selectedBox.innerHTML = `<strong>${esc(user.username)}</strong><span>شناسه ${esc(user.id)} · موجودی فعلی: <strong>${esc(fmtToman(user.balance))}</strong></span>`;
        resultList.innerHTML = '';
        resultList.classList.add('hidden');
        submitButton.disabled = false;
      };

      const searchUsers = async (query, preferredId) => {
        const requestId = ++walletSearchRequest;
        if (!query.trim()) {
          resultList.innerHTML = '';
          resultList.classList.add('hidden');
          return;
        }
        try {
          const data = await api('wallet_user_search', { params: { q: query.trim() } });
          if (requestId !== walletSearchRequest) return;
          const users = data.items || [];
          if (preferredId) {
            const match = users.find((user) => Number(user.id) === Number(preferredId));
            if (match) {
              selectUser(match);
              return;
            }
            resultList.innerHTML = '<div class="wallet-user-empty text-err">کاربر این پروفایل پیدا نشد؛ پنجره را ببندید و دوباره تلاش کنید.</div>';
            resultList.classList.remove('hidden');
            return;
          }
          resultList.innerHTML = users.length ? users.map((user) => `
            <button type="button" class="wallet-user-option" role="option" data-wallet-user-id="${Number(user.id)}">
              <span><strong>${esc(user.username)}</strong><small>${esc(user.mobile || 'بدون شماره')} · شناسه ${esc(user.id)}</small></span>
              <strong>${esc(fmtToman(user.balance))}</strong>
            </button>
          `).join('') : '<div class="wallet-user-empty">کاربری با این مشخصات پیدا نشد.</div>';
          resultList.classList.remove('hidden');
          resultList.querySelectorAll('[data-wallet-user-id]').forEach((button) => {
            button.addEventListener('click', () => {
              const user = users.find((entry) => Number(entry.id) === Number(button.dataset.walletUserId));
              if (user) selectUser(user);
            });
          });
        } catch (e) {
          if (requestId !== walletSearchRequest) return;
          resultList.innerHTML = `<div class="wallet-user-empty text-err">${esc(e.message)}</div>`;
          resultList.classList.remove('hidden');
        }
      };

      searchInput.addEventListener('input', () => {
        walletSearchRequest++;
        userIdInput.value = '';
        selectedBox.className = 'wallet-user-selected muted';
        selectedBox.textContent = 'از فهرست نتایج، یک کاربر را انتخاب کنید.';
        submitButton.disabled = true;
        clearTimeout(walletSearchTimer);
        const query = searchInput.value;
        walletSearchTimer = setTimeout(() => searchUsers(query), 250);
      });
      searchInput.addEventListener('keydown', (ev) => {
        if (ev.key === 'Escape') resultList.classList.add('hidden');
        if (ev.key === 'Enter' && !resultList.classList.contains('hidden')) {
          const first = resultList.querySelector('[data-wallet-user-id]');
          if (first) {
            ev.preventDefault();
            first.click();
          }
        }
      });
      searchInput.addEventListener('blur', () => {
        setTimeout(() => resultList.classList.add('hidden'), 120);
      });

      if (userId) {
        searchInput.value = username ? `${username} (#${userId})` : String(userId);
        selectedBox.textContent = 'در حال دریافت موجودی فعلی کاربر...';
        submitButton.disabled = true;
        searchUsers(String(userId), userId);
      }

      form.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (!userIdInput.value) {
          toast('ابتدا کاربر را از نتایج جستجو انتخاب کنید.', 'err');
          searchInput.focus();
          return;
        }
        const fd = new FormData(ev.target);
        submitButton.disabled = true;
        submitButton.textContent = 'در حال ثبت تراکنش...';
        try {
          const targetUserId = Number(userIdInput.value);
          const r = await api('wallet_adjust', { method: 'POST', body: {
            user_id: Number(fd.get('user_id')), mode: fd.get('mode'), amount: Number(fd.get('amount')), description: fd.get('description'), idempotency_key: idem,
          }});
          closeModal();
          toast(r.message);
          if (userId) Views.openUserProfile(targetUserId);
          else if (window.AP.state.route === 'wallet' || window.AP.state.route === 'dashboard') navigate(window.AP.state.route);
          else if (window.AP.state.route === 'users') navigate('users');
        } catch (e) {
          toast(e.message, 'err');
          submitButton.disabled = false;
          submitButton.textContent = 'ثبت امن تراکنش';
        }
      });
    });
  };

  Views.wallet = async function (root) {
    const d = await api('transactions_list', { params: txState });
    const pages = Math.max(1, Math.ceil((d.total || 0) / (d.per_page || 30)));
    root.innerHTML = `
      <div class="page-head">
        <div><h1>کیف پول و گزارش تراکنش‌ها</h1><p>ثبت تراکنش اتمیک با کلید یکتا و ثبت هویت ادمین</p></div>
        <div class="row-actions">
          <a class="btn btn-sm" href="admin_api.php?action=export_csv&type=transactions">خروجی CSV مالی</a>
          <button type="button" class="btn btn-primary btn-sm" id="wBtnNew">＋ تراکنش جدید</button>
        </div>
      </div>
      <div class="card">
        <div class="toolbar">
          <input id="txQ" type="search" value="${esc(txState.q)}" placeholder="کد تراکنش، نام کاربری، توضیح...">
          <select id="txType">
            <option value="all">همه انواع</option>
            ${['charge', 'deduct', 'promo', 'refund', 'purchase', 'admin_adjust'].map((t) => `<option value="${t}"${txState.type === t ? ' selected' : ''}>${t}</option>`).join('')}
          </select>
          <button type="button" class="btn btn-sm" id="txFilterBtn">اعمال</button>
        </div>
        <div class="table-wrap"><table>
          <thead><tr><th>کد تراکنش</th><th>کاربر</th><th>نوع</th><th>مبلغ</th><th>توضیحات</th><th>تاریخ</th></tr></thead>
          <tbody>
            ${(d.items || []).length ? d.items.map((t) => `
              <tr>
                <td class="ltr mono">${esc(t.tx_code)}</td>
                <td>${esc(t.username || '#' + t.user_id)}</td>
                <td><span class="badge badge-muted ltr">${esc(t.type)}</span></td>
                <td class="${Number(t.amount) >= 0 ? 'text-ok' : 'text-err'}">${esc(fmtToman(t.amount))}</td>
                <td>${esc(t.description)}</td>
                <td class="muted">${esc(t.created_jalali)}</td>
              </tr>`).join('') : '<tr><td colspan="6" class="empty-state">تراکنشی یافت نشد.</td></tr>'}
          </tbody>
        </table></div>
        <div class="pager">
          <span>کل: ${fmtNum(d.total)} · صفحه ${txState.page} از ${pages}</span>
          <div class="pager-btns">
            <button type="button" class="btn btn-sm" id="txPrev"${txState.page <= 1 ? ' disabled' : ''}>قبلی</button>
            <button type="button" class="btn btn-sm" id="txNext"${txState.page >= pages ? ' disabled' : ''}>بعدی</button>
          </div>
        </div>
      </div>
    `;
    root.querySelector('#wBtnNew').addEventListener('click', () => Views.openWalletModal());
    root.querySelector('#txFilterBtn').addEventListener('click', () => {
      txState.q = root.querySelector('#txQ').value.trim();
      txState.type = root.querySelector('#txType').value;
      txState.page = 1;
      Views.wallet(root);
    });
    root.querySelector('#txPrev').addEventListener('click', () => { txState.page--; Views.wallet(root); });
    root.querySelector('#txNext').addEventListener('click', () => { txState.page++; Views.wallet(root); });
  };

  /* ================= 4. VPN CONFIGS ================= */
  let cfgState = { q: '', filter: 'all', page: 1 };
  Views.openCreateConfigModal = async function (userId, username) {
    let servers = [];
    try { const sv = await api('servers_list'); servers = sv.items || []; } catch (e) {}
    openModal('ساخت کانفیگ واقعی VPN روی سرور', `
      <form id="fNewCfg" class="auth-form">
        <div class="notice info">این عملیات مستقیم به API سرور متصل می‌شود و هیچ کانفیگ ساختگی در دیتابیس ذخیره نمی‌کند.</div>
        <div class="form-grid">
          <div class="field"><label>شناسه کاربر (User ID)${username ? ' — ' + esc(username) : ''}</label><input name="user_id" type="number" dir="ltr" required value="${esc(userId || '')}"></div>
          <div class="field"><label>سرور مقصد</label>
            <select name="server_id">
              ${servers.length ? servers.map((s) => `<option value="${s.id}">${esc(s.name)} (${esc(s.last_status)})</option>`).join('') : '<option value="">سرور پیش‌فرض config.php</option>'}
            </select>
          </div>
          <div class="field"><label>نام کانفیگ (خالی = خودکار)</label><input name="vpn_username" dir="ltr" placeholder="ap_user01"></div>
          <div class="field"><label>پروتکل (در صورت پشتیبانی سرور)</label>
            <select name="protocol"><option value="">پیش‌فرض سرور</option><option value="vless">VLESS</option><option value="vmess">VMess</option><option value="trojan">Trojan</option><option value="shadowsocks">Shadowsocks</option></select>
          </div>
          <div class="field"><label>UUID اختصاصی (اختیاری)</label><input name="uuid" dir="ltr" placeholder="اختیاری"></div>
          <div class="field"><label>حجم (GB — ۰ = نامحدود)</label><input name="traffic_gb" type="number" min="0" dir="ltr" value="30"></div>
          <div class="field"><label>مدت (روز — ۰ = بدون انقضا)</label><input name="duration_days" type="number" min="0" dir="ltr" value="30"></div>
          <div class="field"><label>محدودیت دستگاه (۰ = عادی)</label><input name="device_limit" type="number" min="0" max="100" dir="ltr" value="0"></div>
          <div class="field"><label>قیمت (تومان)</label><input name="price" type="number" min="0" dir="ltr" value="0"></div>
        </div>
        <div class="field"><label>یادداشت ادمین</label><input name="admin_notes" maxlength="300"></div>
        <div class="row-actions">
          <label class="check-row"><input type="checkbox" name="is_free"> اشتراک رایگان / هدیه</label>
          <label class="check-row"><input type="checkbox" name="charge_wallet"> کسر قیمت از کیف پول کاربر</label>
        </div>
        <button type="submit" class="btn btn-primary">ارسال به API سرور و ساخت کانفیگ</button>
      </form>
    `, (body) => {
      body.querySelector('#fNewCfg').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const fd = new FormData(ev.target);
        const btn = ev.target.querySelector('button[type="submit"]');
        btn.disabled = true;
        try {
          const r = await api('config_create', { method: 'POST', body: {
            user_id: Number(fd.get('user_id')), server_id: Number(fd.get('server_id') || 0), vpn_username: fd.get('vpn_username'),
            protocol: fd.get('protocol'), uuid: fd.get('uuid'), traffic_gb: Number(fd.get('traffic_gb') || 0),
            duration_days: Number(fd.get('duration_days') || 0), device_limit: Number(fd.get('device_limit') || 0),
            price: Number(fd.get('price') || 0), admin_notes: fd.get('admin_notes'),
            is_free: fd.get('is_free') === 'on', charge_wallet: fd.get('charge_wallet') === 'on',
          }});
          closeModal();
          toast(r.message);
          if (r.subscription_url) {
            openModal('کانفیگ ساخته شد: ' + r.vpn_username, `
              <div class="notice info">سرور: ${esc(r.server_name)} · انقضا: ${esc(r.expire_at || 'نامحدود')}</div>
              <div class="qr-box" id="createdQr"></div>
              <div class="field"><label>لینک اشتراک</label><input readonly dir="ltr" value="${esc(r.subscription_url)}"></div>
              <button type="button" class="btn btn-primary" id="copySubBtn">کپی لینک</button>
            `, (mb) => {
              renderQr(mb.querySelector('#createdQr'), r.subscription_url, 190);
              mb.querySelector('#copySubBtn').addEventListener('click', () => copyText(r.subscription_url));
            });
          }
          if (window.AP.state.route === 'configs') Views.configs(document.getElementById('viewRoot'));
        } catch (e) { toast(e.message, 'err'); }
        finally { btn.disabled = false; }
      });
    });
  };

  Views.configs = async function (root) {
    const d = await api('configs_list', { params: cfgState });
    const pages = Math.max(1, Math.ceil((d.total || 0) / (d.per_page || 25)));
    root.innerHTML = `
      <div class="page-head">
        <div><h1>مدیریت کانفیگ‌های VPN</h1><p>ایجاد، تمدید، تغییر حجم، انتقال، ریست، QR و همگام‌سازی زنده با سرور</p></div>
        <button type="button" class="btn btn-primary btn-sm" id="cfgAddBtn">＋ ساخت کانفیگ واقعی</button>
      </div>
      <div class="card">
        <div class="toolbar">
          <input id="cfgQ" type="search" value="${esc(cfgState.q)}" placeholder="نام کانفیگ، کاربر، UUID، لینک...">
          <select id="cfgFilter">
            <option value="all">همه</option>
            <option value="active"${cfgState.filter === 'active' ? ' selected' : ''}>فعال</option>
            <option value="expiring"${cfgState.filter === 'expiring' ? ' selected' : ''}>نزدیک انقضا (۷ روز)</option>
            <option value="expired"${cfgState.filter === 'expired' ? ' selected' : ''}>منقضی‌شده</option>
            <option value="free"${cfgState.filter === 'free' ? ' selected' : ''}>رایگان</option>
          </select>
          <button type="button" class="btn btn-sm" id="cfgSearchBtn">جستجو</button>
        </div>
        <div class="table-wrap"><table>
          <thead><tr><th>کانفیگ</th><th>کاربر</th><th>مصرف / سهمیه</th><th>انقضا</th><th>وضعیت</th><th>عملیات</th></tr></thead>
          <tbody>
            ${(d.items || []).length ? d.items.map((c) => {
              const lim = Number(c.data_limit_bytes || (c.gb ? c.gb * 1073741824 : 0));
              const used = Number(c.used_bytes || 0);
              const pct = lim > 0 ? Math.min(100, Math.round((used / lim) * 100)) : 0;
              return `<tr>
                <td><strong class="ltr mono">${esc(c.vpn_username)}</strong><br><small class="muted">${esc(c.service_code)}${c.protocol ? ' · ' + esc(c.protocol.toUpperCase()) : ''}${c.is_free ? ' · رایگان' : ''}</small></td>
                <td>${esc(c.username || '#' + c.user_id)}</td>
                <td><div class="ltr">${esc(fmtBytes(used))} / ${c.gb ? c.gb + ' GB' : '∞'}</div><div class="prog ${pct >= 90 ? 'err' : pct >= 70 ? 'warn' : ''}"><span style="width:${pct}%"></span></div></td>
                <td class="muted">${esc(c.expire_jalali)}</td>
                <td>${statusBadge(c.remote_status || 'unknown')}</td>
                <td><div class="row-actions">
                  <button type="button" class="btn btn-sm" data-c-sync="${esc(c.service_code)}">↻</button>
                  <button type="button" class="btn btn-sm" data-c-qr="${esc(c.subscription_url || '')}" data-c-name="${esc(c.vpn_username)}">QR</button>
                  <button type="button" class="btn btn-sm btn-ok" data-c-ext="${esc(c.service_code)}" data-c-name="${esc(c.vpn_username)}">تمدید</button>
                  <button type="button" class="btn btn-sm" data-c-toggle="${esc(c.service_code)}">روشن/خاموش</button>
                  <button type="button" class="btn btn-sm" data-c-reset="${esc(c.service_code)}">ریست</button>
                  <button type="button" class="btn btn-sm" data-c-tr="${esc(c.service_code)}">انتقال</button>
                  <button type="button" class="btn btn-sm btn-danger" data-c-del="${esc(c.service_code)}" data-c-name="${esc(c.vpn_username)}">حذف</button>
                </div></td>
              </tr>`;
            }).join('') : '<tr><td colspan="6" class="empty-state">کانفیگی یافت نشد.</td></tr>'}
          </tbody>
        </table></div>
        <div class="pager">
          <span>کل: ${fmtNum(d.total)} · صفحه ${cfgState.page} از ${pages}</span>
          <div class="pager-btns">
            <button type="button" class="btn btn-sm" id="cPrev"${cfgState.page <= 1 ? ' disabled' : ''}>قبلی</button>
            <button type="button" class="btn btn-sm" id="cNext"${cfgState.page >= pages ? ' disabled' : ''}>بعدی</button>
          </div>
        </div>
      </div>
    `;
    root.querySelector('#cfgAddBtn').addEventListener('click', () => Views.openCreateConfigModal());
    root.querySelector('#cfgSearchBtn').addEventListener('click', () => {
      cfgState.q = root.querySelector('#cfgQ').value.trim();
      cfgState.filter = root.querySelector('#cfgFilter').value;
      cfgState.page = 1;
      Views.configs(root);
    });
    root.querySelector('#cPrev').addEventListener('click', () => { cfgState.page--; Views.configs(root); });
    root.querySelector('#cNext').addEventListener('click', () => { cfgState.page++; Views.configs(root); });

    root.querySelectorAll('[data-c-sync]').forEach((b) => b.addEventListener('click', async () => {
      try { const r = await api('config_sync', { method: 'POST', body: { service_code: b.dataset.cSync } }); toast(r.message); Views.configs(root); }
      catch (e) { toast(e.message, 'err'); }
    }));
    root.querySelectorAll('[data-c-qr]').forEach((b) => b.addEventListener('click', () => {
      const url = b.dataset.cQr;
      if (!url) return toast('لینک اشتراک ثبت نشده است (ابتدا همگام‌سازی کنید).', 'err');
      openModal('QR کانفیگ ' + b.dataset.cName, `<div class="qr-box" id="qrM"></div><div class="field"><input readonly dir="ltr" value="${esc(url)}"></div><button type="button" class="btn btn-primary" id="qrCopy">کپی لینک</button>`, (mb) => {
        renderQr(mb.querySelector('#qrM'), url, 210);
        mb.querySelector('#qrCopy').addEventListener('click', () => copyText(url));
      });
    }));
    root.querySelectorAll('[data-c-ext]').forEach((b) => b.addEventListener('click', () => {
      openModal('تمدید و افزایش حجم: ' + b.dataset.cName, `
        <form id="fExt" class="auth-form">
          <div class="field"><label>افزودن روز</label><input name="add_days" type="number" min="0" value="30" dir="ltr"></div>
          <div class="field"><label>افزودن حجم (GB)</label><input name="add_gb" type="number" min="0" value="0" dir="ltr"></div>
          <div class="field"><label>یا تاریخ انقضای جدید (اختیاری)</label><input name="expire_date" type="date" dir="ltr"></div>
          <button type="submit" class="btn btn-primary">اعمال روی سرور</button>
        </form>
      `, (mb) => mb.querySelector('#fExt').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const fd = new FormData(ev.target);
        try {
          const r = await api('config_action', { method: 'POST', body: { service_code: b.dataset.cExt, op: 'extend', add_days: Number(fd.get('add_days') || 0), add_gb: Number(fd.get('add_gb') || 0), expire_date: fd.get('expire_date') } });
          closeModal(); toast(r.message); Views.configs(root);
        } catch (e) { toast(e.message, 'err'); }
      }));
    }));
    root.querySelectorAll('[data-c-toggle]').forEach((b) => b.addEventListener('click', async () => {
      try { const r = await api('config_action', { method: 'POST', body: { service_code: b.dataset.cToggle, op: 'toggle' } }); toast(r.message); Views.configs(root); }
      catch (e) { toast(e.message, 'err'); }
    }));
    root.querySelectorAll('[data-c-reset]').forEach((b) => b.addEventListener('click', () => {
      confirmDialog('ریست ترافیک', 'حجم مصرف‌شده این کانفیگ روی سرور صفر می‌شود.', 'ریست ترافیک', async () => {
        const r = await api('config_action', { method: 'POST', body: { service_code: b.dataset.cReset, op: 'reset_traffic' } });
        toast(r.message); Views.configs(root);
      });
    }));
    root.querySelectorAll('[data-c-tr]').forEach((b) => b.addEventListener('click', () => {
      openModal('انتقال کانفیگ به کاربر دیگر', `<form id="fTr" class="auth-form"><div class="field"><label>شناسه عددی کاربر مقصد (User ID)</label><input name="target_user_id" type="number" required dir="ltr"></div><button type="submit" class="btn btn-primary">انتقال</button></form>`, (mb) => {
        mb.querySelector('#fTr').addEventListener('submit', async (ev) => {
          ev.preventDefault();
          const fd = new FormData(ev.target);
          try { const r = await api('config_action', { method: 'POST', body: { service_code: b.dataset.cTr, op: 'transfer', target_user_id: Number(fd.get('target_user_id')) } }); closeModal(); toast(r.message); Views.configs(root); }
          catch (e) { toast(e.message, 'err'); }
        });
      });
    }));
    root.querySelectorAll('[data-c-del]').forEach((b) => b.addEventListener('click', () => {
      confirmDialog('حذف کانفیگ', `کانفیگ «${b.dataset.cName}» از سرور API و دیتابیس حذف خواهد شد.`, 'حذف دائمی', async () => {
        const r = await api('config_action', { method: 'POST', body: { service_code: b.dataset.cDel, op: 'delete' } });
        toast(r.message); Views.configs(root);
      });
    }));
  };

  /* ================= 5. SERVERS ================= */
  Views.servers = async function (root) {
    const d = await api('servers_list');
    root.innerHTML = `
      <div class="page-head">
        <div><h1>مدیریت سرورهای VPN</h1><p>اتصال امن HTTPS، کلیدهای API رمزنگاری‌شده AES-256-GCM و پایش واقعی سلامت</p></div>
        <button type="button" class="btn btn-primary btn-sm" id="srvAddBtn">＋ افزودن سرور</button>
      </div>
      <div class="grid-3">
        ${(d.items || []).map((s) => `
          <div class="card">
            <div class="card-head"><h3>${esc(s.name)}</h3>${statusBadge(s.last_status)}</div>
            <p class="muted ltr" style="margin:0 0 8px;word-break:break-all">${esc(s.base_url)}</p>
            <div style="font-size:12.5px;display:grid;gap:3px;margin-bottom:10px">
              <div>منطقه: ${esc(s.region || '—')} · گروه: ${s.group_id} · اولویت: ${s.priority}</div>
              <div>پاسخ API: ${s.last_latency_ms ? s.last_latency_ms + ' ms' : 'بررسی نشده'} · آخرین بررسی: ${esc(s.last_checked_jalali)}</div>
              <div>فروش: ${s.sales_enabled ? '<span class="text-ok">فعال</span>' : '<span class="text-err">متوقف</span>'} · کلید API: ${s.has_api_key ? '<span class="text-ok">رمزنگاری‌شده</span>' : '<span class="text-warn">تنظیم‌نشده</span>'}</div>
              <div>CPU / RAM / Disk: <span class="muted">${s.system_info ? esc(JSON.stringify(s.system_info).slice(0, 80)) : 'در API این سرور در دسترس نیست'}</span></div>
              ${s.last_error ? `<div class="text-err">${esc(s.last_error)}</div>` : ''}
            </div>
            <div class="row-actions">
              <button type="button" class="btn btn-sm btn-ok" data-srv-test="${s.id}">تست اتصال واقعی</button>
              <button type="button" class="btn btn-sm" data-srv-edit='${esc(JSON.stringify(s))}'>ویرایش</button>
              <button type="button" class="btn btn-sm btn-danger" data-srv-del="${s.id}">حذف</button>
            </div>
          </div>`).join('') || '<div class="card empty-state">سروری ثبت نشده است.</div>'}
      </div>
      <div class="card">
        <div class="card-head"><h3>گزارش خطاها و درخواست‌های API سرور</h3></div>
        <div class="table-wrap"><table>
          <thead><tr><th>سرور</th><th>متد</th><th>مسیر</th><th>کد</th><th>تأخیر</th><th>خطا</th><th>زمان</th></tr></thead>
          <tbody>
            ${(d.logs || []).length ? d.logs.map((l) => `
              <tr><td>${esc(l.server_name || '—')}</td><td class="ltr mono">${esc(l.method)}</td><td class="ltr mono">${esc(l.endpoint)}</td><td>${l.ok ? '<span class="badge badge-ok">' + (l.http_code || 200) + '</span>' : '<span class="badge badge-err">' + (l.http_code || 'ERR') + '</span>'}</td><td>${l.latency_ms ? l.latency_ms + ' ms' : '—'}</td><td class="text-err">${esc(l.error_message || '')}</td><td class="muted">${esc(l.created_jalali)}</td></tr>`).join('') : '<tr><td colspan="7" class="empty-state">گزارشی ثبت نشده است.</td></tr>'}
          </tbody>
        </table></div>
      </div>
    `;
    const openSrvForm = (s) => {
      openModal(s ? 'ویرایش سرور' : 'افزودن سرور جدید', `
        <form id="fSrv" class="auth-form">
          <input type="hidden" name="id" value="${esc(s ? s.id : 0)}">
          <div class="form-grid">
            <div class="field"><label>نام سرور</label><input name="name" required value="${esc(s ? s.name : '')}"></div>
            <div class="field"><label>منطقه</label><input name="region" value="${esc(s ? s.region : '')}"></div>
            <div class="field"><label>آدرس API (حتماً HTTPS)</label><input name="base_url" required dir="ltr" placeholder="https://panel.example.com" value="${esc(s ? s.base_url : '')}"></div>
            <div class="field"><label>کلید API ${s ? '(خالی = بدون تغییر)' : ''}</label><input name="api_key" type="password" dir="ltr"></div>
            <div class="field"><label>Group ID</label><input name="group_id" type="number" min="1" dir="ltr" value="${esc(s ? s.group_id : 1)}"></div>
            <div class="field"><label>ظرفیت (۰ = نامحدود)</label><input name="capacity" type="number" min="0" dir="ltr" value="${esc(s ? s.capacity : 0)}"></div>
            <div class="field"><label>اولویت</label><input name="priority" type="number" min="0" dir="ltr" value="${esc(s ? s.priority : 10)}"></div>
          </div>
          <div class="row-actions">
            <label class="check-row"><input type="checkbox" name="sales_enabled"${!s || s.sales_enabled ? ' checked' : ''}> فروش روی این سرور فعال باشد</label>
            <label class="check-row"><input type="checkbox" name="is_active"${!s || s.is_active ? ' checked' : ''}> فعال</label>
            <label class="check-row"><input type="checkbox" name="is_default"${s && s.is_default ? ' checked' : ''}> پیش‌فرض</label>
          </div>
          <button type="submit" class="btn btn-primary">ذخیره سرور</button>
        </form>
      `, (mb) => mb.querySelector('#fSrv').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const fd = new FormData(ev.target);
        try {
          const r = await api('server_save', { method: 'POST', body: {
            id: Number(fd.get('id') || 0), name: fd.get('name'), region: fd.get('region'), base_url: fd.get('base_url'), api_key: fd.get('api_key'),
            group_id: Number(fd.get('group_id') || 1), capacity: Number(fd.get('capacity') || 0), priority: Number(fd.get('priority') || 10),
            sales_enabled: fd.get('sales_enabled') === 'on', is_active: fd.get('is_active') === 'on', is_default: fd.get('is_default') === 'on',
          }});
          closeModal(); toast(r.message); Views.servers(root);
        } catch (e) { toast(e.message, 'err'); }
      }));
    };
    root.querySelector('#srvAddBtn').addEventListener('click', () => openSrvForm(null));
    root.querySelectorAll('[data-srv-edit]').forEach((b) => b.addEventListener('click', () => openSrvForm(JSON.parse(b.dataset.srvEdit))));
    root.querySelectorAll('[data-srv-test]').forEach((b) => b.addEventListener('click', async () => {
      b.disabled = true;
      try {
        const r = await api('server_test', { method: 'POST', body: { id: Number(b.dataset.srvTest) } });
        toast(r.status === 'online' ? `اتصال موفق (${r.latency_ms} ms)` : 'خطا: ' + (r.error || 'آفلاین'), r.status === 'online' ? 'ok' : 'err');
        Views.servers(root);
      } catch (e) { toast(e.message, 'err'); } finally { b.disabled = false; }
    }));
    root.querySelectorAll('[data-srv-del]').forEach((b) => b.addEventListener('click', () => {
      confirmDialog('حذف سرور', 'این سرور از لیست سرورهای متصل حذف می‌شود.', 'حذف', async () => {
        const r = await api('server_delete', { method: 'POST', body: { id: Number(b.dataset.srvDel) } });
        toast(r.message); Views.servers(root);
      });
    }));
  };

  /* ================= 6. PROTOCOLS ================= */
  Views.protocols = async function (root) {
    const d = await api('protocols_status');
    root.innerHTML = `
      <div class="page-head"><div><h1>مدیریت پروتکل‌های VPN</h1><p>وضعیت واقعی بر اساس قابلیت‌های شناسایی‌شده روی ${fmtNum(d.checked_servers)} سرور متصل</p></div></div>
      <div class="notice info" style="margin-bottom:16px">برای به‌روزرسانی لیست پروتکل‌ها، از بخش «مدیریت سرورها» روی دکمه «تست اتصال واقعی» بزنید.</div>
      <div class="grid-3">
        ${(d.items || []).map((p) => `
          <div class="card">
            <div class="card-head"><h3>${esc(p.label)}</h3>${p.available ? '<span class="badge badge-ok">فعال روی سرور</span>' : '<span class="badge badge-muted">شناسایی/پشتیبانی نشده</span>'}</div>
            <p class="muted" style="margin:0 0 8px">${esc(p.note)}</p>
            <div>${p.servers.length ? 'سرورها: ' + p.servers.map(esc).join('، ') : '<span class="text-warn">توسط زیرساخت متصل فعلی گزارش نشده است.</span>'}</div>
          </div>`).join('')}
      </div>
    `;
  };

  /* ================= 7. TRAFFIC ================= */
  Views.traffic = async function (root) {
    const d = await api('traffic_overview');
    root.innerHTML = `
      <div class="page-head"><div><h1>مانیتورینگ مصرف ترافیک</h1><p>بر اساس آخرین همگام‌سازی زنده از سرورهای متصل</p></div></div>
      ${(d.alerts || []).length ? `<div class="notice warn" style="margin-bottom:16px">⚠ هشدار سهمیه: ${d.alerts.length} کانفیگ به بالای ۹۰٪ مصرف رسیده‌اند.</div>` : ''}
      <div class="card">
        <div class="card-head"><h3>پرمصرف‌ترین کانفیگ‌ها</h3></div>
        <div class="table-wrap"><table>
          <thead><tr><th>کانفیگ</th><th>کاربر</th><th>مصرف‌شده</th><th>سهمیه</th><th>درصد</th><th>انقضا</th><th>وضعیت</th><th>عملیات</th></tr></thead>
          <tbody>
            ${(d.top || []).length ? d.top.map((r) => `
              <tr>
                <td class="ltr mono">${esc(r.vpn_username)}</td>
                <td>${esc(r.username || '—')}</td>
                <td class="ltr">${esc(fmtBytes(r.used_bytes))}</td>
                <td class="ltr">${Number(r.limit_bytes) > 0 ? esc(fmtBytes(r.limit_bytes)) : '∞'}</td>
                <td><div class="prog ${r.usage_pct >= 90 ? 'err' : r.usage_pct >= 70 ? 'warn' : ''}"><span style="width:${Math.min(100, r.usage_pct)}%"></span></div><small class="muted">${r.usage_pct}%</small></td>
                <td class="muted">${esc(r.expire_jalali)}</td>
                <td>${statusBadge(r.remote_status)}</td>
                <td><button type="button" class="btn btn-sm" data-t-sync="${esc(r.service_code)}">↻ بررسی و تعلیق در اتمام</button></td>
              </tr>`).join('') : '<tr><td colspan="8" class="empty-state">داده‌ای ثبت نشده است.</td></tr>'}
          </tbody>
        </table></div>
      </div>
    `;
    root.querySelectorAll('[data-t-sync]').forEach((b) => b.addEventListener('click', async () => {
      try { const r = await api('config_sync', { method: 'POST', body: { service_code: b.dataset.tSync, auto_suspend: true } }); toast(r.exhausted ? 'حجم تمام شده بود؛ تعلیق انجام شد.' : r.message); Views.traffic(root); }
      catch (e) { toast(e.message, 'err'); }
    }));
  };

  /* ================= 8. ORDERS & PAYMENTS ================= */
  let ordFilter = 'all';
  Views.orders = async function (root) {
    const d = await api('orders_overview', { params: { status: ordFilter } });
    root.innerHTML = `
      <div class="page-head">
        <div><h1>سفارش‌ها، رسیدها و درگاه‌های پرداخت</h1><p>تأیید اتمیک شارژ کیف پول و صدور واقعی کانفیگ پس از تأیید سفارش</p></div>
        <a class="btn btn-sm" href="admin_api.php?action=export_csv&type=orders">خروجی CSV سفارش‌ها</a>
      </div>
      <div class="grid-3">
        ${(d.gateways || []).map((g) => `<div class="card"><div class="card-head"><h3>${esc(g.name)}</h3>${g.configured ? '<span class="badge badge-ok">پیکربندی‌شده</span>' : '<span class="badge badge-muted">تنظیم‌نشده</span>'}</div><small class="muted">کلیدها در config.php سرور نگهداری می‌شوند.</small></div>`).join('')}
      </div>
      <div class="card">
        <div class="card-head">
          <h3>درخواست‌های شارژ کیف پول</h3>
          <select id="ordStatus">
            <option value="all">همه</option>
            <option value="pending"${ordFilter === 'pending' ? ' selected' : ''}>در انتظار</option>
            <option value="approved"${ordFilter === 'approved' ? ' selected' : ''}>تأییدشده</option>
            <option value="rejected"${ordFilter === 'rejected' ? ' selected' : ''}>ردشده</option>
          </select>
        </div>
        <div class="table-wrap"><table>
          <thead><tr><th>کد</th><th>کاربر</th><th>مبلغ</th><th>توضیح / رسید</th><th>وضعیت</th><th>تاریخ</th><th>عملیات</th></tr></thead>
          <tbody>
            ${(d.charges || []).length ? d.charges.map((c) => `
              <tr>
                <td class="ltr mono">${esc(c.charge_code || c.id)}</td>
                <td>${esc(c.username)}</td>
                <td>${esc(fmtToman(c.amount))}</td>
                <td>${esc(c.receipt_note || '')}${(safeUrl(c.receipt_image) || /^data\/receipts\/[a-zA-Z0-9._-]+$/.test(String(c.receipt_image || ''))) ? ` <a target="_blank" rel="noopener" href="${esc(c.receipt_image)}">[رسید]</a>` : ''}</td>
                <td>${statusBadge(c.status)}</td>
                <td class="muted">${esc(c.created_jalali)}</td>
                <td>${c.status === 'pending' ? `<div class="row-actions"><button type="button" class="btn btn-sm btn-ok" data-ch-ok="${esc(c.charge_code || c.id)}">تأیید</button><button type="button" class="btn btn-sm btn-danger" data-ch-no="${esc(c.charge_code || c.id)}">رد</button></div>` : '—'}</td>
              </tr>`).join('') : '<tr><td colspan="7" class="empty-state">موردی نیست.</td></tr>'}
          </tbody>
        </table></div>
      </div>
      <div class="card">
        <div class="card-head"><h3>سفارش‌های عمومی</h3></div>
        <div class="table-wrap"><table>
          <thead><tr><th>کد سفارش</th><th>مخاطب</th><th>سرویس</th><th>مبلغ</th><th>وضعیت</th><th>تاریخ</th><th>عملیات</th></tr></thead>
          <tbody>
            ${(d.public_orders || []).length ? d.public_orders.map((o) => `
              <tr>
                <td class="ltr mono">${esc(o.order_code)}</td>
                <td>${esc(o.contact || '—')}</td>
                <td>${esc(o.gb)} GB / ${esc(o.months)} ماه</td>
                <td>${esc(fmtToman(o.price))}</td>
                <td>${statusBadge(o.status)}</td>
                <td class="muted">${esc(o.created_jalali)}</td>
                <td>${o.status === 'pending' ? `<div class="row-actions"><button type="button" class="btn btn-sm btn-ok" data-po-ok="${esc(o.order_code)}">تأیید و ساخت کانفیگ</button><button type="button" class="btn btn-sm btn-danger" data-po-no="${esc(o.order_code)}">رد</button></div>` : esc(o.vpn_username || '—')}</td>
              </tr>`).join('') : '<tr><td colspan="7" class="empty-state">سفارشی نیست.</td></tr>'}
          </tbody>
        </table></div>
      </div>
    `;
    root.querySelector('#ordStatus').addEventListener('change', (ev) => { ordFilter = ev.target.value; Views.orders(root); });
    root.querySelectorAll('[data-ch-ok]').forEach((b) => b.addEventListener('click', async () => {
      try { const r = await api('charge_decide', { method: 'POST', body: { charge_code: b.dataset.chOk, decision: 'approve' } }); toast(r.message); Views.orders(root); } catch (e) { toast(e.message, 'err'); }
    }));
    root.querySelectorAll('[data-ch-no]').forEach((b) => b.addEventListener('click', async () => {
      try { const r = await api('charge_decide', { method: 'POST', body: { charge_code: b.dataset.chNo, decision: 'reject' } }); toast(r.message); Views.orders(root); } catch (e) { toast(e.message, 'err'); }
    }));
    root.querySelectorAll('[data-po-ok]').forEach((b) => b.addEventListener('click', async () => {
      try { const r = await api('order_decide', { method: 'POST', body: { order_code: b.dataset.poOk, decision: 'approve' } }); toast(r.message); Views.orders(root); } catch (e) { toast(e.message, 'err'); }
    }));
    root.querySelectorAll('[data-po-no]').forEach((b) => b.addEventListener('click', async () => {
      try { const r = await api('order_decide', { method: 'POST', body: { order_code: b.dataset.poNo, decision: 'reject' } }); toast(r.message); Views.orders(root); } catch (e) { toast(e.message, 'err'); }
    }));
  };

  /* ================= 9. PLANS & PROMOS ================= */
  Views.plans = async function (root) {
    const d = await api('plans_overview');
    const p = d.pricing || {};
    root.innerHTML = `
      <div class="page-head"><div><h1>پلن‌ها، تعرفه‌ها و کدهای تخفیف</h1></div></div>
      <form id="fPricing" class="card">
        <div class="card-head"><h3>تعرفه سراسری هر گیگابایت (تومان)</h3><button type="submit" class="btn btn-primary btn-sm">ذخیره تعرفه‌ها</button></div>
        <div class="form-grid">
          <div class="field"><label>قیمت عمومی هر GB</label><input name="price_per_gb_public" type="number" dir="ltr" value="${p.price_per_gb_public || 0}"></div>
          <div class="field"><label>قیمت نماینده هر GB</label><input name="price_per_gb_rep" type="number" dir="ltr" value="${p.price_per_gb_rep || 0}"></div>
          <div class="field"><label>هزینه هر ماه اضافه</label><input name="month_extra_fee" type="number" dir="ltr" value="${p.month_extra_fee || 0}"></div>
          <div class="field"><label>حداقل GB عمومی</label><input name="min_gb_public" type="number" dir="ltr" value="${p.min_gb_public || 25}"></div>
          <div class="field"><label>حداقل GB نماینده</label><input name="min_gb_rep" type="number" dir="ltr" value="${p.min_gb_rep || 1}"></div>
          <div class="field"><label>حداقل شارژ کیف پول</label><input name="min_charge" type="number" dir="ltr" value="${p.min_charge || 0}"></div>
        </div>
      </form>
      <div class="grid-2">
        <div class="card">
          <div class="card-head"><h3>پلن‌های اشتراک سفارشی</h3><button type="button" class="btn btn-primary btn-sm" id="btnAddPlan">＋ پلن جدید</button></div>
          <div class="table-wrap"><table>
            <thead><tr><th>عنوان</th><th>نوع</th><th>حجم / مدت</th><th>قیمت</th><th></th></tr></thead>
            <tbody>
              ${(d.plans || []).length ? d.plans.map((pl) => `<tr><td>${esc(pl.title)}</td><td><span class="badge badge-info">${esc(pl.plan_type)}</span></td><td>${pl.is_unlimited ? '∞' : pl.traffic_gb + ' GB'} / ${pl.duration_days} روز</td><td>${esc(fmtToman(pl.promo_price != null ? pl.promo_price : pl.price))}</td><td><button type="button" class="btn btn-sm btn-danger" data-pl-del="${pl.id}">حذف</button></td></tr>`).join('') : '<tr><td colspan="5" class="empty-state">پلنی ثبت نشده است.</td></tr>'}
            </tbody>
          </table></div>
        </div>
        <div class="card">
          <div class="card-head"><h3>کدهای تخفیف</h3><button type="button" class="btn btn-primary btn-sm" id="btnAddPromo">＋ کد جدید</button></div>
          <div class="table-wrap"><table>
            <thead><tr><th>کد</th><th>تخفیف</th><th>انقضا</th><th></th></tr></thead>
            <tbody>
              ${(d.promos || []).length ? d.promos.map((pr) => `<tr><td class="ltr mono"><strong>${esc(pr.code)}</strong></td><td>${pr.discount_type === 'percent' ? pr.discount_value + '%' : esc(fmtToman(pr.discount_value))}</td><td class="muted">${esc(pr.expires_jalali)}</td><td><button type="button" class="btn btn-sm btn-danger" data-pr-del="${pr.id}">حذف</button></td></tr>`).join('') : '<tr><td colspan="4" class="empty-state">کد تخفیفی ثبت نشده است.</td></tr>'}
            </tbody>
          </table></div>
        </div>
      </div>
    `;
    root.querySelector('#fPricing').addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const body = Object.fromEntries(new FormData(ev.target).entries());
      try { const r = await api('pricing_save', { method: 'POST', body }); toast(r.message); } catch (e) { toast(e.message, 'err'); }
    });
    root.querySelector('#btnAddPlan').addEventListener('click', () => {
      openModal('افزودن پلن اشتراک', `
        <form id="fPlan" class="auth-form">
          <div class="field"><label>عنوان پلن</label><input name="title" required></div>
          <div class="form-grid">
            <div class="field"><label>نوع</label><select name="plan_type"><option value="daily">روزانه</option><option value="weekly">هفتگی</option><option value="monthly" selected>ماهانه</option><option value="multi_month">چندماهه</option><option value="traffic">حجمی</option><option value="unlimited">نامحدود</option><option value="custom">سفارشی</option></select></div>
            <div class="field"><label>مدت (روز)</label><input name="duration_days" type="number" value="30" dir="ltr"></div>
            <div class="field"><label>حجم (GB)</label><input name="traffic_gb" type="number" value="50" dir="ltr"></div>
            <div class="field"><label>محدودیت دستگاه</label><input name="device_limit" type="number" value="0" dir="ltr"></div>
            <div class="field"><label>قیمت (تومان)</label><input name="price" type="number" value="150000" dir="ltr"></div>
            <div class="field"><label>قیمت تخفیف‌خورده (اختیاری)</label><input name="promo_price" type="number" dir="ltr"></div>
          </div>
          <label class="check-row"><input type="checkbox" name="is_unlimited"> نامحدود</label>
          <label class="check-row"><input type="checkbox" name="auto_renew"> تمدید خودکار</label>
          <label class="check-row"><input type="checkbox" name="enabled" checked> فعال</label>
          <button type="submit" class="btn btn-primary">ذخیره پلن</button>
        </form>
      `, (mb) => mb.querySelector('#fPlan').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const fd = new FormData(ev.target);
        try {
          const r = await api('plan_save', { method: 'POST', body: {
            title: fd.get('title'), plan_type: fd.get('plan_type'), duration_days: Number(fd.get('duration_days') || 0),
            traffic_gb: Number(fd.get('traffic_gb') || 0), device_limit: Number(fd.get('device_limit') || 0),
            price: Number(fd.get('price') || 0), promo_price: fd.get('promo_price'),
            is_unlimited: fd.get('is_unlimited') === 'on', auto_renew: fd.get('auto_renew') === 'on', enabled: fd.get('enabled') === 'on',
          }});
          closeModal(); toast(r.message); Views.plans(root);
        } catch (e) { toast(e.message, 'err'); }
      }));
    });
    root.querySelector('#btnAddPromo').addEventListener('click', () => {
      openModal('افزودن کد تخفیف', `
        <form id="fPromo" class="auth-form">
          <div class="field"><label>کد تخفیف (انگلیسی)</label><input name="code" required dir="ltr" placeholder="NOWRUZ20"></div>
          <div class="form-grid">
            <div class="field"><label>نوع</label><select name="discount_type"><option value="percent">درصدی</option><option value="fixed">مبلغ ثابت (تومان)</option></select></div>
            <div class="field"><label>مقدار</label><input name="discount_value" type="number" min="1" required dir="ltr"></div>
            <div class="field"><label>حداقل سفارش (تومان)</label><input name="min_amount" type="number" value="0" dir="ltr"></div>
            <div class="field"><label>سقف استفاده (۰=نامحدود)</label><input name="max_uses" type="number" value="0" dir="ltr"></div>
          </div>
          <div class="field"><label>تاریخ انقضا</label><input name="expires_at" type="date" dir="ltr"></div>
          <button type="submit" class="btn btn-primary">ذخیره کد تخفیف</button>
        </form>
      `, (mb) => mb.querySelector('#fPromo').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const body = Object.fromEntries(new FormData(ev.target).entries());
        try { const r = await api('promo_save', { method: 'POST', body }); closeModal(); toast(r.message); Views.plans(root); } catch (e) { toast(e.message, 'err'); }
      }));
    });
    root.querySelectorAll('[data-pl-del]').forEach((b) => b.addEventListener('click', async () => { await api('plan_delete', { method: 'POST', body: { id: Number(b.dataset.plDel) } }); Views.plans(root); }));
    root.querySelectorAll('[data-pr-del]').forEach((b) => b.addEventListener('click', async () => { await api('promo_delete', { method: 'POST', body: { id: Number(b.dataset.prDel) } }); Views.plans(root); }));
  };

  /* ================= 10. RESELLERS ================= */
  Views.resellers = async function (root) {
    const d = await api('resellers_overview');
    root.innerHTML = `
      <div class="page-head"><div><h1>مدیریت نمایندگان فروش</h1><p>قیمت عمده، کمیسیون، مشتریان و صف درخواست‌های نمایندگی</p></div></div>
      ${(d.requests || []).length ? `<div class="card"><div class="card-head"><h3>درخواست‌های در انتظار نمایندگی</h3></div><div class="table-wrap"><table>
        <thead><tr><th>کاربر</th><th>توضیح</th><th>تاریخ</th><th>عملیات</th></tr></thead>
        <tbody>${d.requests.map((rr) => `<tr><td>${esc(rr.username)}</td><td>${esc(rr.note || '—')}</td><td class="muted">${esc(rr.created_jalali)}</td><td><div class="row-actions"><button type="button" class="btn btn-sm btn-ok" data-rr-ok="${rr.id}">تأیید</button><button type="button" class="btn btn-sm btn-danger" data-rr-no="${rr.id}">رد</button></div></td></tr>`).join('')}</tbody>
      </table></div></div>` : ''}
      <div class="card"><div class="card-head"><h3>لیست نمایندگان فعال</h3></div>
        <div class="table-wrap"><table>
          <thead><tr><th>نماینده</th><th>موجودی</th><th>قیمت هر GB</th><th>فروش کل</th><th>کمیسیون</th><th>مشتریان</th><th>وضعیت</th><th>عملیات</th></tr></thead>
          <tbody>
            ${(d.resellers || []).length ? d.resellers.map((r) => `
              <tr>
                <td><strong>${esc(r.username)}</strong></td>
                <td>${esc(fmtToman(r.balance))}</td>
                <td>${r.custom_price_per_gb ? esc(fmtToman(r.custom_price_per_gb)) : 'پیش‌فرض'}</td>
                <td>${esc(fmtToman(r.total_sales))}</td>
                <td>${esc(r.commission_percent || 0)}% (${esc(fmtToman(r.commission_amount))})</td>
                <td>${fmtNum(r.customer_count)}</td>
                <td>${statusBadge(r.rep_suspended ? 'disabled' : 'active')}</td>
                <td><button type="button" class="btn btn-sm" data-rep-edit='${esc(JSON.stringify(r))}'>تنظیمات</button></td>
              </tr>`).join('') : '<tr><td colspan="8" class="empty-state">نماینده‌ای ثبت نشده است.</td></tr>'}
          </tbody>
        </table></div>
      </div>
    `;
    root.querySelectorAll('[data-rr-ok]').forEach((b) => b.addEventListener('click', async () => { const r = await api('rep_request_decide', { method: 'POST', body: { request_id: Number(b.dataset.rrOk), approve: true } }); toast(r.message); Views.resellers(root); }));
    root.querySelectorAll('[data-rr-no]').forEach((b) => b.addEventListener('click', async () => { const r = await api('rep_request_decide', { method: 'POST', body: { request_id: Number(b.dataset.rrNo), approve: false } }); toast(r.message); Views.resellers(root); }));
    root.querySelectorAll('[data-rep-edit]').forEach((b) => b.addEventListener('click', () => {
      const r = JSON.parse(b.dataset.repEdit);
      openModal('تنظیمات نماینده: ' + r.username, `
        <form id="fRep" class="auth-form">
          <div class="field"><label>قیمت عمده هر GB (تومان)</label><input name="wholesale_price_per_gb" type="number" dir="ltr" value="${esc(r.custom_price_per_gb || '')}"></div>
          <div class="field"><label>درصد کمیسیون</label><input name="commission_percent" type="number" step="0.5" min="0" max="100" dir="ltr" value="${esc(r.commission_percent || 0)}"></div>
          <div class="field"><label>یادداشت</label><input name="notes" value="${esc(r.rep_notes || '')}"></div>
          <label class="check-row"><input type="checkbox" name="suspended"${r.rep_suspended ? ' checked' : ''}> تعلیق موقت دسترسی نماینده</label>
          <button type="submit" class="btn btn-primary">ذخیره</button>
        </form>
      `, (mb) => mb.querySelector('#fRep').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const fd = new FormData(ev.target);
        try {
          const res = await api('reseller_update', { method: 'POST', body: { user_id: r.id, wholesale_price_per_gb: fd.get('wholesale_price_per_gb'), commission_percent: Number(fd.get('commission_percent') || 0), notes: fd.get('notes'), suspended: fd.get('suspended') === 'on' } });
          closeModal(); toast(res.message); Views.resellers(root);
        } catch (e) { toast(e.message, 'err'); }
      }));
    }));
  };

  /* ================= 11. TICKETS ================= */
  Views.tickets = async function (root) {
    const d = await api('tickets_list');
    root.innerHTML = `
      <div class="page-head"><div><h1>تیکت‌ها و پشتیبانی کاربران</h1></div></div>
      <div class="card"><div class="card-head"><h3>تیکت‌های سیستم</h3></div>
        <div class="table-wrap"><table>
          <thead><tr><th>#</th><th>موضوع</th><th>کاربر</th><th>دسته‌بندی</th><th>اولویت</th><th>وضعیت</th><th>آخرین بروزرسانی</th><th></th></tr></thead>
          <tbody>
            ${(d.tickets || []).length ? d.tickets.map((t) => `
              <tr>
                <td class="mono">${t.id}</td><td><strong>${esc(t.subject)}</strong></td><td>${esc(t.username)}</td><td>${esc(t.category)}</td>
                <td><span class="badge ${t.priority === 'urgent' ? 'badge-err' : t.priority === 'high' ? 'badge-warn' : 'badge-muted'}">${esc(t.priority)}</span></td>
                <td>${statusBadge(t.status)}</td><td class="muted">${esc(t.updated_jalali)}</td>
                <td><button type="button" class="btn btn-sm btn-primary" data-tk-open="${t.id}">مشاهده و پاسخ</button></td>
              </tr>`).join('') : '<tr><td colspan="8" class="empty-state">تیکتی ثبت نشده است.</td></tr>'}
          </tbody>
        </table></div>
      </div>
      ${(d.legacy_messages || []).length ? `<div class="card"><div class="card-head"><h3>پیام‌های پشتیبانی قبلی</h3></div><div class="table-wrap"><table>
        <thead><tr><th>کاربر</th><th>پیام</th><th>وضعیت</th><th>عملیات</th></tr></thead>
        <tbody>${d.legacy_messages.map((m) => `<tr><td>${esc(m.username || '—')}</td><td>${esc(m.message)}${m.reply ? `<div class="text-ok">پاسخ: ${esc(m.reply)}</div>` : ''}</td><td>${statusBadge(m.status)}</td><td><button type="button" class="btn btn-sm" data-lg-rep="${m.id}">پاسخ</button></td></tr>`).join('')}</tbody>
      </table></div></div>` : ''}
    `;
    root.querySelectorAll('[data-tk-open]').forEach((b) => b.addEventListener('click', () => openTicketDrawer(Number(b.dataset.tkOpen))));
    root.querySelectorAll('[data-lg-rep]').forEach((b) => b.addEventListener('click', () => {
      openModal('پاسخ به پیام پشتیبانی', `<form id="fLg" class="auth-form"><div class="field"><textarea name="reply" required></textarea></div><button type="submit" class="btn btn-primary">ارسال پاسخ</button></form>`, (mb) => {
        mb.querySelector('#fLg').addEventListener('submit', async (ev) => {
          ev.preventDefault();
          const r = await api('legacy_support_reply', { method: 'POST', body: { id: Number(b.dataset.lgRep), reply: new FormData(ev.target).get('reply') } });
          closeModal(); toast(r.message); Views.tickets(root);
        });
      });
    }));
  };

  async function openTicketDrawer(tid) {
    const d = await api('ticket_detail', { params: { id: tid } });
    const t = d.ticket;
    openDrawer(`تیکت #${t.id}: ${t.subject}`, `
      <div class="row-actions">${statusBadge(t.status)}<span class="badge badge-info">کاربر: ${esc(t.username)}</span></div>
      <div class="msg-list">
        ${(d.messages || []).map((m) => `<div class="msg-bubble ${m.author === 'admin' ? 'admin' : ''}"><div class="msg-meta">${m.author === 'admin' ? 'پشتیبانی' : esc(t.username)} · ${esc(m.created_jalali)}</div>${esc(m.body)}</div>`).join('')}
        ${(d.notes || []).map((n) => `<div class="msg-bubble note"><div class="msg-meta">یادداشت داخلی · ${esc(n.actor)} · ${esc(n.created_jalali)}</div>${esc(n.note)}</div>`).join('')}
      </div>
      <form id="fTkReply" class="card">
        <div class="field"><label>پاسخ به کاربر</label><textarea name="body" required></textarea></div>
        <div class="form-grid" style="margin:10px 0">
          <div class="field"><label>وضعیت جدید</label><select name="status"><option value="answered">پاسخ‌داده‌شده</option><option value="waiting">در انتظار بررسی</option><option value="closed">بسته</option></select></div>
        </div>
        <button type="submit" class="btn btn-primary btn-sm">ارسال پاسخ</button>
      </form>
      <form id="fTkNote" class="card">
        <div class="field"><label>یادداشت داخلی ادمین + اولویت</label><input name="internal_note" placeholder="فقط برای ادمین‌ها نمایش داده می‌شود"></div>
        <div class="toolbar" style="margin-top:8px">
          <select name="priority"><option value="low">کم</option><option value="normal" selected>عادی</option><option value="high">بالا</option><option value="urgent">فوری</option></select>
          <button type="submit" class="btn btn-sm">ذخیره متادیتا</button>
        </div>
      </form>
    `, (body) => {
      body.querySelector('#fTkReply').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const fd = new FormData(ev.target);
        const r = await api('ticket_reply', { method: 'POST', body: { ticket_id: tid, body: fd.get('body'), status: fd.get('status') } });
        toast(r.message); openTicketDrawer(tid);
      });
      body.querySelector('#fTkNote').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const fd = new FormData(ev.target);
        const r = await api('ticket_meta', { method: 'POST', body: { ticket_id: tid, priority: fd.get('priority'), internal_note: fd.get('internal_note') } });
        toast(r.message); openTicketDrawer(tid);
      });
    });
  }

  /* ================= 12. TELEGRAM ================= */
  Views.telegram = async function (root) {
    const d = await api('telegram_overview');
    const s = d.settings || {};
    root.innerHTML = `
      <div class="page-head"><div><h1>اتصال ربات تلگرام</h1><p>اعلان‌های خودکار رویدادها و ارسال پیام مدیریتی</p></div>${d.configured ? '<span class="badge badge-ok">توکن و Chat ID متصل</span>' : '<span class="badge badge-warn">در config.php تنظیم نشده</span>'}</div>
      <div class="grid-2">
        <form id="fTgSet" class="card">
          <div class="card-head"><h3>رویدادهای اعلان خودکار</h3></div>
          <div style="display:grid;gap:10px;margin-bottom:14px">
            <label class="check-row"><input type="checkbox" name="notify_new_order"${s.notify_new_order ? ' checked' : ''}> خرید و سفارش جدید</label>
            <label class="check-row"><input type="checkbox" name="notify_new_config"${s.notify_new_config ? ' checked' : ''}> ساخت کانفیگ جدید</label>
            <label class="check-row"><input type="checkbox" name="notify_expiry"${s.notify_expiry ? ' checked' : ''}> هشدار انقضای اشتراک</label>
            <label class="check-row"><input type="checkbox" name="notify_traffic"${s.notify_traffic ? ' checked' : ''}> هشدار مصرف ترافیک</label>
            <label class="check-row"><input type="checkbox" name="notify_server_down"${s.notify_server_down ? ' checked' : ''}> هشدار قطعی سرور</label>
            <label class="check-row"><input type="checkbox" name="notify_ticket"${s.notify_ticket ? ' checked' : ''}> تیکت پشتیبانی جدید</label>
          </div>
          <button type="submit" class="btn btn-primary btn-sm">ذخیره تنظیمات</button>
        </form>
        <form id="fTgSend" class="card">
          <div class="card-head"><h3>ارسال پیام آزمایشی / گزارش فوری</h3></div>
          <div class="field" style="margin-bottom:12px"><textarea name="message" required placeholder="متن پیام برای ارسال به چت ادمین..."></textarea></div>
          <button type="submit" class="btn btn-primary btn-sm">ارسال در تلگرام</button>
        </form>
      </div>
      <div class="card"><div class="card-head"><h3>رویدادهای اخیر تلگرام</h3></div><div class="table-wrap"><table>
        <thead><tr><th>نوع</th><th>متن</th><th>وضعیت</th><th>زمان</th></tr></thead>
        <tbody>${(d.events || []).length ? d.events.map((e) => `<tr><td>${esc(e.event_type)}</td><td>${esc(String(e.payload || '').slice(0, 140))}</td><td>${statusBadge(e.status === 'sent' ? 'online' : 'offline')}</td><td class="muted">${esc(e.created_jalali)}</td></tr>`).join('') : '<tr><td colspan="4" class="empty-state">رویدادی ثبت نشده است.</td></tr>'}</tbody>
      </table></div></div>
    `;
    root.querySelector('#fTgSet').addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const fd = new FormData(ev.target);
      const body = {};
      ['notify_new_order', 'notify_new_config', 'notify_expiry', 'notify_traffic', 'notify_server_down', 'notify_ticket'].forEach((k) => { body[k] = fd.get(k) === 'on'; });
      const r = await api('telegram_save', { method: 'POST', body });
      toast(r.message);
    });
    root.querySelector('#fTgSend').addEventListener('submit', async (ev) => {
      ev.preventDefault();
      try { const r = await api('telegram_send', { method: 'POST', body: { message: new FormData(ev.target).get('message') } }); toast(r.message); Views.telegram(root); } catch (e) { toast(e.message, 'err'); }
    });
  };

  /* ================= 13. SECURITY, RBAC, 2FA & BACKUPS ================= */
  Views.security = async function (root) {
    const d = await api('security_overview');
    const roles = d.roles || {};
    root.innerHTML = `
      <div class="page-head"><div><h1>امنیت، نقش‌های مدیران، 2FA و بکاپ</h1><p>مدیریت دسترسی مبتنی بر نقش (RBAC)، نشست‌های فعال، لاگ ورود و پشتیبان‌گیری خودکار</p></div>
        <div class="row-actions">
          <button type="button" class="btn btn-sm" id="btnSetup2fa">فعال‌سازی 2FA</button>
          <button type="button" class="btn btn-primary btn-sm" id="btnAddAdmin">＋ افزودن مدیر</button>
        </div>
      </div>
      <div class="grid-2">
        <div class="card"><div class="card-head"><h3>حساب‌های مدیر</h3></div><div class="table-wrap"><table>
          <thead><tr><th>نام کاربری</th><th>نقش</th><th>2FA</th><th>وضعیت</th><th>آخرین ورود</th><th></th></tr></thead>
          <tbody>${(d.admins || []).length ? d.admins.map((a) => `<tr><td><strong>${esc(a.username)}</strong><br><small class="muted">${esc(a.display_name)}</small></td><td><span class="badge badge-info">${esc((roles[a.role] || {}).label || a.role)}</span></td><td>${a.totp_enabled ? '<span class="text-ok">فعال</span>' : '<span class="muted">غیرفعال</span>'}</td><td>${statusBadge(a.disabled ? 'disabled' : 'active')}</td><td class="muted">${esc(a.last_login_jalali)}</td><td><button type="button" class="btn btn-sm" data-adm-tog="${a.id}">${a.disabled ? 'فعال' : 'تعلیق'}</button></td></tr>`).join('') : '<tr><td colspan="6" class="empty-state">فقط حساب owner (config.php) فعال است.</td></tr>'}</tbody>
        </table></div></div>
        <div class="card"><div class="card-head"><h3>پشتیبان‌گیری دیتابیس</h3><button type="button" class="btn btn-ok btn-sm" id="btnRunBackup">بکاپ فوری</button></div>
          ${d.backup_error ? `<div class="notice warn">${esc(d.backup_error)}</div>` : ''}
          <div class="table-wrap"><table>
            <thead><tr><th>فایل</th><th>حجم</th><th>تاریخ</th><th></th></tr></thead>
            <tbody>${(d.backups || []).length ? d.backups.map((b) => `<tr><td class="ltr mono">${esc(b.name)}</td><td>${b.size_kb} KB</td><td class="muted">${esc(b.date_jalali)}</td><td><a class="btn btn-sm" href="admin_api.php?action=backup_download&file=${encodeURIComponent(b.name)}">دانلود</a></td></tr>`).join('') : '<tr><td colspan="4" class="empty-state">بکاپی ثبت نشده است.</td></tr>'}</tbody>
          </table></div>
        </div>
      </div>
      <div class="card"><div class="card-head"><h3>نشست‌های فعال و تاریخچه ورود</h3></div><div class="table-wrap"><table>
        <thead><tr><th>مدیر</th><th>نقش</th><th>IP</th><th>آخرین فعالیت</th><th>وضعیت</th><th></th></tr></thead>
        <tbody>${(d.sessions || []).length ? d.sessions.map((s) => `<tr><td>${esc(s.admin_actor)}</td><td>${esc(s.role)}</td><td class="ltr mono">${esc(s.ip_address)}</td><td class="muted">${esc(s.last_seen_jalali)}</td><td>${s.revoked_at ? '<span class="badge badge-muted">باطل‌شده</span>' : '<span class="badge badge-ok">فعال</span>'}</td><td>${s.revoked_at ? '' : `<button type="button" class="btn btn-sm btn-danger" data-sess-rev="${s.id}">خاتمه نشست</button>`}</td></tr>`).join('') : '<tr><td colspan="6" class="empty-state">نشستی ثبت نشده است.</td></tr>'}</tbody>
      </table></div></div>
      <div class="card"><div class="card-head"><h3>لاگ کامل عملیات مدیران (Audit Log)</h3></div><div class="table-wrap"><table>
        <thead><tr><th>مدیر</th><th>عملیات</th><th>جزئیات</th><th>زمان</th></tr></thead>
        <tbody>${(d.audits || []).length ? d.audits.map((a) => `<tr><td>${esc(a.actor)}</td><td class="ltr mono">${esc(a.action)}</td><td>${esc(a.detail)}</td><td class="muted">${esc(a.created_jalali)}</td></tr>`).join('') : '<tr><td colspan="4" class="empty-state">موردی نیست.</td></tr>'}</tbody>
      </table></div></div>
    `;
    root.querySelector('#btnRunBackup').addEventListener('click', async () => { try { const r = await api('backup_run', { method: 'POST' }); toast(r.message); Views.security(root); } catch (e) { toast(e.message, 'err'); } });
    root.querySelector('#btnAddAdmin').addEventListener('click', () => {
      openModal('افزودن حساب مدیر جدید', `
        <form id="fAdm" class="auth-form">
          <div class="field"><label>نام کاربری</label><input name="username" required dir="ltr"></div>
          <div class="field"><label>نام نمایشی</label><input name="display_name"></div>
          <div class="field"><label>نقش و سطح دسترسی</label><select name="role">${Object.entries(roles).map(([k, v]) => `<option value="${k}">${esc(v.label)}</option>`).join('')}</select></div>
          <div class="field"><label>رمز عبور (حداقل ۸ کاراکتر)</label><input name="password" type="password" required minlength="8" dir="ltr"></div>
          <button type="submit" class="btn btn-primary">ذخیره مدیر</button>
        </form>
      `, (mb) => mb.querySelector('#fAdm').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        try { const r = await api('admin_save', { method: 'POST', body: Object.fromEntries(new FormData(ev.target).entries()) }); closeModal(); toast(r.message); Views.security(root); } catch (e) { toast(e.message, 'err'); }
      }));
    });
    root.querySelector('#btnSetup2fa').addEventListener('click', async () => {
      try {
        const s = await api('totp_setup', { method: 'POST' });
        openModal('فعال‌سازی احراز هویت دو‌مرحله‌ای (2FA)', `
          <div class="qr-box" id="totpQr"></div>
          <div class="field"><label>کلید دستی</label><input readonly dir="ltr" value="${esc(s.secret)}"></div>
          <form id="f2faEn" class="auth-form"><div class="field"><label>کد ۶ رقمی برنامه Authenticator</label><input name="code" required dir="ltr"></div><button type="submit" class="btn btn-primary">تأیید و فعال‌سازی</button></form>
        `, (mb) => {
          renderQr(mb.querySelector('#totpQr'), s.uri, 190);
          mb.querySelector('#f2faEn').addEventListener('submit', async (ev) => {
            ev.preventDefault();
            try {
              const r = await api('totp_enable', { method: 'POST', body: { code: new FormData(ev.target).get('code') } });
              openModal('کدهای بازیابی 2FA (یک‌بارمصرف)', `<div class="notice warn">${esc(r.message)}</div><pre class="ltr mono" style="padding:12px;background:#0f0b24;border-radius:10px">${esc((r.backup_codes || []).join('\n'))}</pre>`);
            } catch (e) { toast(e.message, 'err'); }
          });
        });
      } catch (e) { toast(e.message, 'err'); }
    });
    root.querySelectorAll('[data-adm-tog]').forEach((b) => b.addEventListener('click', async () => { await api('admin_toggle', { method: 'POST', body: { id: Number(b.dataset.admTog) } }); Views.security(root); }));
    root.querySelectorAll('[data-sess-rev]').forEach((b) => b.addEventListener('click', async () => { await api('session_revoke', { method: 'POST', body: { id: Number(b.dataset.sessRev) } }); Views.security(root); }));
  };

  window.APViews = Views;
})();
