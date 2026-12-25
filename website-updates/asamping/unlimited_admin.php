<?php
declare(strict_types=1);

require_once __DIR__ . '/web_security.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/unlimited_lib.php';

webSessionStart();
if (!isAdmin()) {
    header('Location: amir.php');
    exit;
}
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$msg = '';
$msgType = 'ok';
$search = trim((string)($_GET['q'] ?? ''));

function ulSetFeature(string $feature, int $enabled): void {
    db()->prepare(
        'INSERT INTO ap_features (feature, enabled) VALUES (?, ?) ' .
        'ON DUPLICATE KEY UPDATE enabled = VALUES(enabled)'
    )->execute([$feature, $enabled ? 1 : 0]);
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        webRequireCsrf();

        if (isset($_POST['save_flags'])) {
            ulSetFeature('unlimited', isset($_POST['unlimited']) ? 1 : 0);
            ulSetFeature('device_remove', isset($_POST['device_remove']) ? 1 : 0);
            $msg = 'تنظیمات عمومی با موفقیت ذخیره شد.';
        } elseif (isset($_POST['assign_seats'])) {
            $serviceCode = trim((string)($_POST['service_code'] ?? ''));
            $seats = (int)($_POST['seats'] ?? 1);
            if ($serviceCode === '' || strlen($serviceCode) > 100 || preg_match('/[\x00-\x20]/', $serviceCode)) {
                throw new RuntimeException('کد سرویس معتبر نیست.');
            }
            if ($seats < 1 || $seats > 100) {
                throw new RuntimeException('تعداد کاربران باید بین ۱ تا ۱۰۰ باشد.');
            }
            $chk = db()->prepare('SELECT id FROM services WHERE service_code = ? LIMIT 1');
            $chk->execute([$serviceCode]);
            if (!$chk->fetchColumn()) {
                throw new RuntimeException('سرویسی با این کد پیدا نشد.');
            }
            db()->prepare(
                'INSERT INTO ap_unlimited (service_code, seats) VALUES (?, ?) ' .
                'ON DUPLICATE KEY UPDATE seats = VALUES(seats)'
            )->execute([$serviceCode, $seats]);
            $msg = 'سرویس به پلن نامحدود با محدودیت دقیق ' . $seats . ' کاربر فعال شد (بدون لینک سابسکرایب).';
        } elseif (isset($_POST['remove_limit']) || isset($_POST['reset_seats'])) {
            $serviceCode = trim((string)($_POST['remove_limit'] ?? $_POST['reset_seats'] ?? ''));
            if ($serviceCode !== '') {
                db()->prepare('DELETE FROM ap_unlimited WHERE service_code = ?')->execute([$serviceCode]);
                $msg = 'محدودیت دستگاه این سرویس حذف شد و به حالت عادی (بدون محدودیت و با لینک سابسکرایب) برگشت.';
            }
        } elseif (isset($_POST['toggle_unlimited_sales'])) {
            $newState = (int)($_POST['unlimited_sales_state'] ?? 0) === 1 ? 1 : 0;
            ulSetFeature('unlimited', $newState);
            $msg = $newState === 1
                ? 'فروش اشتراک نامحدود در سایت و صفحه خرید فعال شد.'
                : 'فروش اشتراک نامحدود به‌طور کامل از سایت و صفحه خرید غیرفعال و مخفی شد.';
        } elseif (isset($_POST['revoke_all_devices'])) {
            $serviceCode = trim((string)($_POST['revoke_all_devices'] ?? ''));
            $svc = db()->prepare('SELECT id FROM services WHERE service_code = ? LIMIT 1');
            $svc->execute([$serviceCode]);
            $sid = (int)$svc->fetchColumn();
            if ($sid > 0) {
                $upd = db()->prepare('UPDATE ap_purchase_devices SET revoked_at = NOW() WHERE service_id = ? AND revoked_at IS NULL');
                $upd->execute([$sid]);
                $msg = 'تعداد ' . (int)$upd->rowCount() . ' دستگاه فعال از این سرویس حذف شد.';
            } else {
                $msgType = 'err';
                $msg = 'سرویس مورد نظر یافت نشد.';
            }
        } elseif (isset($_POST['save_plan'])) {
            $n = (int)($_POST['plan_seats'] ?? 0);
            $m = (int)($_POST['plan_months'] ?? 0);
            $p = (int)($_POST['plan_price'] ?? 0);
            $en = isset($_POST['plan_enabled']) ? 1 : 0;
            if ($n < 1 || $n > 100 || $m < 1 || $m > 24 || $p < 1) {
                throw new RuntimeException('مقادیر تعرفه معتبر نیستند.');
            }
            db()->prepare(
                'INSERT INTO ap_unlimited_plans (seats, months, price, enabled) VALUES (?, ?, ?, ?) ' .
                'ON DUPLICATE KEY UPDATE price = VALUES(price), enabled = VALUES(enabled)'
            )->execute([$n, $m, $p, $en]);
            $msg = 'تعرفه پلن چندکاربره ذخیره شد.';
        } elseif (isset($_POST['delete_plan'])) {
            $pid = (int)($_POST['delete_plan'] ?? 0);
            if ($pid > 0) {
                db()->prepare('DELETE FROM ap_unlimited_plans WHERE id = ?')->execute([$pid]);
                $msg = 'تعرفه حذف شد.';
            }
        }
    }
} catch (RuntimeException $re) {
    $msgType = 'err';
    $msg = $re->getMessage();
} catch (Throwable $e) {
    $msgType = 'err';
    $msg = 'ابتدا فایل upgrade_mobile_fix.sql را در دیتابیس اجرا کنید.';
}

