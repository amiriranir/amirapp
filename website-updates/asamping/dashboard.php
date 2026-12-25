<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/access_guard.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/PasarGuard.php';
require_once __DIR__ . '/mobile_lib.php';
require_once __DIR__ . '/unlimited_lib.php';
require_once __DIR__ . '/Zibal.php';
$config = require __DIR__ . '/config.php';

$user = requireLogin();
require_once __DIR__.'/feature43.php';
$featureUid=(int)$user['id'];
if (isset($_GET['logout'])) { logoutUser(); header('Location: login.php'); exit; }

$_gwZibal = (new Zibal($config))->isConfigured();


$message = '';
$error = '';
$tab = $_GET['tab'] ?? 'services';
if (isset(feature43List()[$tab]) && !feature43($tab,$featureUid)) {http_response_code(403);exit('این قابلیت در دسترس نیست.');}
if ($tab === 'orders') $tab = 'services';
$lookupResult = null;
$viewService = null;
$searchQ = trim((string)($_GET['q'] ?? ''));

$allServices = getUserServices($user['username']);
$services = $allServices;
if ($searchQ !== '') {
    $services = array_values(array_filter($allServices, function ($s) use ($searchQ) {
        $hay = ($s['vpn_username'] ?? '');
        return mb_stripos($hay, $searchQ) !== false;
    }));
}

