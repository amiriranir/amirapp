<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/access_guard.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/PasarGuard.php';
require_once __DIR__ . '/unlimited_lib.php';
require_once __DIR__ . '/Zibal.php';
$config = getConfig();

$loggedIn = currentUser();
if (!$loggedIn) {
    header('Location: register.php?need=1');
    exit;
}
if (isUserDisabled($loggedIn)) {
    logoutUser();
    header('Location: login.php?disabled=1');
    exit;
}

require_once __DIR__.'/feature43.php';require_once __DIR__.'/web_security.php';$uid=(int)$loggedIn['id'];if(!feature43('purchase',$uid)){http_response_code(403);exit('خرید موقتاً غیرفعال است.');}
$error = '';
$success = null;
$isPriv = isPrivilegedUser($loggedIn);
$priceGb = pricePerGb($loggedIn);
$minGb = $isPriv
    ? (int)($config['min_gb_rep'] ?? 1)
    : (int)($config['min_gb_public'] ?? 25);
$monthExtra = (int)($config['month_extra_fee'] ?? 50000);
$balance = (int)($loggedIn['balance'] ?? 0);

// وضعیت درگاه‌ها برای نمایش در فرم
$_gwZibal = (new Zibal($config))->isConfigured();
$unlimitedEnabled = ulEnabled('unlimited');
$unlimitedPlans = $unlimitedEnabled ? ulActivePlans() : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'buy_unlimited') {
    webRequireCsrf();
    if (!$unlimitedEnabled) {
        http_response_code(403);
        $error = 'فروش اشتراک نامحدود در حال حاضر غیرفعال است.';
    } else {
        $planId = (int)($_POST['plan_id'] ?? 0);
        $plan = ulFindActivePlan($planId);
        if (!$plan) {
            $error = 'پلن نامحدود انتخاب‌شده معتبر یا فعال نیست.';
        } else {
            $seats = max(1, (int)$plan['seats']);
            $months = max(1, (int)$plan['months']);
            $price = max(0, (int)$plan['price']);
            $expireSec = $months * 30 * 86400;
            $user = findUserByUsername($loggedIn['username']);
            $balance = (int)($user['balance'] ?? 0);
            if ($price <= 0) {
                $error = 'تعرفه این پلن نامعتبر است.';
            } elseif (!feature43('wallet_payment', $uid) || $balance < $price) {
                $error = 'برای خرید پلن نامحدود، ابتدا کیف پول خود را به مبلغ ' . number_format($price) . ' تومان شارژ کنید.';
            } elseif (!deductBalance($loggedIn['username'], $price)) {
                $error = 'خطا در کسر موجودی.';
            } else {
                try {
                    $pg = new PasarGuard($config);
                    $vpnName = generateUsername('u');
                    $pg->createUser($vpnName, (int)$config['group_id'], 0, $expireSec, "نامحدود {$seats} کاربره - {$loggedIn['username']}");
                    $serviceId = 'UL' . time() . random_int(10, 99);
                    $service = [
                        'id' => $serviceId,
                        'vpn_username' => $vpnName,
                        'subscription_url' => '',
                        'gb' => 0,
                        'months' => $months,
                        'title' => "نامحدود {$seats} کاربره / {$months} ماه",
                        'price' => $price,
                        'created_at' => date('Y-m-d H:i:s'),
                        'expire_at' => date('Y-m-d H:i:s', time() + $expireSec),
                    ];
                    addServiceToUser($loggedIn['username'], $service);
                    db()->prepare(
                        'INSERT INTO ap_unlimited (service_code, seats) VALUES (?, ?) ' .
                        'ON DUPLICATE KEY UPDATE seats = VALUES(seats)'
                    )->execute([$serviceId, $seats]);
                    addTransaction($loggedIn['username'], 'buy', -$price, "خرید اشتراک نامحدود {$seats} کاربره / {$months} ماه (کیف پول)");
                    $success = [
                        'type' => 'instant',
                        'subscription_url' => '',
                        'vpn_username' => $vpnName,
                        'title' => $service['title'],
                        'id' => $serviceId,
                    ];
                    $loggedIn = findUserByUsername($loggedIn['username']);
                    $balance = (int)($loggedIn['balance'] ?? 0);
                } catch (Throwable $ex) {
                    addBalance($loggedIn['username'], $price);
                    $error = 'خطا در ساخت سرویس نامحدود: ' . $ex->getMessage();
                }
            }
        }
    }
}



