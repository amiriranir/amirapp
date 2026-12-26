<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/access_guard.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/PasarGuard.php';
$config = require __DIR__ . '/config.php';
function adminPasswordValid(string $password, array $config): bool {
    $hash=(string)($config['admin_password_hash'] ?? '');
    $plain=(string)($config['admin_password'] ?? '');
    if ($hash !== '') return password_verify($password, $hash);
    return $plain !== '' && hash_equals($plain, $password);
}

$error = '';
$message = '';
$tab = $_GET['tab'] ?? 'orders';

if (isset($_GET['logout'])) {
    unset($_SESSION['is_admin']);
    header('Location: amir.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    if (adminPasswordValid((string)($_POST['password'] ?? ''), $config)) {
        session_regenerate_id(true);
        $_SESSION['is_admin'] = true;
        header('Location: amir.php');
        exit;
    }
    $error = 'رمز اشتباه است.';
}

if (isAdmin() && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'approve') {
        $id = trim((string)($_POST['charge_id'] ?? ''));
        if (approveCharge($id)) $message = "درخواست {$id} تایید و موجودی اضافه شد.";
        else $error = 'امکان تایید نیست.';
        $tab = 'charges';
    }
    if ($action === 'reject') {
        $id = trim((string)($_POST['charge_id'] ?? ''));
        if (rejectCharge($id)) $message = "درخواست {$id} رد شد.";
        else $error = 'امکان رد نیست.';
        $tab = 'charges';
    }
    if ($action === 'toggle_disable') {
        $username = trim((string)($_POST['username'] ?? ''));
        $user = findUserByUsername($username);
        if (!$user) {
            $error = 'کاربر یافت نشد.';
        } else {
            $newState = empty($user['disabled']);
            setUserDisabled($username, $newState);
            $message = $newState
                ? "ورود کاربر «{$username}» غیرفعال شد."
                : "ورود کاربر «{$username}» فعال شد.";
        }
        $tab = 'users';
    }
    if ($action === 'manual_charge') {
        $username = trim((string)($_POST['username'] ?? ''));
        $amount = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_INT);
        if ($username === '' || $amount === false || $amount < 1000 || $amount > 500000000) {
            $error = 'نام کاربری و مبلغ صحیح بین ۱٬۰۰۰ تا ۵۰۰٬۰۰۰٬۰۰۰ تومان وارد کنید.';
        }
        else {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $st = $pdo->prepare('SELECT id, balance FROM users WHERE username = ? FOR UPDATE');
                $st->execute([$username]);
                $user = $st->fetch();
                if (!$user) {
                    throw new RuntimeException('کاربر یافت نشد.');
                }
                $oldBalance = (int)$user['balance'];
                if ($oldBalance + $amount > 2000000000) {
                    throw new RuntimeException('موجودی نهایی از سقف مجاز بیشتر می‌شود.');
                }
                $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?')
                    ->execute([$amount, (int)$user['id']]);
                $code = 'TX' . date('ymdHis') . strtoupper(bin2hex(random_bytes(3)));
                $pdo->prepare(
                    'INSERT INTO transactions (tx_code, user_id, type, amount, description, created_at)
                     VALUES (?, ?, ?, ?, ?, NOW())'
                )->execute([$code, (int)$user['id'], 'charge', $amount, 'شارژ دستی توسط ادمین']);
                $pdo->commit();
                $message = number_format($amount) . " تومان به {$username} اضافه شد.";
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = $ex instanceof RuntimeException ? $ex->getMessage() : 'ثبت شارژ انجام نشد؛ هیچ تغییری در موجودی اعمال نشد.';
                if (!($ex instanceof RuntimeException)) error_log('[amir.php manual_charge] ' . $ex->getMessage());
            }
        }
        $tab = 'users';
    }
    // ساخت کاربر توسط ادمین — فقط حساب ورود (بدون کانفیگ VPN)
    
    if ($action === 'approve_public') {
        $code = trim((string)($_POST['order_code'] ?? ''));
        $order = getPublicOrder($code);
        $tab = 'orders';
        if (!$order || $order['status'] !== 'pending') {
            $error = 'سفارش معتبر نیست.';
        } else {
            try {
                $pg = new PasarGuard($config);
                $gb = (int)$order['gb'];
                $months = (int)$order['months'];
                $bytes = $gb * 1024 * 1024 * 1024;
                $vpnName = generateUsername('p');
                $created = $pg->createUser(
                    $vpnName,
                    (int)$config['group_id'],
                    $bytes,
                    $months * 30 * 86400,
                    'سفارش عمومی ' . $code . ' | ' . ($order['contact'] ?? '')
                );
                $subUrl = $created['subscription_url'] ?? '';
                updatePublicOrder($code, [
                    'status' => 'approved',
                    'vpn_username' => $vpnName,
                    'subscription_url' => $subUrl,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                // اگر سفارش مال کاربر ثبت‌نام‌شده بود، به سرویس‌هایش اضافه کن
                if (!empty($order['user_id'])) {
                    $owner = findUserById((int)$order['user_id']);
                    if ($owner) {
                        addServiceToUser($owner['username'], [
                            'id' => 'SV' . time() . random_int(10, 99),
                            'vpn_username' => $vpnName,
                            'subscription_url' => $subUrl,
                            'gb' => (int)$order['gb'],
                            'months' => (int)$order['months'],
                            'title' => ((int)$order['gb']) . ' گیگ / ' . ((int)$order['months']) . ' ماه',
                            'price' => (int)$order['price'],
                            'created_at' => date('Y-m-d H:i:s'),
                            'expire_at' => date('Y-m-d H:i:s', time() + ((int)$order['months'] * 30 * 86400)),
                        ]);
                    }
                }
                $message = "سفارش {$code} تأیید شد. کانفیگ: {$vpnName}";
            } catch (Exception $ex) {
                $error = 'خطا: ' . $ex->getMessage();
            }
        }
    }
    if ($action === 'reject_public') {
        $code = trim((string)($_POST['order_code'] ?? ''));
        updatePublicOrder($code, ['status' => 'rejected', 'updated_at' => date('Y-m-d H:i:s')]);
        $message = "سفارش {$code} رد شد.";
        $tab = 'orders';
    }

    
    if ($action === 'set_rep') {
        $username = trim((string)($_POST['username'] ?? ''));
        $make = isset($_POST['make_rep']);
        if (!findUserByUsername($username)) {
            $error = 'کاربر یافت نشد.';
        } else {
            setUserRep($username, $make);
            $message = $make
                ? "کاربر «{$username}» نماینده شد (قیمت گیگ ویژه)."
                : "وضعیت نماینده «{$username}» برداشته شد.";
        }
        $tab = 'users';
    }

    if ($action === 'set_custom_price') {
        $username = trim((string)($_POST['username'] ?? ''));
        $priceRaw = trim((string)($_POST['custom_price'] ?? ''));
        $user = findUserByUsername($username);
        if (!$user) {
            $error = 'کاربر یافت نشد.';
        } else {
            // خالی یا 0 = برگشت به قیمت پیش‌فرض نماینده
            $price = ($priceRaw === '' || $priceRaw === '0') ? null : max(0, (int)$priceRaw);
            try {
                setUserCustomPrice($username, $price);
                if ($price === null || $price === 0) {
                    $message = "قیمت اختصاصی «{$username}» حذف شد و به قیمت پیش‌فرض نماینده برگشت.";
                } else {
                    $message = "قیمت هر گیگ برای «{$username}» روی " . number_format($price) . " تومان تنظیم شد.";
                }
            } catch (Throwable $ex) {
                $error = $ex->getMessage();
            }
        }
        $tab = 'users';
    }

    if ($action === 'lookup_user') {
        $tab = 'user_lookup';
    }

    if ($action === 'decide_rep_request') {
        $rid=(int)($_POST['request_id'] ?? 0); $approve=(($_POST['decision'] ?? '') === 'approve');
        try { $ok=decideRepresentativeRequest($rid,$approve); $message=$ok?($approve?'درخواست نمایندگی تأیید شد.':'درخواست نمایندگی رد شد.'):'این درخواست دیگر در انتظار بررسی نیست.'; }
        catch(Throwable $ex) { $error='خطا در بررسی درخواست نمایندگی.'; }
        $tab='representatives';
    }

    if ($action === 'ticket_action') { $tab='support'; $ticketAdmin=true; require __DIR__.'/tickets_action.php'; }
    if ($action === 'reply_support') {
        require_once __DIR__.'/web_security.php'; webRequireCsrf();
        $id = (int)($_POST['msg_id'] ?? 0);
        $reply = trim((string)($_POST['reply'] ?? ''));
        $tab = 'support';
        if ($id && $reply !== '') {
            try {
                db()->prepare('UPDATE support_messages SET reply = ?, status = ?, updated_at = ? WHERE id = ?')
                    ->execute([$reply, 'answered', date('Y-m-d H:i:s'), $id]);
                $message = 'پاسخ ثبت شد.';
            } catch (Exception $ex) {
                $error = $ex->getMessage();
            }
        }
    }

    if ($action === 'change_password') {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $tab = 'user_lookup';
        if ($username === '') {
            $error = 'نام کاربری مشخص نیست.';
        } elseif ($password === '' || strlen($password) < 4) {
            $error = 'رمز جدید حداقل ۴ کاراکتر باشد.';
        } elseif (!findUserByUsername($username)) {
            $error = 'کاربر یافت نشد.';
        } else {
            try {
                updateUser($username, ['password_hash' => hashPassword($password)]);
                $message = "رمز کاربر «{$username}» با موفقیت تغییر کرد. رمز جدید: {$password}";
            } catch (Exception $ex) {
                $error = 'خطا در تغییر رمز: ' . $ex->getMessage();
            }
        }
        // حفظ جستجو
        if (!empty($_POST['q'])) {
            $_GET['q'] = $_POST['q'];
        } else {
            $_GET['q'] = $username;
        }
    }

    if ($action === 'set_global_price') {
        $price = (int)($_POST['price'] ?? 0);
        $which = (string)($_POST['which'] ?? 'public'); // public | rep
        $tab = 'settings';
        if ($price < 100) {
            $error = 'قیمت نامعتبر است (حداقل ۱۰۰ تومان).';
        } else {
            $key = ($which === 'rep') ? 'price_per_gb_rep' : 'price_per_gb_public';
            if (saveSettings([$key => $price])) {
                $label = ($which === 'rep') ? 'نماینده' : 'عمومی';
                $message = "قیمت هر گیگ {$label} روی " . number_format($price) . " تومان تنظیم شد.";
            } else {
                $error = 'خطا در ذخیره تنظیمات. پوشه data قابل نوشتن باشد.';
            }
        }
    }

    if ($action === 'set_min_gb') {
        $minGb = (int)($_POST['min_gb'] ?? 0);
        $which = (string)($_POST['which'] ?? 'rep'); // public | rep
        $tab = 'settings';
        if ($minGb < 1 || $minGb > 2000) {
            $error = 'حداقل حجم باید بین ۱ تا ۲۰۰۰ گیگ باشد.';
        } else {
            $key = ($which === 'rep') ? 'min_gb_rep' : 'min_gb_public';
            if (saveSettings([$key => $minGb])) {
                $label = ($which === 'rep') ? 'نماینده' : 'کاربر عادی';
                $message = "حداقل حجم قابل خرید برای {$label} روی {$minGb} گیگ تنظیم شد.";
            } else {
                $error = 'خطا در ذخیره تنظیمات. پوشه data قابل نوشتن باشد.';
            }
        }
    }

    if ($action === 'create_user') {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $mobile = trim((string)($_POST['mobile'] ?? ''));
        $balance = max(0, (int)($_POST['balance'] ?? 0));

        if ($username === '' || strlen($username) < 3) {
            $error = 'نام کاربری معتبر وارد کنید.';
        } elseif ($password === '' || strlen($password) < 4) {
            $error = 'رمز حداقل ۴ کاراکتر باشد.';
        } elseif (findUserByUsername($username)) {
            $error = 'این نام کاربری قبلاً وجود دارد.';
        } else {
            try {
                createLocalUser([
                    'username' => $username,
                    'password_hash' => hashPassword($password),
                    'mobile' => $mobile,
                    'balance' => $balance,
                    'created_at' => date('Y-m-d H:i:s'),
                    'created_by' => 'admin',
                ]);
                $message = "کاربر «{$username}» ساخته شد (فقط حساب ورود). رمز: {$password}";
            } catch (Exception $ex) {
                $error = 'خطا در ساخت: ' . $ex->getMessage();
            }
        }
        $tab = 'create';
    }
}

$charges = [];
$users = [];
$allTx = [];
$publicOrders = [];
$supportList = [];
if (isAdmin()) {
    $charges = getAllCharges();
    uasort($charges, fn($a, $b) => strcmp($b['created_at'] ?? '', $a['created_at'] ?? ''));
    $users = getAllUsers();
    $allTx = getAllTransactions();
    $publicOrders = getAllPublicOrders();
    $supportList = [];
    try { $supportList = getAllSupportMessages(); } catch (Exception $e) { $supportList = []; }
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta name="robots" content="noindex, nofollow">
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>پنل ادمین | AsamPing</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .brand img { height: 30px; }
    .admin-box {
      max-width: 1280px;
      width: 100%;
      margin: 20px auto 48px;
      padding: 0 12px;
      box-sizing: border-box;
    }
    .login-box {
      max-width: 360px;
      margin: 64px auto;
      padding: 24px;
    }
    .login-box input { margin: 6px 0 14px; }
    .section h2 {
      margin: 0 0 12px;
      font-size: 15px;
      font-weight: 700;
    }
    .form-row label { margin-bottom: 4px; }
    .form-row input, .form-row select {
      padding: 9px 11px;
    }
    .admin-box > h1 {
      margin-bottom: 14px;
      font-size: 18px;
      font-weight: 800;
    }
    .admin-box .section {
      overflow-x: auto;
    }
    .admin-box table {
      min-width: 640px;
    }
    .tabs {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
      margin-bottom: 18px;
    }
    .tabs a {
      white-space: nowrap;
    }
    .price-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      margin: 12px 0 20px;
    }
    .price-actions form { display: inline; }
    .lookup-match {
      background: #132a1a;
      border: 1px solid #2e6b45;
      border-radius: 10px;
      padding: 12px 14px;
      margin-bottom: 14px;
      color: #9dffc0;
      font-size: 14px;
    }
    @media (max-width: 700px) {
      .admin-box { padding: 0 8px; margin-top: 12px; }
      .admin-box table { min-width: 520px; font-size: 13px; }
      .tabs a { padding: 7px 10px; font-size: 12px; }
    }
  </style>


<link rel="stylesheet" href="purple-global.css?v=7">
<link rel="stylesheet" href="purple-ui.css?v=7"><link rel="stylesheet" href="premium.css?v=7"><link rel="stylesheet" href="layout-v7.css?v=20261221"><link rel="stylesheet" href="design45.css?v=45">
</head>
<body class="ap-amir">
  <header class="topbar">
    <a class="brand" href="index.php"><img src="<?= e(asset_url('assets/v3/mark.webp')) ?>" alt="AsamPing"></a>
    <?php if (isAdmin()): ?><a class="btn btn-outline" href="?logout=1">خروج</a><?php endif; ?>
  </header>

  <?php if (!isAdmin()): ?>
    <div class="login-box">
      <h2 style="margin:0 0 6px">ورود ادمین</h2>
      <p style="color:var(--muted);font-size:12px;margin:0 0 14px">فقط رمز عبور</p>
      <?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>
      <form method="post">
        <input type="hidden" name="action" value="login">
        <input type="password" name="password" placeholder="رمز عبور" required>
        <button class="btn btn-primary full" type="submit">ورود</button>
      </form>
    </div>
  <?php else: ?>
    <div class="admin-box">
      <div class="admin-heading"><span class="eyebrow">ASAMPING / ADMIN</span><h1>پنل مدیریت</h1><p class="panel-intro">مدیریت کاربران، سفارش‌ها و تنظیمات</p></div>
      <?php if ($message): ?><div class="msg ok"><?= e($message) ?></div><?php endif; ?>
      <?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>

      <nav class="tabs panel-nav" aria-label="منوی مدیریت">
        <a href="admin.php" style="background:linear-gradient(90deg,#7c3aed,#c026ff);color:#fff;font-weight:700">پنل مدیریت حرفه‌ای جدید</a>
<a href="free_admin.php">مدیریت بخش رایگان</a>
        <a href="app_admin.php">مدیریت اپ آسام پینگ</a>
        <a href="messages47.php">مرکز پیام‌ها</a><a href="operations44.php">اطلاعیه و امور مالی</a><a href="feature_admin.php">کنترل قابلیت‌ها</a><a href="unlimited_admin.php">تعرفه نامحدود (آزمایشی)</a><a href="backup_admin.php">پشتیبان دیتابیس</a>
        <a href="?tab=orders" class="<?= $tab==='orders'?'active':'' ?>">سفارش‌های عمومی</a>
        <a href="?tab=charges" class="<?= $tab==='charges'?'active':'' ?>">شارژ کیف پول</a>
        <a href="?tab=users" class="<?= $tab==='users'?'active':'' ?>">کاربران</a>
        <a href="?tab=create" class="<?= $tab==='create'?'active':'' ?>">ساخت کاربر</a>
        <a href="?tab=tx" class="<?= $tab==='tx'?'active':'' ?>">تراکنش‌ها</a>
        <a href="?tab=support" class="<?= $tab==='support'?'active':'' ?>">تیکت‌ها</a>
        <a href="?tab=representatives" class="<?= $tab==='representatives'?'active':'' ?>">درخواست نمایندگی</a>
        <a href="?tab=user_lookup" class="<?= $tab==='user_lookup'?'active':'' ?>">جستجوی کاربر / کانفیگ</a>
        <a href="?tab=settings" class="<?= $tab==='settings'?'active':'' ?>">تنظیمات قیمت</a>
      </nav>

      
      <?php if ($tab === 'orders'): ?>
      <div class="section">
        <h2>سفارش‌های عمومی (با رسید)</h2>
        <?php if (empty($publicOrders)): ?>
          <p style="color:var(--muted);font-size:13px">سفارشی نیست.</p>
        <?php else: ?>
          <div style="overflow-x:auto">
          <table>
            <thead>
              <tr>
                <th>کد</th><th>حجم</th><th>مبلغ</th><th>رسید</th><th>وضعیت</th><th>عملیات</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($publicOrders as $o): ?>
              <tr>
                <td><?= e($o['order_code']) ?></td>
                
                <td><?= (int)$o['gb'] ?>G / <?= (int)$o['months'] ?>م</td>
                <td><?= number_format((int)$o['price']) ?></td>
                <td style="max-width:120px;font-size:11px">
                  <?= e($o['receipt_note'] ?? '') ?>
                  <?php if (!empty($o['receipt_image'])): ?>
                    <br><a href="<?= e($o['receipt_image']) ?>" target="_blank">
                      <img src="<?= e($o['receipt_image']) ?>" style="max-width:70px;border-radius:4px;margin-top:3px" alt="">
                    </a>
                  <?php endif; ?>
                </td>
                <td>
                  <?php $st=$o['status']; $l=$st==='pending'?'انتظار':($st==='approved'?'تأیید':'رد'); ?>
                  <span class="badge <?= e($st) ?>"><?= $l ?></span>
                  <?php if ($st==='approved' && !empty($o['vpn_username'])): ?>
                    <br><small style="direction:ltr"><?= e($o['vpn_username']) ?></small>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($st === 'pending'): ?>
                    <form method="post" style="display:inline">
                      <input type="hidden" name="action" value="approve_public">
                      <input type="hidden" name="order_code" value="<?= e($o['order_code']) ?>">
                      <button class="btn btn-primary btn-sm" type="submit">تأیید و ساخت کانفیگ</button>
                    </form>
                    <form method="post" style="display:inline">
                      <input type="hidden" name="action" value="reject_public">
                      <input type="hidden" name="order_code" value="<?= e($o['order_code']) ?>">
                      <button class="btn btn-outline btn-sm" type="submit">رد</button>
                    </form>
                  <?php else: ?>—<?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          </div>
        <?php endif; ?>
      </div>
      <?php endif; ?>


      <?php if ($tab === 'support'): ?>
      <?php require __DIR__.'/tickets_admin.php'; ?>
      <?php endif; ?>
<?php if ($tab === 'representatives'): ?>
      <div class="section">
        <h2>درخواست‌های نمایندگی در انتظار بررسی</h2>
        <?php $repRequests = getRepresentativeRequests('pending'); ?>
        <?php if (!$repRequests): ?><p>درخواست در انتظاری وجود ندارد.</p><?php else: ?>
        <table><thead><tr><th>کاربر</th><th>توضیحات</th><th>تاریخ</th><th>عملیات</th></tr></thead><tbody>
        <?php foreach($repRequests as $rr): ?><tr><td><?= e($rr['username']) ?></td><td><?= e($rr['note'] ?? '') ?></td><td><?= e(toJalali($rr['created_at'] ?? '')) ?></td><td>
          <form method="post" style="display:inline"><input type="hidden" name="action" value="decide_rep_request"><input type="hidden" name="request_id" value="<?= (int)$rr['id'] ?>"><input type="hidden" name="decision" value="approve"><button class="btn btn-primary btn-sm">تأیید</button></form>
          <form method="post" style="display:inline"><input type="hidden" name="action" value="decide_rep_request"><input type="hidden" name="request_id" value="<?= (int)$rr['id'] ?>"><input type="hidden" name="decision" value="reject"><button class="btn btn-outline btn-sm">رد</button></form>
        </td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
      </div>
      <?php endif; ?>

      <?php if ($tab === 'charges'): ?>
      <div class="section">
        <h2>درخواست‌های شارژ و رسید پرداخت</h2>
        <?php if (!$charges): ?>
          <p style="color:var(--muted)">درخواستی نیست.</p>
        <?php else: ?>
          <table>
            <thead>
              <tr><th>کد</th><th>کاربر</th><th>مبلغ</th><th>رسید / توضیح</th><th>وضعیت</th><th>تاریخ</th><th>عملیات</th></tr>
            </thead>
            <tbody>
              <?php foreach ($charges as $c): ?>
              <tr>
                <td><?= e($c['id']) ?></td>
                <td><?= e($c['username']) ?></td>
                <td><?= number_format((int)$c['amount']) ?></td>
                <td style="max-width:200px;word-break:break-word">
                  <?= e($c['receipt_note'] ?? '—') ?>
                  <?php if (!empty($c['receipt_image'])): ?>
                    <br><a href="<?= e($c['receipt_image']) ?>" target="_blank">
                      <img src="<?= e($c['receipt_image']) ?>" alt="رسید" style="max-width:90px;border-radius:6px;margin-top:4px">
                    </a>
                  <?php endif; ?>
                </td>
                <td>
                  <?php $st=$c['status']; $l=$st==='pending'?'در انتظار':($st==='approved'?'تایید':'رد'); ?>
                  <span class="badge <?= e($st) ?>"><?= $l ?></span>
                </td>
                <td><?= e(toJalali($c['created_at'] ?? '')) ?></td>
                <td>
                  <?php if ($st === 'pending'): ?>
                  <div class="actions">
                    <form method="post" style="display:inline">
                      <input type="hidden" name="action" value="approve">
                      <input type="hidden" name="charge_id" value="<?= e($c['id']) ?>">
                      <button class="btn btn-primary btn-sm" type="submit">تایید رسید</button>
                    </form>
                    <form method="post" style="display:inline">
                      <input type="hidden" name="action" value="reject">
                      <input type="hidden" name="charge_id" value="<?= e($c['id']) ?>">
                      <button class="btn btn-outline btn-sm" type="submit">رد</button>
                    </form>
                  </div>
                  <?php else: ?>—<?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <?php if ($tab === 'users'): ?>
      <div class="section">
        <h2>شارژ دستی</h2>
        <form method="post" class="form-row">
          <input type="hidden" name="action" value="manual_charge">
          <div><label for="manualChargeUsername">نام کاربری</label><input id="manualChargeUsername" type="text" name="username" autocomplete="username" required></div>
          <div><label for="manualChargeAmount">مبلغ (تومان)</label><input id="manualChargeAmount" type="number" name="amount" min="1000" max="500000000" step="1000" inputmode="numeric" required></div>
          <button class="btn btn-primary" type="submit">افزودن موجودی</button>
        </form>
        <p class="muted">افزایش موجودی و ثبت در تاریخچه مالی با هم انجام می‌شوند؛ در صورت خطا هیچ‌کدام ثبت نخواهد شد.</p>
      </div>
      <div class="section">
        <h2>لیست کاربران (<?= count($users) ?>)</h2>
        <p style="color:var(--muted);font-size:13px;margin:0 0 12px">برای نمایندگان می‌توانید قیمت هر گیگ را جداگانه تنظیم کنید. خالی بگذارید تا قیمت پیش‌فرض نماینده (<?= number_format((int)($config['price_per_gb_rep'] ?? 2000)) ?> تومان) اعمال شود.</p>
        <table>
          <thead><tr><th>کاربر</th><th>موجودی</th><th>نقش / قیمت گیگ</th><th>وضعیت ورود</th><th>تاریخ</th><th>عملیات</th></tr></thead>
          <tbody>
            <?php foreach ($users as $u): ?>
            <?php
              $dis = !empty($u['disabled']);
              $isRep = !empty($u['is_rep']);
              $customPrice = isset($u['custom_price_per_gb']) && $u['custom_price_per_gb'] !== null && (int)$u['custom_price_per_gb'] > 0
                  ? (int)$u['custom_price_per_gb']
                  : null;
              $effectivePrice = pricePerGb($u);
            ?>
            <tr>
              <td><?= e($u['username']) ?></td>
              <td><?= number_format((int)($u['balance'] ?? 0)) ?></td>
              <td>
                <?php if ($isRep): ?>
                  <span class="badge approved">نماینده</span>
                  <div style="margin-top:6px;font-size:12px;color:var(--muted)">
                    قیمت فعلی: <strong style="color:#7dffa8"><?= number_format($effectivePrice) ?></strong> تومان
                    <?php if ($customPrice): ?>
                      <span style="color:#ffc107">(اختصاصی)</span>
                    <?php else: ?>
                      <span>(پیش‌فرض)</span>
                    <?php endif; ?>
                  </div>
                  <form method="post" style="display:flex;gap:6px;align-items:center;margin-top:6px;flex-wrap:wrap">
                    <input type="hidden" name="action" value="set_custom_price">
                    <input type="hidden" name="username" value="<?= e($u['username']) ?>">
                    <input type="number" name="custom_price" min="0" step="100" placeholder="مثلاً 4000" value="<?= $customPrice !== null ? (int)$customPrice : '' ?>" style="width:110px;padding:6px 8px;border-radius:8px;border:1px solid #2a4565;background:#0f1c2e;color:#fff;font-size:13px">
                    <button class="btn btn-primary btn-sm" type="submit">تنظیم قیمت</button>
                  </form>
                <?php else: ?>
                  <span class="badge" style="background:#2a3a4a">عادی</span>
                  <div style="margin-top:4px;font-size:12px;color:var(--muted)"><?= number_format($effectivePrice) ?> تومان / گیگ</div>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($dis): ?>
                  <span class="badge rejected">غیرفعال</span>
                <?php else: ?>
                  <span class="badge approved">فعال</span>
                <?php endif; ?>
              </td>
              <td><?= e(toJalali($u['created_at'] ?? '')) ?></td>
              <td>
                <form method="post" style="display:inline">
                  <input type="hidden" name="action" value="toggle_disable">
                  <input type="hidden" name="username" value="<?= e($u['username']) ?>">
                  <button class="btn <?= $dis ? 'btn-primary' : 'btn-outline' ?> btn-sm" type="submit">
                    <?= $dis ? 'فعال‌سازی ورود' : 'غیرفعال‌سازی ورود' ?>
                  </button>
                </form>
                <form method="post" style="display:inline;margin-top:4px">
                  <input type="hidden" name="action" value="set_rep">
                  <input type="hidden" name="username" value="<?= e($u['username']) ?>">
                  <?php if ($isRep): ?>
                    <button class="btn btn-outline btn-sm" type="submit">لغو نماینده</button>
                  <?php else: ?>
                    <input type="hidden" name="make_rep" value="1">
                    <button class="btn btn-primary btn-sm" type="submit">تأیید نماینده</button>
                  <?php endif; ?>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>

      <?php if ($tab === 'create'): ?>
      <div class="section">
        <h2>ساخت کاربر جدید</h2>
        <p style="color:var(--muted);font-size:13px;margin:0 0 14px">فقط حساب ورود ساخته می‌شود. کانفیگ VPN ساخته نمی‌شود — کاربر بعداً با کیف پول خودش سرویس می‌خرد.</p>
        <form method="post">
          <input type="hidden" name="action" value="create_user">
          <div class="form-row">
            <div><label>نام کاربری *</label><input type="text" name="username" required placeholder="مثلاً ali01"></div>
            <div><label>رمز عبور *</label><input type="text" name="password" required placeholder="رمز ورود به پنل"></div>
            
          </div>
          <div class="form-row" style="margin-top:12px">
            <div><label>موجودی اولیه (تومان)</label><input type="number" name="balance" value="0" min="0" step="1000"></div>
          </div>
          <button class="btn btn-primary" type="submit" style="margin-top:16px">ساخت کاربر (فقط ورود)</button>
        </form>
      </div>
      <?php endif; ?>


      <?php if ($tab === 'user_lookup'): ?>
      <?php
        $lookupQ = trim((string)($_GET['q'] ?? $_POST['q'] ?? ''));
        $lookupUser = null;
        $foundByConfig = false;
        $foundReason = '';
        $matchedVpn = '';
        if ($lookupQ !== '') {
            $lookupUser = findUserByUsername($lookupQ);
            if ($lookupUser) {
                $foundReason = 'نام کاربری';
            }
            if (!$lookupUser) {
                $lookupUser = findUserByVpnUsername($lookupQ);
                if ($lookupUser) {
                    $foundByConfig = true;
                    $matchedVpn = $lookupQ;
                    $foundReason = 'نام کانفیگ';
                }
            }
            if (!$lookupUser) {
                $qNorm = strtr($lookupQ, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
                $qLike = '%' . $qNorm . '%';
                try {
                    $stMob = db()->prepare('SELECT * FROM users WHERE mobile = ? OR mobile LIKE ? LIMIT 1');
                    $stMob->execute([$qNorm, $qLike]);
                    $row = $stMob->fetch(PDO::FETCH_ASSOC);
                    if ($row) { $lookupUser = $row; $foundReason = 'شماره تماس'; }
                } catch (Throwable $ignored) {}
            }
            if (!$lookupUser) {
                $qLike = '%' . $lookupQ . '%';
                try {
                    $stSvc = db()->prepare(
                        'SELECT u.*, s.vpn_username, s.service_code FROM services s ' .
                        'JOIN users u ON u.id = s.user_id ' .
                        'WHERE s.service_code = ? OR s.service_code LIKE ? OR s.vpn_username LIKE ? LIMIT 1'
                    );
                    $stSvc->execute([$lookupQ, $qLike, $qLike]);
                    $row = $stSvc->fetch(PDO::FETCH_ASSOC);
                    if ($row) {
                        $lookupUser = $row;
                        $foundByConfig = true;
                        $matchedVpn = (string)($row['vpn_username'] ?? '');
                        $foundReason = 'شناسه / نام کانفیگ';
                    }
                } catch (Throwable $ignored) {}
            }
            if (!$lookupUser) {
                try {
                    $stUser = db()->prepare('SELECT * FROM users WHERE username LIKE ? OR CAST(id AS CHAR) = ? LIMIT 1');
                    $stUser->execute(['%' . $lookupQ . '%', $lookupQ]);
                    $row = $stUser->fetch(PDO::FETCH_ASSOC);
                    if ($row) { $lookupUser = $row; $foundReason = 'شناسه / نام کاربری'; }
                } catch (Throwable $ignored) {}
            }
        }
        $lookupServices = [];
        $lookupTx = [];
        $lookupCharges = [];
        $lookupTotalCharge = null;
        if ($lookupUser) {
            try { $sum = db()->prepare("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE user_id=? AND type='charge' AND amount>0"); $sum->execute([(int)$lookupUser['id']]); $lookupTotalCharge=(int)$sum->fetchColumn(); } catch (Throwable $e) {}
            try { $lookupServices = getUserServices($lookupUser['username']); } catch (Throwable $e) {}
            try { $lookupTx = getUserTransactions($lookupUser['username']); } catch (Throwable $e) {}
            try { $lookupCharges = getUserCharges($lookupUser['username']); } catch (Throwable $e) {}
        }
      ?>
      <div class="section">
        <h2>جستجوی کاربر، شماره، نام کانفیگ یا شناسه</h2>
        <p style="color:var(--muted);font-size:13px;margin:0 0 12px">شماره تماس، نام کاربری، نام کانفیگ یا شناسه سرویس/کاربر را وارد کنید تا تمام اطلاعات نمایش داده شود.</p>
        <form method="get" class="form-row" style="margin-bottom:16px">
          <input type="hidden" name="tab" value="user_lookup">
          <div style="flex:1"><label>جستجو</label><input type="text" name="q" value="<?= e($lookupQ) ?>" placeholder="شماره تماس، نام کاربری، نام کانفیگ یا شناسه" required></div>
          <div style="align-self:flex-end"><button class="btn btn-primary" type="submit">جستجو</button></div>
        </form>

        <?php if ($lookupQ !== '' && !$lookupUser): ?>
          <div class="msg err">کاربر یا کانفیگی با این مشخصات یافت نشد.</div>
        <?php elseif ($lookupUser): ?>
          <?php if ($foundReason !== ''): ?>
            <div class="lookup-match">✓ کاربر «<?= e($lookupUser['username']) ?>» پیدا شد (جستجو بر اساس <?= e($foundReason) ?>: <?= e($lookupQ) ?>).</div>
          <?php endif; ?>

          <div class="section" style="border:1px solid #2a4565;border-radius:12px;padding:16px;margin-bottom:16px;background:#0c1624">
            <h2 style="margin-top:0">مشخصات کاربر</h2>
            <table>
              <tr><th style="width:160px">نام کاربری</th><td><strong><?= e($lookupUser['username']) ?></strong></td></tr>
              <tr><th>شناسه</th><td><?= (int)$lookupUser['id'] ?></td></tr>
              
              <tr><th>موجودی</th><td><?= number_format((int)($lookupUser['balance'] ?? 0)) ?> تومان</td></tr>
              <tr><th>نماینده</th><td><?= !empty($lookupUser['is_rep']) ? 'بله' : 'خیر' ?></td></tr>
              <tr><th>قیمت هر گیگ</th><td><?= number_format(pricePerGb($lookupUser)) ?> تومان<?= (!empty($lookupUser['custom_price_per_gb']) ? ' (اختصاصی)' : '') ?></td></tr>
              <tr><th>وضعیت ورود</th><td><?= !empty($lookupUser['disabled']) ? 'غیرفعال' : 'فعال' ?></td></tr>
              <tr><th>سازنده</th><td><?= e($lookupUser['created_by'] ?? '—') ?></td></tr>
              <tr><th>شماره تماس</th><td dir="ltr"><?= e($lookupUser['mobile'] ?? '—') ?></td></tr>
              <tr><th>تاریخ ثبت</th><td><?= e(toJalali($lookupUser['created_at'] ?? '')) ?></td></tr>
              <tr><th>تعداد سرویس‌ها</th><td><?= count($lookupServices) ?></td></tr>
              <tr><th>تعداد خرید / تراکنش</th><td><?= count($lookupTx) ?></td></tr>
              <tr><th>جمع کل شارژ ثبت‌شده در تراکنش‌ها</th><td><?= $lookupTotalCharge === null ? 'نامشخص' : number_format($lookupTotalCharge).' تومان' ?></td></tr>
              <tr><th>تعداد شارژ</th><td><?= count($lookupCharges) ?></td></tr>
            </table>

            <div style="margin-top:18px;padding-top:14px;border-top:1px solid #2a4565">
              <h3 style="margin:0 0 10px;font-size:14px">تغییر رمز عبور کاربر</h3>
              <p style="color:var(--muted);font-size:12px;margin:0 0 10px">رمزهای قبلی هش شده‌اند و قابل نمایش نیستند. رمز جدید را وارد کنید تا جایگزین شود.</p>
              <form method="post" class="form-row" style="align-items:flex-end;gap:10px">
                <input type="hidden" name="action" value="change_password">
                <input type="hidden" name="username" value="<?= e($lookupUser['username']) ?>">
                <input type="hidden" name="q" value="<?= e($lookupQ) ?>">
                <div style="flex:1"><label>رمز جدید</label><input type="text" name="password" required minlength="4" placeholder="حداقل ۴ کاراکتر"></div>
                <div><button class="btn btn-primary" type="submit">تغییر رمز</button></div>
              </form>
            </div>
          </div>

          <div class="section">
            <h2>کانفیگ‌ها / سرویس‌ها (<?= count($lookupServices) ?>)</h2>
            <?php if (!$lookupServices): ?>
              <p style="color:var(--muted)">سرویسی ثبت نشده.</p>
            <?php else: ?>
              <div style="overflow-x:auto">
              <table>
                <thead><tr><th>نام کانفیگ</th><th>حجم</th><th>ماه</th><th>قیمت</th><th>انقضا</th><th>تاریخ ساخت</th></tr></thead>
                <tbody>
                <?php foreach ($lookupServices as $s): 
                  $vpnName = $s['vpn_username'] ?? $s['title'] ?? '—';
                  $isMatch = $foundByConfig && strcasecmp((string)$vpnName, $matchedVpn) === 0;
                ?>
                  <tr<?= $isMatch ? ' style="background:#132a1a"' : '' ?>>
                    <td><?= e($vpnName) ?><?= $isMatch ? ' <span style="color:#9dffc0">← این کانفیگ</span>' : '' ?></td>
                    <td><?= (int)($s['gb'] ?? 0) ?> گیگ</td>
                    <td><?= (int)($s['months'] ?? 0) ?></td>
                    <td><?= number_format((int)($s['price'] ?? 0)) ?></td>
                    <td><?= e(!empty($s['expire_at']) ? toJalali($s['expire_at']) : '—') ?></td>
                    <td><?= e(toJalali($s['created_at'] ?? '')) ?></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
              </div>
            <?php endif; ?>
          </div>

          <div class="section">
            <h2>آخرین تراکنش‌ها</h2>
            <?php if (!$lookupTx): ?>
              <p style="color:var(--muted)">تراکنشی نیست.</p>
            <?php else: ?>
              <div style="overflow-x:auto">
              <table>
                <thead><tr><th>شرح</th><th>مبلغ</th><th>نوع</th><th>تاریخ</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($lookupTx, 0, 30) as $t): ?>
                  <tr>
                    <td><?= e($t['description'] ?? $t['note'] ?? '—') ?></td>
                    <td><?= number_format((int)($t['amount'] ?? 0)) ?></td>
                    <td><?= e($t['type'] ?? '—') ?></td>
                    <td><?= e(toJalali($t['created_at'] ?? '')) ?></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
              </div>
            <?php endif; ?>
          </div>

          <?php if ($lookupCharges): ?>
          <div class="section">
            <h2>شارژها</h2>
            <div style="overflow-x:auto">
            <table>
              <thead><tr><th>کد</th><th>مبلغ</th><th>وضعیت</th><th>تاریخ</th></tr></thead>
              <tbody>
              <?php foreach (array_slice($lookupCharges, 0, 20) as $c): ?>
                <tr>
                  <td><?= e($c['charge_code'] ?? '—') ?></td>
                  <td><?= number_format((int)($c['amount'] ?? 0)) ?></td>
                  <td><?= e($c['status'] ?? '—') ?></td>
                  <td><?= e(toJalali($c['created_at'] ?? '')) ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
            </div>
          </div>
          <?php endif; ?>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <?php if ($tab === 'settings'): ?>
      <?php
        $cfgNow = getConfig(true);
        $pubPrice = (int)($cfgNow['price_per_gb_public'] ?? 5000);
        $repPrice = (int)($cfgNow['price_per_gb_rep'] ?? 2000);
        $minGbPublic = (int)($cfgNow['min_gb_public'] ?? 25);
        $minGbRep = (int)($cfgNow['min_gb_rep'] ?? 1);
        $overrides = getSettingsOverrides();
      ?>
      <div class="section">
        <h2>تنظیمات قیمت سراسری</h2>
        <p style="color:var(--muted);font-size:13px;margin:0 0 14px">
          با یک کلیک قیمت هر گیگ برای کاربران عادی یا نمایندگان را تغییر دهید. این تنظیمات در فایل <code>data/settings.json</code> ذخیره می‌شود و روی قیمت‌های پیش‌فرض config اولویت دارد.
        </p>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;margin-bottom:20px">
          <div style="border:1px solid #2a4565;border-radius:12px;padding:16px;background:#0c1624">
            <div style="font-size:13px;color:var(--muted);margin-bottom:6px">قیمت فعلی هر گیگ — کاربر عادی</div>
            <div style="font-size:22px;font-weight:800;color:#7dffa8"><?= number_format($pubPrice) ?> <small style="font-size:13px;font-weight:500">تومان</small></div>
            <?php if (isset($overrides['price_per_gb_public'])): ?>
              <div style="font-size:12px;color:#ffc107;margin-top:4px">از طریق تنظیمات override شده</div>
            <?php endif; ?>
          </div>
          <div style="border:1px solid #2a4565;border-radius:12px;padding:16px;background:#0c1624">
            <div style="font-size:13px;color:var(--muted);margin-bottom:6px">قیمت فعلی هر گیگ — نماینده</div>
            <div style="font-size:22px;font-weight:800;color:#7dffa8"><?= number_format($repPrice) ?> <small style="font-size:13px;font-weight:500">تومان</small></div>
            <?php if (isset($overrides['price_per_gb_rep'])): ?>
              <div style="font-size:12px;color:#ffc107;margin-top:4px">از طریق تنظیمات override شده</div>
            <?php endif; ?>
          </div>
        </div>

        <h3 style="font-size:14px;margin:0 0 10px">تغییر سریع قیمت عمومی (کاربر عادی)</h3>
        <div class="price-actions">
          <form method="post">
            <input type="hidden" name="action" value="set_global_price">
            <input type="hidden" name="which" value="public">
            <input type="hidden" name="price" value="2000">
            <button class="btn btn-primary" type="submit">تبدیل همه به ۲۰۰۰ تومان / گیگ</button>
          </form>
          <form method="post">
            <input type="hidden" name="action" value="set_global_price">
            <input type="hidden" name="which" value="public">
            <input type="hidden" name="price" value="5000">
            <button class="btn btn-outline" type="submit">بازگشت به ۵۰۰۰ تومان / گیگ</button>
          </form>
        </div>

        <h3 style="font-size:14px;margin:18px 0 10px">تغییر دستی قیمت‌ها</h3>
        <form method="post" class="form-row" style="align-items:flex-end;gap:12px;flex-wrap:wrap">
          <input type="hidden" name="action" value="set_global_price">
          <div>
            <label>نوع قیمت</label>
            <select name="which" style="padding:9px 11px;border-radius:8px;border:1px solid #2a4565;background:#0f1c2e;color:#fff">
              <option value="public">عمومی (کاربر عادی)</option>
              <option value="rep">نماینده</option>
            </select>
          </div>
          <div>
            <label>مبلغ (تومان)</label>
            <input type="number" name="price" min="100" step="100" value="<?= $pubPrice ?>" required style="width:140px">
          </div>
          <div>
            <button class="btn btn-primary" type="submit">ذخیره</button>
          </div>
        </form>
      </div>

      <div class="section" style="margin-top:18px">
        <h2>حداقل حجم قابل خرید</h2>
        <p style="color:var(--muted);font-size:13px;margin:0 0 14px">
          حداقل گیگابایتی که کاربر عادی یا نماینده می‌تواند در صفحه خرید انتخاب کند را از اینجا تنظیم کنید.
        </p>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;margin-bottom:20px">
          <div style="border:1px solid #2a4565;border-radius:12px;padding:16px;background:#0c1624">
            <div style="font-size:13px;color:var(--muted);margin-bottom:6px">حداقل حجم — کاربر عادی</div>
            <div style="font-size:22px;font-weight:800;color:#7dffa8"><?= number_format($minGbPublic) ?> <small style="font-size:13px;font-weight:500">گیگ</small></div>
            <?php if (isset($overrides['min_gb_public'])): ?>
              <div style="font-size:12px;color:#ffc107;margin-top:4px">از طریق تنظیمات override شده</div>
            <?php endif; ?>
          </div>
          <div style="border:1px solid #2a4565;border-radius:12px;padding:16px;background:#0c1624">
            <div style="font-size:13px;color:var(--muted);margin-bottom:6px">حداقل حجم — نماینده</div>
            <div style="font-size:22px;font-weight:800;color:#7dffa8"><?= number_format($minGbRep) ?> <small style="font-size:13px;font-weight:500">گیگ</small></div>
            <?php if (isset($overrides['min_gb_rep'])): ?>
              <div style="font-size:12px;color:#ffc107;margin-top:4px">از طریق تنظیمات override شده</div>
            <?php endif; ?>
          </div>
        </div>

        <form method="post" class="form-row" style="align-items:flex-end;gap:12px;flex-wrap:wrap">
          <input type="hidden" name="action" value="set_min_gb">
          <div>
            <label>نوع کاربر</label>
            <select name="which" style="padding:9px 11px;border-radius:8px;border:1px solid #2a4565;background:#0f1c2e;color:#fff">
              <option value="rep">نماینده</option>
              <option value="public">کاربر عادی</option>
            </select>
          </div>
          <div>
            <label>حداقل حجم (گیگ)</label>
            <input type="number" name="min_gb" min="1" max="2000" step="1" value="<?= $minGbRep ?>" required style="width:140px">
          </div>
          <div>
            <button class="btn btn-primary" type="submit">ذخیره حداقل حجم</button>
          </div>
        </form>
      </div>
      <?php endif; ?>

      <?php if ($tab === 'tx'): ?>
      <div class="section">
        <h2>همه خریدها و تراکنش‌ها</h2>
        <?php if (!$allTx): ?>
          <p style="color:var(--muted)">تراکنشی ثبت نشده.</p>
        <?php else: ?>
          <table>
            <thead><tr><th>کاربر</th><th>شرح</th><th>مبلغ</th><th>نوع</th><th>تاریخ</th></tr></thead>
            <tbody>
              <?php foreach (array_slice($allTx, 0, 100) as $tx): ?>
              <tr>
                <td><?= e($tx['username'] ?? '') ?></td>
                <td><?= e($tx['description'] ?? '') ?></td>
                <td style="color:<?= ($tx['amount']??0)<0?'#ff9a9a':'#ffffff' ?>">
                  <?= number_format(abs((int)($tx['amount'] ?? 0))) ?>
                </td>
                <td><?= e($tx['type'] ?? '') ?></td>
                <td><?= e(toJalali($tx['created_at'] ?? '')) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
<script src="purple-ui.js?v=7" defer></script></body>
</html>