if (isset($_GET['sid'])) {
    foreach ($allServices as $s) {
        if (($s['id'] ?? '') === $_GET['sid']) {
            $viewService = $s;
            $tab = 'services';
            break;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $featureAction=['request_rep'=>'representative','ticket_action'=>'support','support'=>'support','renew'=>'renew','renew_by_name'=>'renew','lookup'=>'renew','charge'=>'wallet','buy_volume'=>'buy_volume'];
    if(isset($featureAction[$action]) && !feature43($featureAction[$action],$featureUid)){http_response_code(403);exit;}


    if ($action === 'change_password') {
        $cur = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $new2 = (string)($_POST['new_password2'] ?? '');
        $tab = 'profile';
        if (!verifyPassword($cur, $user['password_hash'] ?? '')) {
            $error = 'رمز فعلی اشتباه است.';
        } elseif (strlen($new) < 6) {
            $error = 'رمز جدید حداقل ۶ کاراکتر باشد.';
        } elseif ($new !== $new2) {
            $error = 'تکرار رمز جدید مطابقت ندارد.';
        } else {
            updateUser($user['username'], ['password_hash' => hashPassword($new)]);
            $message = 'رمز عبور با موفقیت تغییر کرد.';
        }
    }

    if ($action === 'charge' && !feature43('online_payment',$featureUid)){http_response_code(403);exit('پرداخت آنلاین غیرفعال است.');}
    if ($action === 'request_rep') {
        $tab='representative';
        if (isPrivilegedUser($user)) $message='حساب شما هم‌اکنون نماینده است.';
        else {
            try { $created=createRepresentativeRequest((int)$user['id'], trim((string)($_POST['note'] ?? ''))); $message=$created?'درخواست نمایندگی برای بررسی مدیر ارسال شد.':'یک درخواست در انتظار بررسی دارید.'; }
            catch(Throwable $ex) { $error='ابتدا به‌روزرسانی دیتابیس را از install.php اجرا کنید.'; }
        }
    }
    if ($action === 'ticket_action') { $tab='support'; require __DIR__.'/tickets_action.php'; }
    if ($action === 'support') {
        $msg = trim((string)($_POST['message'] ?? ''));
        $tab = 'support';
        if (mb_strlen($msg) < 5) {
            $error = 'پیام خیلی کوتاه است.';
        } else {
            try {
                saveSupportMessage($user, $msg);
                $message = 'پیام شما ثبت شد. پشتیبانی پاسخ می‌دهد.';
            } catch (Exception $ex) {
                $error = 'خطا در ثبت پیام. جدول پشتیبانی را بسازید.';
            }
        }
    }
    if ($action === 'charge') {
        $amount = (int)($_POST['amount'] ?? 0);
        $receipt = trim((string)($_POST['receipt_note'] ?? ''));
        $payMethod = (string)($_POST['pay_method'] ?? 'receipt');
        $min = (int)($config['min_charge'] ?? 20000);
        $tab = 'wallet';
        if ($amount < $min) {
            $error = 'حداقل مبلغ شارژ ' . number_format($min) . ' تومان است.';
        } elseif ($payMethod === 'zibal' || $payMethod === 'online') {
            try {
                $zibal = new Zibal($config);
                $hasZibal = $zibal->isConfigured();
                if (!$hasZibal) {
                    throw new Exception('هیچ درگاه آنلاینی پیکربندی نشده است.');
                }
                $gatewayName = 'درگاه';
                $id = createChargeRequest($user['username'], $amount, 'در انتظار پرداخت ' . $gatewayName, '');
                $callback = rtrim((string)($config['site_url'] ?? ''), '/') . '/payment_callback.php';
                    $req = $zibal->request(
                        $amount,
                        $callback,
                        $id,
                        'شارژ کیف پول - ' . $id,
                        $user['mobile'] ?? null
                    );
                    $zibal->redirectToGateway((int)$req['trackId']);
            } catch (Exception $ex) {
                $error = $ex->getMessage();
            }
        } else {
            try {
                $img = '';
                if (!empty($_FILES['receipt_image']['name'])) {
                    $img = saveReceiptUpload($_FILES['receipt_image']);
                }
                $id = createChargeRequest($user['username'], $amount, $receipt, $img);
                $message = 'درخواست شارژ «' . $id . '» ثبت شد. پس از تایید ادمین موجودی اضافه می‌شود.';
            } catch (Exception $ex) {
                $error = $ex->getMessage();
            }
        }
    }


    if ($action === 'toggle_service') {
        $vpnUser = trim((string)($_POST['vpn_username'] ?? ''));
        $sid = trim((string)($_POST['service_id'] ?? ''));
        $tab = 'services';
        try {
            // فقط سرویس‌های متعلق به کاربر فعلی
            $owned = false;
            foreach (getUserServices($user['username']) as $s) {
                if (($s['vpn_username'] ?? '') === $vpnUser) { $owned = true; break; }
            }
            if (!$owned) {
                throw new Exception('دسترسی به این سرویس ندارید.');
            }
            $pg = new PasarGuard($config);
            $remote = $pg->getUser($vpnUser);
            $cur = $remote['status'] ?? 'active';
            $newStatus = ($cur === 'active') ? 'disabled' : 'active';
            $pg->modifyUser($vpnUser, ['status' => $newStatus]);
            $message = $newStatus === 'active' ? 'سرویس فعال شد.' : 'سرویس غیرفعال شد.';
            if ($sid !== '') {
                // refresh view
                $_GET['sid'] = $sid;
            }
        } catch (Exception $ex) {
            $error = 'خطا: ' . $ex->getMessage();
        }
    }

    if ($action === 'renew') {
        $vpnUser = trim((string)($_POST['vpn_username'] ?? ''));
        $tab = 'services';
        try {
            $ownedSvc = null;
            foreach (getUserServices($user['username']) as $s) {
                if (($s['vpn_username'] ?? '') === $vpnUser) { $ownedSvc = $s; break; }
            }
            if (!$ownedSvc) {
                throw new Exception('دسترسی به این سرویس ندارید.');
            }
            $pg = new PasarGuard($config);
            $remote = $pg->getUser($vpnUser);
            $currentLimit = (int)($remote['data_limit'] ?? 0);
            $origMonths = max(1, (int)($ownedSvc['months'] ?? 1));
            $origGb = (int)($ownedSvc['gb'] ?? 0);
            if ($origGb <= 0) {
                $origGb = $currentLimit > 0 ? (int)ceil($currentLimit / (1024 ** 3)) : 10;
            }
            $targetLimit = $origGb * (1024 ** 3);
            $price = renewPrice($origGb, $origMonths, $user);
            $user = findUserByUsername($user['username']);
            if ((int)($user['balance'] ?? 0) < $price) {
                $error = 'موجودی کافی نیست. نیاز: ' . number_format($price) . ' تومان';
            } elseif (!deductBalance($user['username'], $price)) {
                $error = 'خطا در کسر موجودی.';
            } else {
                // تمدید دقیقاً با همان مدت و حجم اولیه از ابتدا
                $pg->resetUserData($vpnUser);
                $newExp = time() + ($origMonths * 30 * 86400);
                $modifyFields = [
                    'expire' => $newExp,
                    'status' => 'active',
                    'data_limit' => $targetLimit,
                ];
                $pg->modifyUser($vpnUser, $modifyFields);
                db()->prepare('UPDATE services SET expire_at = ?, gb = ?, months = ? WHERE vpn_username = ?')
                    ->execute([date('Y-m-d H:i:s', $newExp), $origGb, $origMonths, $vpnUser]);
                addTransaction($user['username'], 'renew', -$price, "تمدید {$vpnUser} ({$origGb} گیگ / {$origMonths} ماه)");
                $totalDays = $origMonths * 30;
                $message = "سرویس «{$vpnUser}» با موفقیت تمدید شد ({$origGb} گیگ / {$totalDays} روز).";
                $_GET['sid'] = $ownedSvc['id'];
            }
        } catch (Exception $ex) {
            $error = 'خطا در تمدید: ' . $ex->getMessage();
        }
    }

        if ($action === 'buy_volume') {
        $gb = (int)($_POST['gb'] ?? 0);
        $vpnUser = trim((string)($_POST['vpn_username'] ?? ''));
        $tab = 'services';
        if ($gb < 1 || $gb > 2000) {
            $error = 'حجم بین ۱ تا ۲۰۰۰ گیگ باشد.';
        } else {
            try {
                $owned = false;
                foreach (getUserServices($user['username']) as $s) {
                    if (($s['vpn_username'] ?? '') === $vpnUser) { $owned = true; break; }
                }
                if (!$owned) {
                    throw new Exception('دسترسی به این سرویس ندارید.');
                }
                $pg = new PasarGuard($config);
                $remote = $pg->getUser($vpnUser);
                $st = $remote['status'] ?? '';
                $exp = isset($remote['expire']) ? apExpiry($remote['expire']) : 0;
                if ($st === 'expired' || ($exp > 0 && $exp < time())) {
                    $error = 'ابتدا اکانت را تمدید کنید، بعد حجم بخرید.';
                } else {
                    $price = $gb * pricePerGb($user);
                    $user = findUserByUsername($user['username']);
                    if ((int)($user['balance'] ?? 0) < $price) {
                        $error = 'موجودی کافی نیست.';
                    } elseif (!deductBalance($user['username'], $price)) {
                        $error = 'خطا در کسر موجودی.';
                    } else {
                        $currentLimit = (int)($remote['data_limit'] ?? 0);
                        $add = $gb * 1024 * 1024 * 1024;
                        $newLimit = ($currentLimit > 0 ? $currentLimit : 0) + $add;
                        $pg->modifyUser($vpnUser, ['data_limit' => $newLimit, 'status' => 'active']);
                        $newGb = (int)ceil($newLimit / (1024 ** 3));
                        db()->prepare('UPDATE services SET gb = ?, title = ? WHERE vpn_username = ?')
                            ->execute([$newGb, $newGb . ' گیگ (به‌روز)', $vpnUser]);
                        addTransaction($user['username'], 'volume', -$price, "خرید {$gb} گیگ برای {$vpnUser}");
                        $message = "{$gb} گیگابایت اضافه شد. حجم جدید: {$newGb} گیگ";
                        foreach (getUserServices($user['username']) as $_s) { if (($_s['vpn_username'] ?? '') === $vpnUser) { $_GET['sid'] = $_s['id']; break; } }
                    }
                }
            } catch (Exception $ex) {
                $error = 'خطا: ' . $ex->getMessage();
            }
        }
    }

if ($action === 'lookup') {
        $name = trim((string)($_POST['config_name'] ?? ''));
        $tab = 'renew';
        if ($name === '') {
            $error = 'شناسهٔ سرویس را وارد کنید.';
        } else {
            try {
                $pg = new PasarGuard($config);
                $owned = false; foreach ($allServices as $svc) { if (($svc['vpn_username'] ?? '') === $name) { $owned = true; break; } } if (!$owned) throw new Exception('not owned');
                $lookupResult = $pg->getUser($name);
            } catch (Exception $ex) {
                $error = 'کانفیگ یافت نشد.';
            }
        }
    }

    if ($action === 'renew_by_name') {
        $name = trim((string)($_POST['config_name'] ?? ''));
        $tab = 'renew';
        try {
            $ownedSvc = null;
            foreach (getUserServices($user['username']) as $s) {
                if (($s['vpn_username'] ?? '') === $name) { $ownedSvc = $s; break; }
            }
            if (!$ownedSvc) {
                throw new Exception('این کانفیگ متعلق به حساب شما نیست یا در لیست سرویس‌هایتان ثبت نشده است.');
            }
            $pg = new PasarGuard($config);
            $remote = $pg->getUser($name);
            $currentLimit = (int)($remote['data_limit'] ?? 0);
            $origMonths = max(1, (int)($ownedSvc['months'] ?? 1));
            $origGb = (int)($ownedSvc['gb'] ?? 0);
            if ($origGb <= 0) {
                $origGb = $currentLimit > 0 ? (int)ceil($currentLimit / (1024 ** 3)) : 10;
            }
            $targetLimit = $origGb * (1024 ** 3);
            $price = renewPrice($origGb, $origMonths, $user);
            $user = findUserByUsername($user['username']);
            if ((int)($user['balance'] ?? 0) < $price) {
                $error = 'موجودی کافی نیست. نیاز: ' . number_format($price) . ' تومان';
            } elseif (!deductBalance($user['username'], $price)) {
                $error = 'خطا در کسر موجودی.';
            } else {
                // تمدید دقیقاً با همان مدت و حجم اولیه از ابتدا
                $pg->resetUserData($name);
                $newExp = time() + ($origMonths * 30 * 86400);
                $modifyFields = [
                    'expire' => $newExp,
                    'status' => 'active',
                    'data_limit' => $targetLimit,
                ];
                $pg->modifyUser($name, $modifyFields);
                try {
                    db()->prepare('UPDATE services SET expire_at = ?, gb = ?, months = ? WHERE vpn_username = ?')
                        ->execute([date('Y-m-d H:i:s', $newExp), $origGb, $origMonths, $name]);
                } catch (Throwable $ignore) {}
                addTransaction($user['username'], 'renew', -$price, "تمدید کانفیگ {$name} ({$origGb} گیگ / {$origMonths} ماه)");
                $totalDays = $origMonths * 30;
                $message = "کانفیگ «{$name}» با موفقیت تمدید شد ({$origGb} گیگ / {$totalDays} روز).";
                $lookupResult = $pg->getUser($name);
            }
        } catch (Exception $ex) {
            $error = 'خطا: ' . $ex->getMessage();
        }
    }

    // refresh
    $user = findUserByUsername($user['username']);
    $allServices = getUserServices($user['username']);
    $services = $allServices;
    if ($searchQ !== '') {
        $services = array_values(array_filter($allServices, function ($s) use ($searchQ) {
            $hay = ($s['vpn_username'] ?? '');
            return mb_stripos($hay, $searchQ) !== false;
        }));
    }
}

$user = findUserByUsername($user['username']);
$balance = (int)($user['balance'] ?? 0);

// همگام‌سازی حجم/وضعیت از پنل برای سرویس بازشده
$remoteService = null;
if ($viewService && !empty($viewService['vpn_username'])) {
    try {
        $pgSync = new PasarGuard($config);
        $remoteService = $pgSync->getUser($viewService['vpn_username']);
        $dl = (int)($remoteService['data_limit'] ?? 0);
        $liveGb = $dl > 0 ? (int)ceil($dl / (1024 ** 3)) : (int)($viewService['gb'] ?? 0);
        if ($liveGb > 0 && $liveGb !== (int)($viewService['gb'] ?? 0)) {
            updateServiceByCode($viewService['id'], [
                'gb' => $liveGb,
                'title' => $liveGb . ' گیگ / ' . (int)($viewService['months'] ?? 1) . ' ماه',
            ]);
            $viewService['gb'] = $liveGb;
            $viewService['title'] = $liveGb . ' گیگ / ' . (int)($viewService['months'] ?? 1) . ' ماه';
        }
        if (!empty($remoteService['subscription_url'])) {
            $viewService['subscription_url'] = $remoteService['subscription_url'];
        }
        $exp = $remoteService['expire'] ?? null;
        if ($exp) {
            $viewService['expire_at'] = date('Y-m-d H:i:s', apExpiry($exp));
        }
    } catch (Exception $e) {}
}

$charges = getUserCharges($user['username']);
$myOrders = getUserPublicOrders((int)$user['id']);
$supportMsgs = [];
try { $supportMsgs = getUserSupportMessages((int)$user['id']); } catch (Exception $e) {}
$txs = getUserTransactions($user['username']);
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta name="robots" content="noindex, nofollow">
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>پنل کاربری | AsamPing</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .brand img { height: 30px; }
    .dash {
      max-width: 720px;
      width: 100%;
      margin: 24px auto 56px;
      padding: 0 16px;
      box-sizing: border-box;
    }
    .dash-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 16px;
      flex-wrap: wrap;
      gap: 10px;
    }
    .dash-header h1 {
      margin: 0;
      font-size: 18px;
      font-weight: 800;
      letter-spacing: -.3px;
    }
    .cards {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 10px;
      margin-bottom: 16px;
    }
    .card .value.green { color: var(--white); }
    .sub-box {
      width: 100%;
      box-sizing: border-box;
    }
    .sub-box h2 {
      margin: 0 0 12px;
      font-size: 15px;
      font-weight: 700;
    }
    .tab-content {
      min-height: 280px;
      width: 100%;
    }
    .form-row label { margin-bottom: 4px; }
    .form-row input, .form-row select, .form-row textarea {
      padding: 9px 11px;
      min-width: 0;
      width: 100%;
    }
    .form-row textarea {
      width: 100%;
      min-height: 48px;
    }
    .form-row > div {
      flex: 1 1 100%;
      min-width: 0;
    }
    .info-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 6px 12px;
      font-size: 13px;
    }
    .info-grid span:nth-child(odd) { color: var(--muted); }
    .receipt-thumb {
      max-width: 72px;
      border-radius: 6px;
      margin-top: 4px;
      border: 1px solid var(--border);
    }
    table { table-layout: fixed; width: 100%; }
    table td, table th { word-break: break-word; }
    .search-bar {
      display: flex;
      gap: 8px;
      margin-bottom: 14px;
      align-items: center;
    }
    .search-bar input {
      flex: 1;
      min-width: 0;
    }
    .search-bar .btn {
      flex-shrink: 0;
    }
    .sub-box{border:1px solid #2a4565 !important}.svc-card{border:1px solid #2a4565 !important;
      display: block;
      color: inherit;
      padding: 14px 14px;
      margin-bottom: 10px;
      border: 1px solid var(--border);
      border-radius: 10px;
      background: var(--bg-2);
      transition: border-color .15s, background .15s;
    }
    .svc-card:last-child {
      margin-bottom: 0;
    }
    .svc-card:hover {
      border-color: var(--border-2);
      background: #141414;
    }
    .svc-card h3 {
      margin: 0 0 6px;
      font-size: 14px;
      font-weight: 700;
    }
    .svc-card .svc-meta {
      font-size: 12.5px;
      color: var(--muted);
      line-height: 1.6;
    }
    @media (max-width: 520px) {
      .cards { grid-template-columns: 1fr; }
    }
  </style>



