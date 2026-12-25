<?php
declare(strict_types=1);

require_once __DIR__ . '/admin_lib/bootstrap.php';
require_once __DIR__ . '/admin_lib/auth.php';

apSecurityHeaders(false);
apEnsureSchema();
$csrf = apCsrfToken();
$admin = apCurrentAdmin();
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <meta name="robots" content="noindex,nofollow">
  <meta name="csrf-token" content="<?= e($csrf) ?>">
  <title>ASAM PING | پنل مدیریت حرفه‌ای VPN</title>
  <link rel="stylesheet" href="assets/admin/admin.css?v=1">
</head>
<body class="ap-body" data-authenticated="<?= $admin ? '1' : '0' ?>">

<!-- Toast Notifications -->
<div id="toastRoot" class="toast-root" aria-live="polite"></div>

<!-- Login & 2FA Gate -->
<div id="authView" class="auth-wrap<?= $admin ? ' hidden' : '' ?>">
  <div class="auth-glow"></div>
  <div class="auth-card">
    <div class="auth-brand">
      <div class="brand-mark">A</div>
      <div>
        <div class="brand-title">ASAM PING</div>
        <div class="brand-sub">مرکز فرماندهی و مدیریت حرفه‌ای VPN</div>
      </div>
    </div>

    <form id="loginForm" class="auth-form" autocomplete="off">
      <div class="field">
        <label for="loginUsername">نام کاربری مدیر (برای مدیر اصلی خالی بگذارید)</label>
        <input id="loginUsername" name="username" type="text" dir="ltr" placeholder="owner یا نام کاربری مدیر">
      </div>
      <div class="field">
        <label for="loginPassword">رمز عبور</label>
        <input id="loginPassword" name="password" type="password" dir="ltr" required placeholder="••••••••">
      </div>
      <button type="submit" class="btn btn-primary btn-block" id="loginSubmit">ورود امن به پنل مدیریت</button>
    </form>

    <form id="totpForm" class="auth-form hidden" autocomplete="off">
      <div class="notice info">کد ۶ رقمی برنامه احراز هویت (Authenticator) یا یکی از کدهای بازیابی را وارد کنید.</div>
      <div class="field">
        <label for="totpCode">کد تأیید دو‌مرحله‌ای</label>
        <input id="totpCode" name="code" type="text" dir="ltr" inputmode="numeric" required placeholder="123456">
      </div>
      <button type="submit" class="btn btn-primary btn-block">تأیید و ورود</button>
      <button type="button" class="btn btn-ghost btn-block" data-action="back-to-login">بازگشت</button>
    </form>

    <div id="authError" class="notice err hidden"></div>
    <div class="auth-foot">
      <span>محافظت‌شده با CSRF · Rate Limit · RBAC · 2FA</span>
      <a href="amir.php">پنل قدیمی</a>
    </div>
  </div>
</div>