if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'buy') {
    webRequireCsrf();
    $gb = (int)($_POST['gb'] ?? 0);
    $months = (int)($_POST['months'] ?? 1);
    $allowedMonths = [1, 2, 3, 4, 6];

    if ($gb < $minGb || $gb > 2000) {
        $error = "حجم باید حداقل {$minGb} و حداکثر ۲۰۰۰ گیگ باشد.";
    } elseif (!in_array($months, $allowedMonths, true)) {
        $error = 'مدت نامعتبر است.';
    } else {
        $price = calcPrice($gb, $months, $loggedIn);
        $days = $months * 30;
        $bytes = $gb * 1024 * 1024 * 1024;
        $expireSec = $days * 86400;
        $user = findUserByUsername($loggedIn['username']);
        $balance = (int)($user['balance'] ?? 0);

        $walletUse = feature43('wallet_payment',$uid)?min($balance, $price):0;
        $toPay = $price - $walletUse;

        if ($toPay <= 0) {
            // پرداخت کامل از کیف پول → ساخت فوری
            if (!deductBalance($loggedIn['username'], $price)) {
                $error = 'خطا در کسر موجودی.';
            } else {
                try {
                    $pg = new PasarGuard($config);
                    $vpnName = generateUsername('s');
                    $created = $pg->createUser($vpnName, (int)$config['group_id'], $bytes, $expireSec, 'خرید ' . $loggedIn['username']);
                    $subUrl = $created['subscription_url'] ?? '';
                    $service = [
                        'id' => 'SV' . time() . random_int(10, 99),
                        'vpn_username' => $vpnName,
                        'subscription_url' => $subUrl,
                        'gb' => $gb,
                        'months' => $months,
                        'title' => "{$gb} گیگ / {$months} ماه",
                        'price' => $price,
                        'created_at' => date('Y-m-d H:i:s'),
                        'expire_at' => date('Y-m-d H:i:s', time() + $expireSec),
                    ];
                    addServiceToUser($loggedIn['username'], $service);
                    addTransaction($loggedIn['username'], 'buy', -$price, "خرید {$gb} گیگ / {$months} ماه (کیف پول)");
                    $success = [
                        'type' => 'instant',
                        'subscription_url' => $subUrl,
                        'vpn_username' => $vpnName,
                        'title' => $service['title'],
                        'id' => $service['id'],
                    ];
                    $loggedIn = findUserByUsername($loggedIn['username']);
                    $balance = (int)($loggedIn['balance'] ?? 0);
                } catch (Exception $ex) {
                    addBalance($loggedIn['username'], $price);
                    $error = 'خطا در ساخت کانفیگ: ' . $ex->getMessage();
                }
            }
        } else {
            // بخشی از کیف پول + پرداخت آنلاین مابه‌التفاوت
            try {
                if(!feature43('online_payment',$uid))throw new Exception('پرداخت آنلاین غیرفعال است.');
                $zibal = new Zibal($config);
                $hasZibal = $zibal->isConfigured();
                if (!$hasZibal) {
                    throw new Exception('هیچ درگاه آنلاینی پیکربندی نشده است.');
                }

                $contact = trim((string)($_POST['contact'] ?? ($loggedIn['mobile'] ?? $loggedIn['username'])));
                $gatewayName = 'درگاه';
                $note = 'در انتظار پرداخت ' . $gatewayName;
                if ($walletUse > 0) {
                    $note = 'WALLET:' . $walletUse . '|در انتظار پرداخت ' . $gatewayName;
                }
                $code = createPublicOrder([
                    'contact' => $contact,
                    'user_id' => (int)$loggedIn['id'],
                    'gb' => $gb,
                    'months' => $months,
                    'price' => $price,
                    'receipt_note' => $note,
                    'receipt_image' => '',
                ]);
                $callback = rtrim((string)($config['site_url'] ?? ''), '/') . '/payment_callback.php';
                $mobile = $loggedIn['mobile'] ?? $contact;

                    $req = $zibal->request(
                        $toPay,
                        $callback,
                        $code,
                        "خرید {$gb} گیگ / {$months} ماه - {$code}" . ($walletUse > 0 ? " (کیف:{$walletUse})" : ''),
                        $loggedIn['mobile'] ?? null
                    );
                    $zibal->redirectToGateway((int)$req['trackId']);
            } catch (Exception $ex) {
                $error = $ex->getMessage();
            }
        }
    }
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>خرید سرویس | AsamPing</title>
  <link rel="stylesheet" href="style.css">
  <style>
    body { font-size: 16px; }
    .brand img { height: 40px; }
    .page { max-width: 520px; margin: 28px auto 50px; padding: 0 14px; }
    .box {
      background: var(--panel);
      border: 2px solid var(--border-2);
      border-radius: 18px;
      padding: 24px;
      margin-bottom: 16px;
    }
    .box h1 { margin: 0 0 8px; font-size: 24px; font-weight: 800; }
    .box .sub { color: var(--muted); font-size: 15px; margin: 0 0 14px; line-height: 1.8; }
    label { display: block; font-size: 14px; color: var(--muted); margin: 12px 0 6px; font-weight: 600; }
    input, select, textarea {
      width: 100%; padding: 14px 14px; border-radius: 12px; border: 2px solid #2a4565;
      background: #0f1c2e; color: #f4f7fb; font-family: Vazirmatn; font-size: 16px;
    }
    .price-live {
      margin: 16px 0; padding: 16px; background: #0c1a14; border-radius: 12px;
      border: 2px solid #1a3a2a; text-align: center; font-size: 24px; font-weight: 800; color: #7dffa8;
    }
    .msg { padding: 16px; border-radius: 14px; margin-bottom: 14px; font-size: 15px; text-align: center; line-height: 1.8; }
    .msg.ok { background: #0f2a1f; border: 2px solid #2a6a4a; color: #b8f0d0; }
    .msg.err { background: #3a1a1a; border: 2px solid #7a3030; color: #ffb4b4; }
    .sub-link {
      direction: ltr; text-align: left; word-break: break-all; font-size: 13px;
      background: #0c1624; padding: 12px; border-radius: 10px; margin: 10px 0;
      border: 2px solid #1a2a3a;
    }
    .qr-wrap { text-align: center; margin: 14px 0; }
    .qr-wrap img { background: #fff; padding: 10px; border-radius: 10px; width: 180px; height: 180px; }
    .hint { font-size: 14px; color: var(--muted); margin-top: 10px; line-height: 1.7; }
    .hint.ok { color: #7dffa8; } .hint.warn { color: #ffd080; }
    .btn { font-size: 15px; padding: 12px 18px; }
    .action-btns { display: flex; flex-wrap: wrap; gap: 10px; justify-content: center; margin-top: 12px; }
    .action-btns .btn { flex: 1 1 auto; min-width: 140px; }
  </style>
<link rel="stylesheet" href="purple-global.css?v=7">
<link rel="stylesheet" href="purple-ui.css?v=7"><link rel="stylesheet" href="premium.css?v=7"><link rel="stylesheet" href="layout-v7.css?v=20261221"><link rel="stylesheet" href="design45.css?v=45">
</head>
<body class="ap-purchase">
  <header class="topbar">
    <a class="brand" href="index.php"><img src="<?= e(asset_url('assets/v3/mark.webp')) ?>" alt="AsamPing"></a>
    <div style="display:flex;gap:8px;align-items:center">
      <span style="color:var(--muted);font-size:14px"><?= e($loggedIn['username']) ?> · <?= number_format($balance) ?> ت</span>
      <a class="btn btn-outline" href="dashboard.php" style="padding:8px 14px;font-size:14px">پنل من</a>
    </div>
  </header>

  <div class="page">
    <?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>

    <?php if ($success && ($success['type'] ?? '') === 'instant'): ?>
      <div class="msg ok">
        <strong style="font-size:18px">✅ سرویس ساخته شد</strong><br>
        <?= e($success['title']) ?><br>
        <?php $appSid=$success['id']; $appUrl=$success['subscription_url'] ?? ''; $hideActivation=false; require __DIR__.'/app_card.php'; ?>
        <a class="btn btn-outline" href="dashboard.php?tab=services&sid=<?= e($success['id']) ?>">سرویس‌های من</a>
      </div>
    <?php endif; ?>

    <?php if (!$success): ?>
    <div class="checkout-layout"><aside class="checkout-aside"><span class="eyebrow">ASAMPING</span><h2>خرید سرویس</h2><p>حجم و مدت را انتخاب کنید؛ مبلغ بر اساس تعرفه حساب شما محاسبه می‌شود.</p><img src="hero-purple.webp" alt="AsamPing" loading="lazy"></aside><div class="box"><h1>خرید سرویس</h1>
      <p class="sub">
        <?php if ($isPriv): ?>
          حساب <strong style="color:#7dffa8">نماینده</strong> · هر گیگ <?= number_format($priceGb) ?> تومان
        <?php else: ?>
          هر گیگ <?= number_format($priceGb) ?> تومان
          · حداقل <?= $minGb ?> گیگ
          · هر ماه اضافه: +<?= number_format($monthExtra) ?> تومان
        <?php endif; ?>
      </p>
      <p class="sub">موجودی کیف پول: <strong style="color:#7dffa8"><?= number_format($balance) ?> تومان</strong>
        — <a href="dashboard.php?tab=wallet" style="color:#7dffa8">شارژ</a>
      </p>

      <form method="post" id="buyForm">
        <input type="hidden" name="action" value="buy"><input type="hidden" name="csrf" value="<?=e(webCsrf())?>">

        <label>حجم (گیگابایت)</label>
        <input type="number" name="gb" id="gbInput" min="<?= $minGb ?>" max="2000" value="<?= max($minGb, min(2000, (int)($_GET['gb'] ?? 30))) ?>" required>

        <label>مدت</label>
        <select name="months" id="monthsInput">
          <option value="1">۱ ماه</option>
          <option value="2">۲ ماه</option>
          <option value="3">۳ ماه</option>
          <option value="4">۴ ماه</option>
          <option value="6">۶ ماه</option>
        </select>

        <div class="price-live" id="priceLive">—</div>
        <p class="hint" id="payHint"></p>

        <div id="onlinePayBlock" style="display:none;margin-top:12px">
          <p class="hint ok" style="margin-bottom:8px;font-size:15px">با درگاه امن پرداخت کنید؛ پس از پرداخت موفق، کانفیگ فوری ساخته می‌شود.</p>
          <?php if ($_gwZibal): ?>
          <div class="gateway-pick" style="margin-top:10px">
            <label style="display:block;margin-bottom:8px;font-size:14px">انتخاب درگاه پرداخت</label>
            <div style="display:flex;flex-wrap:wrap;gap:10px">
              <?php if ($_gwZibal): ?>
              <label class="gw-opt" style="flex:1;min-width:120px;display:flex;align-items:center;gap:8px;padding:10px 12px;border:1px solid var(--border,#333);border-radius:10px;cursor:pointer">
                <input type="radio" name="pay_gateway" value="zibal" checked>
                <span>پرداخت با درگاه</span>
              </label>
              <?php endif; ?>
            </div>
          </div>
          <?php endif; ?>
        </div>

        <button class="btn btn-primary" type="submit" style="width:100%;margin-top:16px;font-size:16px;padding:14px" id="submitBtn">ثبت سفارش</button>
      </form>
    </div></div>

    <?php if ($unlimitedEnabled && !empty($unlimitedPlans)): ?>
      <div class="box" id="unlimited" style="margin-top:18px;border-color:rgba(192,38,255,.55)">
        <h2 style="margin:0 0 8px;font-size:20px">اشتراک‌های نامحدود (مخصوص اپلیکیشن)</h2>
        <p class="sub" style="margin-bottom:14px">این پلن‌ها با محدودیت دقیق تعداد دستگاه فعال می‌شوند و لینک سابسکرایب ندارند.</p>
        <div style="display:grid;gap:10px">
          <?php foreach ($unlimitedPlans as $ulPlan): ?>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:14px;border-radius:14px;border:1px solid rgba(147,51,234,.45);background:rgba(147,51,234,.1)">
              <div>
                <strong style="font-size:15px"><?=(int)$ulPlan['seats']?> کاربر · <?=(int)$ulPlan['months']?> ماه</strong>
                <div style="color:#7dffa8;font-weight:800;font-size:14px;margin-top:4px"><?=number_format((int)$ulPlan['price'])?> تومان</div>
              </div>
              <form method="post" style="margin:0">
                <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
                <input type="hidden" name="action" value="buy_unlimited">
                <input type="hidden" name="plan_id" value="<?=(int)$ulPlan['id']?>">
                <button class="btn btn-primary" type="submit" style="padding:10px 16px;font-size:14px">خرید از کیف پول</button>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
    <?php else: ?>
    <div style="text-align:center;margin-top:12px">
      <a class="btn btn-outline" href="index.php">بازگشت</a>
      <a class="btn btn-primary" href="dashboard.php?tab=support" style="margin-right:8px">پشتیبانی</a>
    </div>
    <?php endif; ?>
  </div>
  <script>
    const priceGb = <?= (int)$priceGb ?>;
    const monthExtra = <?= $isPriv ? 0 : (int)$monthExtra ?>;
    const balance = <?= (int)$balance ?>;
    const gi = document.getElementById('gbInput');
    const mi = document.getElementById('monthsInput');
    const pl = document.getElementById('priceLive');
    const hint = document.getElementById('payHint');
    const onlinePayBlock = document.getElementById('onlinePayBlock');
    const submitBtn = document.getElementById('submitBtn');

    function calc() {
      const g = parseInt(gi.value) || 0;
      const m = parseInt(mi.value) || 1;
      let total = g * priceGb;
      if (m > 1 && monthExtra > 0) total += (m - 1) * monthExtra;
      pl.textContent = total.toLocaleString('en-US') + ' تومان';

      const walletUse = Math.min(balance, total);
      const toPay = total - walletUse;

      if (toPay <= 0) {
        hint.textContent = 'موجودی کافی است — از کیف پول کسر می‌شود و کانفیگ فوری ساخته می‌شود.';
        hint.className = 'hint ok';
        onlinePayBlock.style.display = 'none';
        submitBtn.textContent = 'خرید از کیف پول';
      } else if (walletUse > 0) {
        hint.innerHTML = 'از کیف پول <strong>' + walletUse.toLocaleString('en-US') + '</strong> تومان کسر می‌شود و فقط <strong>' + toPay.toLocaleString('en-US') + '</strong> تومان از درگاه پرداخت می‌کنید.';
        hint.className = 'hint ok';
        onlinePayBlock.style.display = 'block';
        submitBtn.textContent = 'پرداخت ' + toPay.toLocaleString('en-US') + ' تومان';
      } else {
        hint.textContent = 'موجودی کافی نیست — مبلغ کامل از درگاه پرداخت می‌شود.';
        hint.className = 'hint warn';
        onlinePayBlock.style.display = 'block';
        submitBtn.textContent = 'پرداخت آنلاین';
      }
    }
    if (gi && mi && pl && hint && onlinePayBlock && submitBtn) {
      gi.addEventListener('input', calc);
      mi.addEventListener('change', calc);
      calc();
    }
  </script>

<?php require __DIR__ . '/ui-footer.php'; ?>
<script src="qr-local.js?v=6" defer></script><script src="delivery.js?v=6" defer></script><script src="purple-ui.js?v=7" defer></script></body>
</html>