<link rel="stylesheet" href="purple-global.css?v=7">
<link rel="stylesheet" href="purple-ui.css?v=7"><link rel="stylesheet" href="premium.css?v=7"><link rel="stylesheet" href="layout-v7.css?v=20261221"><link rel="stylesheet" href="design45.css?v=45">
</head>
<body class="ap-dashboard">
  <header class="topbar">
    <a class="brand" href="index.php"><img src="<?= e(asset_url('assets/v3/mark.webp')) ?>" alt="AsamPing"></a>
    <div style="display:flex;gap:10px;align-items:center">
      <span style="color:var(--muted);font-size:13px"><?= e($user['username']) ?></span>
      <a class="btn btn-outline" href="?logout=1">خروج</a>
    </div>
  </header>

  <div class="dash">
    <div class="dash-header">
      <div><span class="eyebrow">حساب من</span><h1>پنل کاربری</h1><p class="panel-intro">مدیریت سرویس‌ها، کیف پول و سفارش‌ها</p></div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="btn btn-primary" href="purchase.php">ساخت سرویس</a>
      </div>
    </div>

    <?php if (!empty($_GET['welcome'])): ?><div class="msg ok">خوش آمدید! از اینجا سرویس بخرید و اکانت‌هایتان را مدیریت کنید.</div><?php endif; ?>
    <?php if ($message): ?><div class="msg ok"><?= e($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>

    <?php require __DIR__.'/announcements44.php'; if(feature43('announcements',$featureUid)): ?><a class="btn" href="inbox47.php">صندوق پیام‌ها</a><?php endif; ?>
    <div class="cards">
      <div class="card wallet-stat"><h3>موجودی کیف پول</h3><div class="value green"><?= number_format($balance) ?> تومان</div></div>
      <div class="card service-stat"><h3>تعداد سرویس‌ها</h3><div class="value"><?= count($allServices) ?></div></div>
    </div>

    <nav class="tabs panel-nav" aria-label="منوی حساب">
      <a href="?tab=services" class="<?= $tab==='services'?'active':'' ?>">سرویس‌های من</a>
<?php if(feature43('renew',$featureUid)): ?>      <a href="?tab=renew" class="<?= $tab==='renew'?'active':'' ?>">تمدید</a><?php endif; ?>
      <?php if(feature43('wallet',$featureUid)): ?><a href="?tab=wallet" class="<?= $tab==='wallet'?'active':'' ?>">کیف پول</a><?php endif; ?>
      <a href="?tab=history" class="<?= $tab==='history'?'active':'' ?>">تاریخچه خرید</a>
      <a href="?tab=profile" class="<?= $tab==='profile'?'active':'' ?>">پروفایل</a>
<?php if(feature43('support',$featureUid)): ?>      <a href="?tab=support" class="<?= $tab==='support'?'active':'' ?>">تیکت پشتیبانی</a><?php endif; ?>
<?php if(feature43('representative',$featureUid) && !isPrivilegedUser($user)): ?>      <a href="?tab=representative" class="<?= $tab==='representative'?'active':'' ?>">نمایندگی</a><?php endif; ?>

    </nav>

    <div class="tab-content">
    <?php if ($tab === 'services'): ?>

      <?php
        $pendingOrders = array_values(array_filter($myOrders ?? [], fn($o) => ($o['status'] ?? '') === 'pending'));
        if ($pendingOrders && !$viewService):
      ?>
        <div class="sub-box" style="border:1px solid #5a4a20;background:#1a1608">
          <h2 style="font-size:15px">سفارش‌های در انتظار تأیید</h2>
          <?php foreach ($pendingOrders as $o): ?>
            <div style="border:1px solid #3a3a2a;border-radius:10px;padding:10px;margin-top:8px;font-size:13px">
              <?= (int)$o['gb'] ?> گیگ / <?= (int)$o['months'] ?> ماه —
              <?= number_format((int)$o['price']) ?> تومان
              <span style="color:#ffd080"> · در انتظار</span>
              <div style="color:var(--muted);font-size:11px;margin-top:4px"><?= e(toJalali($o['created_at'] ?? '')) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($viewService): ?>
        <div class="sub-box">
          <h2><?= e($viewService['title'] ?? 'سرویس') ?></h2>
          <div class="info-grid" style="margin-bottom:12px">
            <span>اسم کانفیگ</span><span style="direction:ltr"><?= e($viewService['vpn_username'] ?? '') ?></span>
            <span>حجم</span><span><?= (int)($viewService['gb'] ?? 0) ?> گیگ</span>
            <span>مدت</span><span><?= (int)($viewService['months'] ?? 0) ?> ماه</span>
            <span>قیمت</span><span><?= number_format((int)($viewService['price'] ?? 0)) ?> تومان</span>
            <span>تاریخ خرید</span><span><?= e(toJalali($viewService['created_at'] ?? '')) ?></span>
            <span>انقضا</span><span><?= e(!empty($viewService['expire_at']) ? toJalali($viewService['expire_at']) : '—') ?></span>
          </div>
          <?php
            $appSid = $viewService['id'];
            $appUrl = ulIsUnlimited((string)$appSid) ? '' : ($viewService['subscription_url'] ?? '');
            require __DIR__.'/app_card.php';
          ?>
          <?php
            $liveStatus = $remoteService['status'] ?? 'unknown';
            $used = (int)($remoteService['used_traffic'] ?? 0);
            $limit = (int)($remoteService['data_limit'] ?? 0);
            $stFa = match($liveStatus) {
              'active' => 'فعال', 'disabled' => 'غیرفعال', 'expired' => 'منقضی',
              'limited' => 'اتمام حجم', 'on_hold' => 'در انتظار', default => $liveStatus
            };
            $stCol = in_array($liveStatus, ['active','on_hold'], true) ? '#7dffa8' : '#ff6b6b';
          ?>
          <div class="stat-boxes" style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:14px">
            <div class="stat-box" style="border:1px solid #2a4565;border-radius:12px;padding:12px;background:#0c1624">
              <div style="font-size:11px;color:var(--muted)">وضعیت</div>
              <div id="stLabel" style="color:<?= $stCol ?>;font-weight:700;font-size:16px;margin-top:4px"><?= e($stFa) ?></div>
            </div>
            <div class="stat-box" style="border:1px solid #2a4565;border-radius:12px;padding:12px;background:#0c1624">
              <div style="font-size:11px;color:var(--muted)">حجم فعلی</div>
              <div style="font-weight:700;font-size:16px;margin-top:4px"><?= (int)($viewService['gb'] ?? 0) ?> گیگ</div>
            </div>
            <div class="stat-box" style="border:1px solid #2a4565;border-radius:12px;padding:12px;background:#0c1624;grid-column:1/-1">
              <div style="font-size:11px;color:var(--muted)">مصرف</div>
              <div style="font-weight:700;font-size:15px;margin-top:4px"><?= formatBytes($used) ?> / <?= formatBytes($limit) ?></div>
            </div>
          </div>
          <button type="button" id="toggleBtn" data-vpn="<?= e($viewService['vpn_username'] ?? '') ?>"
            class="btn" style="margin-bottom:14px;background:<?= $liveStatus==='disabled'?'#1a4a2a':'#4a1a1a' ?>;color:<?= $liveStatus==='disabled'?'#7dffa8':'#ffb4b4' ?>;border:1px solid <?= $liveStatus==='disabled'?'#2a6a4a':'#7a3030' ?>">
            <?= ($liveStatus === 'disabled') ? 'فعال کردن کانفیگ' : 'غیرفعال کردن کانفیگ' ?>
          </button>
          <script>
          (function(){
            var btn = document.getElementById('toggleBtn');
            if (!btn) return;
            btn.addEventListener('click', function(){
              btn.disabled = true;
              var fd = new FormData();
              fd.append('action', 'toggle_service');
              fd.append('vpn_username', btn.getAttribute('data-vpn'));
              fetch('api.php', { method:'POST', body: fd, credentials:'same-origin' })
                .then(r => r.json()).then(function(d){
                  btn.disabled = false;
                  if (!d.ok) { alert(d.error || 'خطا'); return; }
                  document.getElementById('stLabel').textContent = d.label;
                  document.getElementById('stLabel').style.color = d.color;
                  btn.textContent = d.status === 'disabled' ? 'فعال کردن کانفیگ' : 'غیرفعال کردن کانفیگ';
                  btn.style.background = d.status === 'disabled' ? '#1a4a2a' : '#4a1a1a';
                  btn.style.color = d.status === 'disabled' ? '#7dffa8' : '#ffb4b4';
                  btn.style.borderColor = d.status === 'disabled' ? '#2a6a4a' : '#7a3030';
                }).catch(function(){ btn.disabled = false; alert('خطای شبکه'); });
            });
          })();
          </script>

          <?php
            $isExpired = in_array($liveStatus, ['expired', 'limited'], true)
              || (isset($days) && $days !== null && $days < 0)
              || (isset($remoteService['expire']) && $remoteService['expire'] && apExpiry($remoteService['expire']) < time());
            // اگر expire از remote
            if (!empty($remoteService['expire']) && apExpiry($remoteService['expire']) < time()) $isExpired = true;
            if (($liveStatus ?? '') === 'active') $isExpired = false;
          ?>

          <?php if(feature43('renew',$featureUid)):
            $origRenewGb = max(1, (int)($viewService['gb'] ?? 10));
            $origRenewMonths = max(1, (int)($viewService['months'] ?? 1));
            $origRenewPrice = renewPrice($origRenewGb, $origRenewMonths, $user);
          ?><div style="border:1px solid #5a3a20;border-radius:12px;padding:14px;margin:14px 0;background:#1a1208">
            <h3 style="margin:0 0 10px;font-size:14px;color:#ffd080">تمدید</h3>
            <p style="font-size:12px;color:var(--muted);margin:0 0 12px">سرویس با همان پلن اولیه (<?= (int)$origRenewGb ?> گیگ / <?= (int)$origRenewMonths ?> ماه) از ابتدا تمدید می‌شود.</p>
            <form method="post" class="form-row" id="renewForm">
              <input type="hidden" name="action" value="renew">
              <input type="hidden" name="vpn_username" value="<?= e($viewService['vpn_username'] ?? '') ?>">
              <div>
                <label>مبلغ تمدید</label>
                <div id="renewPrice" style="color:#7dffa8;font-weight:700;padding:8px 0"><?= number_format($origRenewPrice) ?> تومان</div>
              </div>
              <button class="btn btn-primary" type="submit">تمدید و پرداخت</button>
            </form>
          </div>
          <?php endif; ?>
          <?php if (!$isExpired && feature43('buy_volume',$featureUid)): ?>
          <div style="border:1px solid #2a4565;border-radius:12px;padding:14px;margin:14px 0;background:#0c1624">
            <h3 style="margin:0 0 10px;font-size:14px">افزایش حجم</h3>
            <form method="post" class="form-row">
              <input type="hidden" name="action" value="buy_volume">
              <input type="hidden" name="vpn_username" value="<?= e($viewService['vpn_username'] ?? '') ?>">
              <div><label>گیگابایت</label><input type="number" name="gb" id="volGb" min="1" max="2000" value="10" required></div>
              <div><label>مبلغ</label><div id="volPrice" style="color:#7dffa8;font-weight:700;padding:8px 0">—</div></div>
              <button class="btn btn-primary" type="submit">خرید حجم</button>
            </form>
          </div>
          <?php endif; ?>
          <p style="margin-top:16px">
            <a href="?tab=services" class="btn btn-outline" style="border:1px solid #3a5a7a;padding:8px 16px">بازگشت به لیست</a>
          </p>
          <script>
            (function(){
              const ppg = <?= (int)pricePerGb($user) ?>;
              const vg=document.getElementById('volGb'); const vp=document.getElementById('volPrice');
              if (vg && vp) {
                function cv(){ vp.textContent=((parseInt(vg.value)||0)*ppg).toLocaleString('en-US')+' تومان'; }
                vg.addEventListener('input', cv); cv();
              }
            })();
          </script>
        </div>
      <?php else: ?>
        <div class="sub-box">
          <h2>سرویس‌های من</h2>
          <form method="get" class="search-bar">
            <input type="hidden" name="tab" value="services">
            <input type="text" name="q" placeholder="جستجو با اسم کانفیگ" value="<?= e($searchQ) ?>">
            <button class="btn btn-primary" type="submit">جستجو</button>
          </form>
          <?php if (!$services): ?>
            <p style="color:var(--muted);font-size:13px">
              <?= $searchQ !== '' ? 'نتیجه‌ای یافت نشد.' : 'هنوز سرویسی ندارید.' ?>
              <a href="purchase.php">ساخت سرویس</a>
            </p>
          <?php else: ?>
            <?php foreach ($services as $s):
                $days = daysUntil($s['expire_at'] ?? null);
                $stLive = 'فعال'; $stColor = '#7dffa8';
                try {
                    $pgL = new PasarGuard($config);
                    $rm = $pgL->getUser($s['vpn_username'] ?? '');
                    $raw = $rm['status'] ?? 'active';
                    if ($raw === 'active') { $stLive = 'فعال'; $stColor = '#7dffa8'; }
                    elseif ($raw === 'disabled') { $stLive = 'غیرفعال'; $stColor = '#ff6b6b'; }
                    elseif ($raw === 'expired') { $stLive = 'منقضی'; $stColor = '#ff6b6b'; }
                    elseif ($raw === 'limited') { $stLive = 'اتمام حجم'; $stColor = '#ffd080'; }
                    else { $stLive = $raw; }
                    if (!empty($rm['expire'])) $days = (int)ceil((apExpiry($rm['expire']) - time()) / 86400);
                } catch (Exception $e) {}
              ?>
              <a href="?tab=services&sid=<?= e($s['id'] ?? '') ?>" class="svc-card" style="position:relative;display:block;color:inherit">
                <div style="position:absolute;left:12px;top:12px;text-align:left;font-size:11px;line-height:1.55">
                  <div style="color:<?= $stColor ?>;font-weight:700"><?= e($stLive) ?></div>
                  <div style="color:var(--muted)"><?= $days === null ? '—' : ($days < 0 ? 'منقضی' : $days . ' روز') ?></div>
                </div>
                <h3 style="padding-left:72px;margin:0 0 6px;font-size:14px"><?= e($s['title'] ?? 'سرویس') ?></h3>
                <div class="svc-meta">
                  اسم کانفیگ: <strong style="direction:ltr"><?= e($s['vpn_username'] ?? '—') ?></strong><br>شناسهٔ سرویس: <strong style="direction:ltr;color:#7dffa8"><?= e($s['id'] ?? '—') ?></strong>
                </div>
              </a>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>

    <?php if ($tab === 'renew'): ?>
      <div class="sub-box">
        <h2>جستجو و تمدید کانفیگ</h2>
        <form method="post" class="form-row">
          <input type="hidden" name="action" value="lookup">
          <div style="flex:1;min-width:160px">
            <label>اسم کانفیگ</label>
            <input type="text" name="config_name" placeholder="جستجو با اسم کانفیگ" required value="<?= e($_POST['config_name'] ?? '') ?>">
          </div>
          <button class="btn btn-primary" type="submit">جستجو</button>
        </form>
      </div>
      <?php if ($lookupResult): ?>
        <div class="sub-box">
          <h2><?= e($lookupResult['username'] ?? '') ?></h2>
          <div class="info-grid" style="margin-bottom:12px">
            <span>وضعیت</span><span><?= e($lookupResult['status'] ?? '') ?></span>
            <span>حجم</span><span><?= formatBytes((int)($lookupResult['data_limit'] ?? 0)) ?></span>
            <span>مصرف</span><span><?= formatBytes((int)($lookupResult['used_traffic'] ?? 0)) ?></span>
            <span>انقضا</span><span><?= formatExpire(isset($lookupResult['expire']) && $lookupResult['expire'] ? (int)$lookupResult['expire'] : null) ?></span>
          </div>
          <?php
            $lrSvc = null;
            foreach ($allServices as $_ls) {
                if (($_ls['vpn_username'] ?? '') === ($lookupResult['username'] ?? '')) { $lrSvc = $_ls; break; }
            }
            $lrGb = max(1, (int)($lrSvc['gb'] ?? (int)ceil(((int)($lookupResult['data_limit'] ?? 0)) / (1024 ** 3))));
            $lrMonths = max(1, (int)($lrSvc['months'] ?? 1));
            $lrPrice = renewPrice($lrGb, $lrMonths, $user);
          ?>
          <p style="font-size:12.5px;color:var(--muted);margin:0 0 10px">تمدید دقیقاً با همان پلن اولیه (<?= $lrGb ?> گیگ / <?= $lrMonths ?> ماه) انجام می‌شود · مبلغ: <strong style="color:#7dffa8"><?= number_format($lrPrice) ?> تومان</strong></p>
          <form method="post" class="form-row">
            <input type="hidden" name="action" value="renew_by_name">
            <input type="hidden" name="config_name" value="<?= e($lookupResult['username']) ?>">
            <button class="btn btn-primary" type="submit">تمدید از کیف پول</button>
          </form>
        </div>
      <?php endif; ?>
    <?php endif; ?>

    <?php if ($tab === 'wallet'): ?>
      <div class="sub-box">
        <h2>شارژ کیف پول</h2>
        <form method="post" enctype="multipart/form-data" id="chargeForm">
          <input type="hidden" name="action" value="charge">
          <input type="hidden" name="pay_method" id="chargePayMethod" value="online">
          <div class="form-row">
            <div>
              <label>مبلغ (تومان)</label>
              <input type="number" name="amount" min="<?= (int)($config['min_charge']??20000) ?>" step="10000" required>
            </div>
          </div>
          <p style="font-size:12px;color:var(--muted);margin:10px 0 6px">حداقل <?= number_format((int)($config['min_charge']??20000)) ?> تومان · پرداخت آنلاین</p>
          <?php if ($_gwZibal): ?>
          <div style="margin:10px 0 6px">
            <label style="display:block;margin-bottom:8px;font-size:13px">انتخاب درگاه</label>
            <div style="display:flex;flex-wrap:wrap;gap:10px">
              <?php if ($_gwZibal): ?>
              <label style="flex:1;min-width:120px;display:flex;align-items:center;gap:8px;padding:10px 12px;border:1px solid var(--border,#333);border-radius:10px;cursor:pointer">
                <input type="radio" name="pay_gateway" value="zibal" checked>
                <span>پرداخت با درگاه</span>
              </label>
              <?php endif; ?>
            </div>
          </div>
          <?php endif; ?>
          <button class="btn btn-primary" type="submit" style="margin-top:8px;width:100%" id="chargeSubmitBtn">پرداخت آنلاین</button>
          <details style="margin-top:14px">
            <summary style="cursor:pointer;font-size:13px;color:var(--muted)">یا ثبت دستی با عکس رسید</summary>
            <div style="margin-top:10px">
              <label style="font-size:12px;color:var(--muted)">توضیح / کد پیگیری</label>
              <textarea name="receipt_note" placeholder="کد پیگیری یا توضیح"></textarea>
            </div>
            <div style="margin-top:10px">
              <label style="font-size:12px;color:var(--muted)">عکس رسید پرداخت</label>
              <input type="file" name="receipt_image" accept="image/jpeg,image/png,image/webp,image/gif">
            </div>
            <button class="btn btn-outline" type="submit" style="margin-top:10px" onclick="document.getElementById('chargePayMethod').value='receipt'">ثبت درخواست دستی</button>
          </details>
        </form>
      </div>
      <?php if ($charges): ?>
      <div class="sub-box">
        <h2>درخواست‌های من</h2>
        <table>
          <thead><tr><th>کد</th><th>مبلغ</th><th>رسید</th><th>وضعیت</th><th>تاریخ</th></tr></thead>
          <tbody>
            <?php foreach ($charges as $c): ?>
            <tr>
              <td><?= e($c['id']) ?></td>
              <td><?= number_format((int)$c['amount']) ?></td>
              <td>
                <?= e($c['receipt_note'] ?? '') ?>
                <?php if (!empty($c['receipt_image'])): ?>
                  <br><a href="<?= e($c['receipt_image']) ?>" target="_blank"><img class="receipt-thumb" src="<?= e($c['receipt_image']) ?>" alt="رسید"></a>
                <?php endif; ?>
              </td>
              <td><?php $st=$c['status']; $l=$st==='pending'?'در انتظار':($st==='approved'?'تایید':'رد'); ?><span class="badge <?= e($st) ?>"><?= $l ?></span></td>
              <td><?= e(toJalali($c['created_at'] ?? '')) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    <?php endif; ?>

    
    <?php if ($tab === 'orders'): ?>
      <div class="sub-box">
        <h2>سفارش‌های در انتظار تأیید</h2>
        <p style="color:var(--muted);font-size:13px;margin:0 0 12px">بعد از تأیید ادمین، سرویس به «سرویس‌های من» اضافه می‌شود.</p>
        <?php if (empty($myOrders)): ?>
          <p style="color:var(--muted)">سفارشی ندارید. <a href="purchase.php">ثبت سفارش جدید</a></p>
        <?php else: ?>
          <table>
            <thead><tr><th>کد</th><th>حجم</th><th>مبلغ</th><th>وضعیت</th><th>تاریخ</th></tr></thead>
            <tbody>
              <?php foreach ($myOrders as $o): ?>
              <tr>
                <td><?= e($o['order_code']) ?></td>
                <td><?= (int)$o['gb'] ?>G / <?= (int)$o['months'] ?>م</td>
                <td><?= number_format((int)$o['price']) ?></td>
                <td>
                  <?php $st=$o['status']; $l=$st==='pending'?'انتظار':($st==='approved'?'تأیید شده':($st==='rejected'?'رد شده':$st)); ?>
                  <span class="badge <?= e($st) ?>"><?= $l ?></span>
                </td>
                <td><?= e(toJalali($o['created_at'] ?? '')) ?></td>
              </tr>
              <?php if ($st==='approved' && !empty($o['subscription_url'])): ?>
              <tr><td colspan="5" style="font-size:11px;direction:ltr;text-align:left"></td></tr>
              <?php endif; ?>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    
    <?php if ($tab === 'support'): ?>
      <?php require __DIR__.'/tickets_user.php'; ?>
    <?php endif; ?>

<?php if ($tab === 'representative'): ?>
<div class="sub-box">
  <h2>درخواست نمایندگی AsamPing</h2>
  <?php if (isPrivilegedUser($user)): ?>
    <div class="msg ok">نمایندگی حساب شما فعال است. خرید فقط برای حساب خودتان مجاز است.</div>
  <?php else: ?>
    <?php try { $repReq=getRepresentativeRequest((int)$user['id']); } catch(Throwable $e) { $repReq=null; } ?>
    <?php if ($repReq && $repReq['status']==='pending'): ?>
      <div class="msg">درخواست شما در انتظار بررسی مدیر است.</div>
    <?php elseif ($repReq && $repReq['status']==='rejected'): ?>
      <div class="msg err">درخواست قبلی رد شده است. می‌توانید درخواست جدید ارسال کنید.</div>
      <form method="post"><input type="hidden" name="action" value="request_rep"><button class="btn btn-primary" type="submit">ارسال درخواست جدید</button></form>
    <?php else: ?>
      <form method="post"><input type="hidden" name="action" value="request_rep"><button class="btn btn-primary" type="submit">درخواست نمایندگی</button></form>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($tab === 'profile'): ?>
      <div class="sub-box">
        <h2>پروفایل</h2>
        <div class="info-grid" style="margin-bottom:16px">
          <span>نام کاربری</span><span><?= e($user['username']) ?></span>

          <span>نوع حساب</span><span><?= isPrivilegedUser($user) ? 'نماینده / ویژه' : 'عادی' ?></span>
          <span>قیمت هر گیگ</span><span><?= number_format(pricePerGb($user)) ?> تومان</span>
          <span>موجودی</span><span><?= number_format((int)($user['balance']??0)) ?> تومان</span>
        </div>
        <h3 style="font-size:14px;margin:0 0 10px">تغییر رمز عبور</h3>
        <form method="post">
          <input type="hidden" name="action" value="change_password">
          <div class="form-row">
            <div><label>رمز فعلی</label><input type="password" name="current_password" required></div>
          </div>
          <div class="form-row">
            <div><label>رمز جدید</label><input type="password" name="new_password" required minlength="6"></div>
            <div><label>تکرار رمز جدید</label><input type="password" name="new_password2" required minlength="6"></div>
          </div>
          <button class="btn btn-primary" type="submit" style="margin-top:10px">ذخیره رمز</button>
        </form>
      </div>
    <?php endif; ?>

<?php if ($tab === 'history'): ?>
      <div class="sub-box">
        <h2>تاریخچه خرید</h2>
        <?php if (!$txs): ?>
          <p style="color:var(--muted)">تراکنشی نیست.</p>
        <?php else: ?>
          <table>
            <thead><tr><th>شرح</th><th>مبلغ</th><th>تاریخ</th></tr></thead>
            <tbody>
              <?php foreach ($txs as $tx): ?>
              <tr>
                <td><?= e($tx['description']) ?></td>
                <td style="color:<?= $tx['amount']<0?'#ff9a9a':'#ffffff' ?>">
                  <?= number_format(abs($tx['amount'])) ?> <?= $tx['amount']<0?'(کسر)':'(واریز)' ?>
                </td>
                <td><?= e(toJalali($tx['created_at'] ?? '')) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    </div><!-- /.tab-content -->
  </div>

<?php require __DIR__ . '/ui-footer.php'; ?>
<script src="qr-local.js?v=6" defer></script><script src="delivery.js?v=6" defer></script><script src="purple-ui.js?v=7" defer></script></body>
</html>