<!-- Main Admin App Shell -->
<div id="appShell" class="app-shell<?= $admin ? '' : ' hidden' ?>">
  <aside id="sidebar" class="sidebar" aria-label="منوی اصلی">
    <div class="sidebar-head">
      <div class="brand-row">
        <div class="brand-mark sm">A</div>
        <div class="brand-text">
          <strong>ASAM PING</strong>
          <small>پنل مدیریت VPN</small>
        </div>
      </div>
      <button type="button" class="icon-btn mobile-only" data-action="close-sidebar" aria-label="بستن منو">✕</button>
    </div>

    <nav id="sideNav" class="side-nav">
      <div class="nav-group-label">نمای کلی</div>
      <button type="button" class="nav-item active" data-route="dashboard">
        <span class="nav-ico">◈</span><span>داشبورد</span>
      </button>

      <div class="nav-group-label">کاربران و فروش</div>
      <button type="button" class="nav-item" data-route="users">
        <span class="nav-ico">👥</span><span>مدیریت کاربران</span>
      </button>
      <button type="button" class="nav-item" data-route="wallet">
        <span class="nav-ico">💳</span><span>کیف پول و تراکنش‌ها</span>
      </button>
      <button type="button" class="nav-item" data-route="orders">
        <span class="nav-ico">🧾</span><span>سفارش‌ها و پرداخت‌ها</span>
        <span class="nav-badge hidden" id="badgeOrders">0</span>
      </button>
      <button type="button" class="nav-item" data-route="plans">
        <span class="nav-ico">🏷</span><span>پلن‌ها و کد تخفیف</span>
      </button>
      <button type="button" class="nav-item" data-route="resellers">
        <span class="nav-ico">🤝</span><span>نمایندگان فروش</span>
      </button>

      <div class="nav-group-label">زیرساخت VPN</div>
      <button type="button" class="nav-item" data-route="configs">
        <span class="nav-ico">🔐</span><span>کانفیگ‌های VPN</span>
      </button>
      <button type="button" class="nav-item" data-route="servers">
        <span class="nav-ico">🖥</span><span>مدیریت سرورها</span>
      </button>
      <button type="button" class="nav-item" data-route="protocols">
        <span class="nav-ico">🧭</span><span>پروتکل‌ها</span>
      </button>
      <button type="button" class="nav-item" data-route="traffic">
        <span class="nav-ico">📊</span><span>مصرف ترافیک</span>
      </button>

      <div class="nav-group-label">ارتباطات و سیستم</div>
      <button type="button" class="nav-item" data-route="tickets">
        <span class="nav-ico">💬</span><span>تیکت و پشتیبانی</span>
        <span class="nav-badge hidden" id="badgeTickets">0</span>
      </button>
      <button type="button" class="nav-item" data-route="telegram">
        <span class="nav-ico">✈</span><span>ربات تلگرام</span>
      </button>
      <button type="button" class="nav-item" data-route="security">
        <span class="nav-ico">🛡</span><span>امنیت، نقش‌ها و بکاپ</span>
      </button>

      <div class="nav-group-label">ماژول‌های جانبی</div>
      <a class="nav-item" href="app_admin.php"><span class="nav-ico">📱</span><span>انتشار نسخه اپ</span></a>
      <a class="nav-item" href="free_admin.php"><span class="nav-ico">🎁</span><span>بخش رایگان اپ</span></a>
      <a class="nav-item" href="unlimited_admin.php"><span class="nav-ico">∞</span><span>کانفیگ چندکاربره</span></a>
      <a class="nav-item" href="amir.php"><span class="nav-ico">↩</span><span>پنل قدیمی (amir)</span></a>
    </nav>

    <div class="sidebar-foot">
      <div class="admin-chip">
        <div class="admin-avatar" id="adminAvatar">M</div>
        <div class="admin-meta">
          <div id="adminName">—</div>
          <small id="adminRole">—</small>
        </div>
      </div>
      <button type="button" class="btn btn-ghost btn-sm btn-block" data-action="logout">خروج از حساب</button>
    </div>
  </aside>

  <div id="sidebarScrim" class="scrim hidden" data-action="close-sidebar"></div>

  <div class="main-col">
    <header class="topbar">
      <div class="topbar-right">
        <button type="button" class="icon-btn mobile-only" data-action="open-sidebar" aria-label="باز کردن منو">☰</button>
        <div class="search-box">
          <span class="search-ico">⌕</span>
          <input id="globalSearchInput" type="search" placeholder="جستجوی سراسری: کاربر، ID، موبایل، UUID، سفارش... (Ctrl+K)" autocomplete="off">
          <div id="globalSearchResults" class="search-results hidden"></div>
        </div>
      </div>
      <div class="topbar-left">
        <span id="serverStatusPill" class="status-pill neutral">● وضعیت سرور</span>
        <div class="dropdown">
          <button type="button" class="btn btn-primary btn-sm" data-action="toggle-quick-menu">＋ اقدام سریع</button>
          <div id="quickMenu" class="dropdown-menu hidden">
            <button type="button" data-action="quick-create-config">🔐 ساخت کانفیگ واقعی VPN</button>
            <button type="button" data-action="quick-charge-wallet">💳 شارژ / کسر کیف پول</button>
            <button type="button" data-action="quick-create-user">👤 ایجاد کاربر جدید</button>
            <button type="button" data-action="quick-telegram">✈ ارسال پیام تلگرام</button>
            <button type="button" data-action="quick-backup">💾 بکاپ فوری دیتابیس</button>
          </div>
        </div>
        <button type="button" class="icon-btn" data-action="refresh-view" title="به‌روزرسانی" aria-label="به‌روزرسانی">↻</button>
      </div>
    </header>

    <main id="viewRoot" class="view-root">
      <div class="loading-box"><div class="spinner"></div><span>در حال بارگذاری...</span></div>
    </main>
  </div>
</div>

<!-- Modal Host -->
<div id="modalRoot" class="modal-backdrop hidden" role="dialog" aria-modal="true">
  <div class="modal-card" id="modalCard">
    <div class="modal-head">
      <h3 id="modalTitle"></h3>
      <button type="button" class="icon-btn" data-action="close-modal" aria-label="بستن">✕</button>
    </div>
    <div class="modal-body" id="modalBody"></div>
  </div>
</div>

<!-- Side Drawer Host (User Profile, Ticket Conversation, etc.) -->
<div id="drawerRoot" class="drawer-backdrop hidden" role="dialog" aria-modal="true">
  <div class="drawer-panel">
    <div class="modal-head">
      <h3 id="drawerTitle"></h3>
      <button type="button" class="icon-btn" data-action="close-drawer" aria-label="بستن">✕</button>
    </div>
    <div class="drawer-body" id="drawerBody"></div>
  </div>
</div>

<script src="qr-local.js"></script>
<script src="assets/admin/admin.js?v=1"></script>
<script src="assets/admin/admin_views.js?v=1"></script>
</body>
</html>