$unlimitedOn = false;
$deviceRemoveOn = false;
$serviceChoices = [];
$assignedRows = [];
$plans = [];
$totalMulti = 0;

try {
    $unlimitedOn = ulEnabled('unlimited');
    $deviceRemoveOn = ulEnabled('device_remove');

    $totalMulti = (int)db()->query('SELECT COUNT(*) FROM ap_unlimited WHERE seats >= 1')->fetchColumn();

    if ($search !== '') {
        $like = '%' . $search . '%';
        try {
            $st = db()->prepare(
                'SELECT s.service_code, s.vpn_username, u.username, u.mobile, COALESCE(ul.seats, 0) AS seats, ' .
                '(SELECT COUNT(*) FROM ap_purchase_devices d WHERE d.service_id = s.id AND d.revoked_at IS NULL AND d.expires_at > NOW()) AS active_devices ' .
                'FROM services s ' .
                'JOIN users u ON u.id = s.user_id ' .
                'LEFT JOIN ap_unlimited ul ON ul.service_code = s.service_code ' .
                'WHERE u.username LIKE ? OR u.mobile LIKE ? OR s.service_code LIKE ? OR s.vpn_username LIKE ? ' .
                'ORDER BY s.id DESC LIMIT 120'
            );
            $st->execute([$like, $like, $like, $like]);
            $serviceChoices = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $ignored) {
            $st = db()->prepare(
                'SELECT s.service_code, u.username, COALESCE(ul.seats, 0) AS seats, ' .
                '(SELECT COUNT(*) FROM ap_purchase_devices d WHERE d.service_id = s.id AND d.revoked_at IS NULL AND d.expires_at > NOW()) AS active_devices ' .
                'FROM services s ' .
                'JOIN users u ON u.id = s.user_id ' .
                'LEFT JOIN ap_unlimited ul ON ul.service_code = s.service_code ' .
                'WHERE u.username LIKE ? OR s.service_code LIKE ? ' .
                'ORDER BY s.id DESC LIMIT 120'
            );
            $st->execute([$like, $like]);
            $serviceChoices = $st->fetchAll(PDO::FETCH_ASSOC);
        }
    } else {
        $st = db()->query(
            'SELECT s.service_code, u.username, COALESCE(ul.seats, 0) AS seats, ' .
            '(SELECT COUNT(*) FROM ap_purchase_devices d WHERE d.service_id = s.id AND d.revoked_at IS NULL AND d.expires_at > NOW()) AS active_devices ' .
            'FROM services s ' .
            'JOIN users u ON u.id = s.user_id ' .
            'LEFT JOIN ap_unlimited ul ON ul.service_code = s.service_code ' .
            'ORDER BY s.id DESC LIMIT 100'
        );
        $serviceChoices = $st->fetchAll(PDO::FETCH_ASSOC);
    }

    $assignedRows = db()->query(
        'SELECT ul.service_code, ul.seats, u.username, ' .
        'COALESCE((SELECT COUNT(*) FROM ap_purchase_devices d WHERE d.service_id = s.id AND d.revoked_at IS NULL AND d.expires_at > NOW()), 0) AS active_devices ' .
        'FROM ap_unlimited ul ' .
        'LEFT JOIN services s ON s.service_code = ul.service_code ' .
        'LEFT JOIN users u ON u.id = s.user_id ' .
        'ORDER BY ul.seats DESC, ul.service_code ASC'
    )->fetchAll(PDO::FETCH_ASSOC);

    $plans = db()->query('SELECT id, seats, months, price, enabled FROM ap_unlimited_plans ORDER BY seats, months')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $msgType = 'err';
    $msg = 'جداول چندکاربره یافت نشدند. لطفاً ابتدا upgrade_mobile_fix.sql را اجرا کنید.';
}
?>
<!doctype html>
<html dir="rtl" lang="fa">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>مدیریت کانفیگ چندکاربره و نامحدود · آسام پینگ</title>
<style>
  :root{
    --bg:#080619;--card:#17112F;--primary:#9333EA;--neon:#C026FF;--bright:#D946EF;
    --text:#F6F4FF;--muted:#B3B4CF;--gold:#FFD54A;--ok:#34D399;--cyan:#22D3EE;--err:#FB7185;
  }
  *{box-sizing:border-box}
  body{
    margin:0;min-height:100vh;background:radial-gradient(circle at 50% 0%,#26114d 0%,var(--bg) 55%);
    color:var(--text);font-family:Vazirmatn,Tahoma,system-ui,sans-serif;line-height:1.7;padding:20px 14px 56px;
  }
  .wrap{max-width:960px;margin:0 auto}
  header{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:20px}
  .brand{display:flex;align-items:center;gap:10px;font-weight:800;font-size:18px}
  .mark{
    width:36px;height:36px;border-radius:11px;display:grid;place-items:center;
    background:linear-gradient(135deg,#7C3AED,var(--neon),var(--bright));font-weight:900;
  }
  .nav{display:flex;gap:8px;flex-wrap:wrap}
  .nav a{
    text-decoration:none;color:var(--muted);font-size:12.5px;padding:7px 11px;border-radius:10px;
    border:1px solid rgba(147,51,234,.35);background:rgba(23,17,47,.7);
  }
  .nav a:hover{color:var(--text);border-color:var(--neon)}
  .kpi-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:16px}
  .kpi{background:rgba(23,17,47,.9);border:1px solid rgba(147,51,234,.4);border-radius:16px;padding:16px}
  .kpi small{color:var(--muted);font-size:12px;display:block}
  .kpi strong{font-size:22px;color:var(--text);margin-top:4px;display:block}
  .card{
    background:rgba(23,17,47,.9);border:1px solid rgba(147,51,234,.45);border-radius:20px;
    padding:20px;margin-bottom:16px;box-shadow:0 12px 30px rgba(0,0,0,.4);
  }
  h1{font-size:22px;margin:0 0 6px}
  h2{font-size:16.5px;margin:0 0 12px}
  p.sub{color:var(--muted);font-size:13px;margin:0 0 14px}
  .alert{padding:11px 14px;border-radius:12px;margin-bottom:14px;font-size:13px}
  .alert-ok{background:rgba(52,211,153,.14);border:1px solid var(--ok);color:var(--ok)}
  .alert-err{background:rgba(251,113,133,.14);border:1px solid var(--err);color:var(--err)}
  label{display:block;font-size:13px;color:var(--muted);margin-bottom:10px}
  label.check{display:flex;align-items:center;gap:10px;color:var(--text);cursor:pointer;margin-bottom:10px}
  input[type=text],input[type=number],input[type=search],select{
    width:100%;margin-top:5px;padding:10px 12px;border-radius:12px;color:var(--text);
    background:#0c0820;border:1px solid rgba(147,51,234,.45);font-family:inherit;font-size:14px;
  }
  .grid-2{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}
  .grid-3{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px}
  .row-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
  button{
    padding:9px 15px;border:none;border-radius:11px;cursor:pointer;font-family:inherit;
    font-weight:700;font-size:13px;color:#fff;
    background:linear-gradient(90deg,#7C3AED,var(--neon));
  }
  button.secondary{background:rgba(147,51,234,.2);border:1px solid rgba(147,51,234,.5)}
  button.warn{background:rgba(255,213,74,.14);border:1px solid var(--gold);color:var(--gold)}
  button.danger{background:rgba(251,113,133,.16);border:1px solid var(--err);color:var(--err)}
  .preset{
    padding:6px 12px;font-size:12px;border-radius:9px;background:rgba(34,211,238,.12);
    border:1px solid rgba(34,211,238,.45);color:var(--cyan);cursor:pointer;font-family:inherit;font-weight:700;
  }
  .item{
    display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px 0;
    border-bottom:1px solid rgba(255,255,255,.08);flex-wrap:wrap;
  }
  .item:last-child{border-bottom:none}
  .badge{
    display:inline-block;font-size:11.5px;padding:2px 9px;border-radius:8px;margin-left:6px;margin-top:4px;
    background:rgba(147,51,234,.22);color:var(--text);direction:ltr;
  }
  .badge.full{background:rgba(251,113,133,.2);color:var(--err);border:1px solid rgba(251,113,133,.4)}
  .badge.ok{background:rgba(52,211,153,.16);color:var(--ok);border:1px solid rgba(52,211,153,.35)}
  .inline-num{width:76px!important;margin:0!important;padding:7px 9px!important;text-align:center}
</style>
</head>
<body>
<div class="wrap">
  <header>
    <div class="brand"><div class="mark">A</div><span>مدیریت کانفیگ چندکاربره</span></div>
    <nav class="nav">
      <a href="admin.php">پنل مدیریت جدید</a>
      <a href="free_admin.php">بخش رایگان</a>
      <a href="app_admin.php">مدیریت اپ</a>
      <a href="feature_admin.php">امکانات</a>
      <a href="messages47.php">پیام‌ها</a>
      <a href="amir.php">پنل اصلی ←</a>
    </nav>
  </header>

  <h1>مدیریت اشتراک‌های نامحدود</h1>
  <p class="sub">سرویس‌های عادی هیچ محدودیت دستگاهی ندارند و لینک سابسکرایب دارند. فقط پلن‌های نامحدودی که اینجا ثبت یا از بخش نامحدود خریداری شوند، دقیقاً محدودیت تعداد کاربر مشخص‌شده (مثلاً ۱ یا ۲ کاربر) را دارند و هیچ لینک سابسکرایبی نمایش نمی‌دهند.</p>

  <?php if ($msg !== ''): ?>
    <div class="alert <?= $msgType === 'err' ? 'alert-err' : 'alert-ok' ?>"><?=e($msg)?></div>
  <?php endif ?>

  <section class="card" style="border-color:<?=$unlimitedOn ? 'rgba(52,211,153,.55)' : 'rgba(251,113,133,.55)'?>">
    <div class="row-actions" style="justify-content:space-between">
      <div>
        <h2 style="margin-bottom:4px">نمایش و فروش اشتراک نامحدود در سایت: <span style="color:<?=$unlimitedOn ? 'var(--ok)' : 'var(--err)'?>"><?=$unlimitedOn ? 'فعال' : 'غیرفعال (مخفی از سایت)'?></span></h2>
        <p class="sub" style="margin:0">با غیرفعال کردن این گزینه، بخش خرید و نمایش پلن‌های نامحدود به‌طور کامل از صفحه اصلی و صفحه خرید برداشته می‌شود.</p>
      </div>
      <form method="post">
        <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
        <input type="hidden" name="unlimited_sales_state" value="<?=$unlimitedOn ? 0 : 1?>">
        <button type="submit" name="toggle_unlimited_sales" value="1" class="<?=$unlimitedOn ? 'danger' : ''?>"><?=$unlimitedOn ? 'غیرفعال کردن فروش نامحدود' : 'فعال کردن فروش نامحدود'?></button>
      </form>
    </div>
  </section>

  <section class="kpi-grid">
    <div class="kpi"><small>سرویس‌های نامحدود دارای محدودیت</small><strong style="color:var(--gold)"><?=$totalMulti?></strong></div>
    <div class="kpi"><small>فروش پلن نامحدود در سایت</small><strong style="color:<?=$unlimitedOn ? 'var(--ok)' : 'var(--err)'?>"><?=$unlimitedOn ? 'فعال' : 'غیرفعال'?></strong></div>
    <div class="kpi"><small>حذف دستگاه توسط کاربر</small><strong style="color:<?=$deviceRemoveOn ? 'var(--cyan)' : 'var(--err)'?>"><?=$deviceRemoveOn ? 'مجاز' : 'محدود'?></strong></div>
  </section>

  <section class="card">
    <h2>تنظیم سریع ظرفیت برای یک کاربر / سرویس</h2>
    <form method="get" class="row-actions" style="margin-bottom:14px">
      <input type="search" name="q" value="<?=e($search)?>" placeholder="جستجو با شماره تماس، نام کاربری، نام کانفیگ یا شناسه..." style="flex:1;margin:0">
      <button type="submit" class="secondary">جستجو</button>
      <?php if ($search !== ''): ?><a href="unlimited_admin.php" style="color:var(--muted);font-size:13px">همه</a><?php endif ?>
    </form>

    <form method="post" autocomplete="off">
      <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
      <div class="grid-2">
        <label>انتخاب سرویس کاربر
          <select name="service_code" required>
            <option value="">— یک سرویس انتخاب کنید —</option>
            <?php foreach ($serviceChoices as $sc): ?>
              <option value="<?=e((string)$sc['service_code'])?>">
                <?=e((string)$sc['username'])?> · <?=e((string)$sc['service_code'])?> (<?=(int)$sc['seats'] > 0 ? ((int)$sc['active_devices'] . '/' . (int)$sc['seats'] . ' کاربر - نامحدود') : 'عادی / بدون محدودیت'?>)
              </option>
            <?php endforeach ?>
          </select>
        </label>
        <label>تعداد کاربران مجاز (۱ تا ۱۰۰)
          <input type="number" id="seatsInput" name="seats" min="1" max="100" value="2" required>
        </label>
      </div>
      <div class="row-actions" style="margin-top:8px;justify-content:space-between">
        <div class="row-actions">
          <span style="font-size:12px;color:var(--muted)">انتخاب سریع:</span>
          <?php foreach ([1, 2, 3, 4, 5, 10] as $preset): ?>
            <button type="button" class="preset" onclick="document.getElementById('seatsInput').value=<?=$preset?>"><?=$preset?> کاربر</button>
          <?php endforeach ?>
        </div>
        <button type="submit" name="assign_seats" value="1">ذخیره ظرفیت کاربر</button>
      </div>
    </form>
  </section>

  <section class="card">
    <h2>سرویس‌های نامحدود ثبت‌شده (<?=count($assignedRows)?>)</h2>
    <?php if (!$assignedRows): ?>
      <p class="sub">هنوز هیچ سرویس نامحدودی ثبت نشده است. سرویس‌های عادی هیچ محدودیت دستگاهی ندارند.</p>
    <?php else: ?>
      <?php foreach ($assignedRows as $row):
        $active = (int)$row['active_devices'];
        $cap = max(1, (int)$row['seats']);
        $isFull = $active >= $cap;
      ?>
        <div class="item">
          <div>
            <div><strong><bdi><?=e((string)($row['username'] ?? 'کاربر'))?></bdi></strong> · <bdi><?=e((string)$row['service_code'])?></bdi></div>
            <div>
              <span class="badge <?=$isFull ? 'full' : 'ok'?>"><?=$active?> / <?=$cap?> دستگاه فعال</span>
              <span class="badge">بدون لینک سابسکرایب</span>
              <?php if ($isFull): ?><span class="badge full">ظرفیت پر</span><?php endif ?>
            </div>
          </div>
          <div class="row-actions">
            <form method="post" class="row-actions">
              <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
              <input type="hidden" name="service_code" value="<?=e((string)$row['service_code'])?>">
              <input class="inline-num" type="number" name="seats" min="1" max="100" value="<?=$cap?>">
              <button type="submit" name="assign_seats" value="1" class="secondary">تغییر</button>
            </form>
            <form method="post" onsubmit="return confirm('همه دستگاه‌های فعال این سرویس حذف شوند؟');">
              <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
              <button type="submit" name="revoke_all_devices" value="<?=e((string)$row['service_code'])?>" class="warn">آزادسازی دستگاه‌ها</button>
            </form>
            <form method="post" onsubmit="return confirm('محدودیت این سرویس حذف شود و به حالت عادی برگردد؟');">
              <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
              <button type="submit" name="remove_limit" value="<?=e((string)$row['service_code'])?>" class="danger">حذف محدودیت</button>
            </form>
          </div>
        </div>
      <?php endforeach ?>
    <?php endif ?>
  </section>

  <section class="card">
    <h2>تنظیمات کلیدی سیستم</h2>
    <form method="post">
      <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
      <label class="check">
        <input type="checkbox" name="unlimited" <?=$unlimitedOn ? 'checked' : ''?>>
        <span>فعال بودن سیستم کانفیگ نامحدود / چندکاربره</span>
      </label>
      <label class="check">
        <input type="checkbox" name="device_remove" <?=$deviceRemoveOn ? 'checked' : ''?>>
        <span>اجازه به کاربر برای حذف دستگاه قبلی از داخل اپلیکیشن و سایت (برای آزاد کردن ظرفیت)</span>
      </label>
      <button type="submit" name="save_flags" value="1">ذخیره تنظیمات</button>
    </form>
  </section>

  <section class="card">
    <h2>تعرفه‌های پلن چندکاربره (اختیاری)</h2>
    <form method="post" style="margin-bottom:14px">
      <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
      <div class="grid-3">
        <label>تعداد کاربر
          <input type="number" name="plan_seats" min="1" max="100" value="2" required>
        </label>
        <label>مدت (ماه)
          <input type="number" name="plan_months" min="1" max="24" value="1" required>
        </label>
        <label>قیمت (تومان)
          <input type="number" name="plan_price" min="1" required placeholder="250000">
        </label>
      </div>
      <label class="check"><input type="checkbox" name="plan_enabled" checked><span>نمایش / فعال بودن تعرفه</span></label>
      <button type="submit" name="save_plan" value="1">ذخیره تعرفه</button>
    </form>
    <?php foreach ($plans as $pl): ?>
      <div class="item">
        <div>
          <strong><?=(int)$pl['seats']?> کاربر · <?=(int)$pl['months']?> ماه</strong>
          <span class="badge"><?=number_format((int)$pl['price'])?> تومان</span>
          <span class="badge <?=!empty($pl['enabled']) ? 'ok' : 'full'?>"><?=!empty($pl['enabled']) ? 'فعال' : 'غیرفعال'?></span>
        </div>
        <form method="post" onsubmit="return confirm('این تعرفه حذف شود؟');">
          <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
          <button type="submit" name="delete_plan" value="<?=(int)$pl['id']?>" class="danger">حذف</button>
        </form>
      </div>
    <?php endforeach ?>
  </section>
</div>
</body>
</html>
