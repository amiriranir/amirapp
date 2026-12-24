<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/web_security.php';
require_once __DIR__ . '/feature43.php';
require_once __DIR__ . '/unlimited_lib.php';

webSessionStart();
$user = requireLogin();
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$uid = (int)$user['id'];
$code = '';
$codeExpiresAt = 0;
$error = '';
$success = '';
$sid = trim((string)($_GET['sid'] ?? ''));

$allServices = getUserServices($user['username']);
if ($sid === '' && count($allServices) === 1) {
    $sid = (string)$allServices[0]['id'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    webRequireCsrf();
    $postAction = (string)($_POST['action'] ?? 'generate');
    $sid = trim((string)($_POST['sid'] ?? $sid));

    if ($postAction === 'revoke_device') {
        $targetDeviceId = (int)($_POST['device_id'] ?? 0);
        if (!feature43('device_remove', $uid)) {
            http_response_code(403);
            $error = 'حذف دستگاه از سمت کاربر در حال حاضر توسط مدیریت غیرفعال است.';
        } elseif ($targetDeviceId <= 0 || $sid === '') {
            $error = 'اطلاعات دستگاه نامعتبر است.';
        } else {
            try {
                $pdo = db();
                $upd = $pdo->prepare(
                    'UPDATE ap_purchase_devices d ' .
                    'INNER JOIN services s ON s.id = d.service_id AND s.user_id = d.user_id ' .
                    'SET d.revoked_at = NOW() ' .
                    'WHERE d.id = ? AND d.user_id = ? AND s.service_code = ? AND d.revoked_at IS NULL'
                );
                $upd->execute([$targetDeviceId, $uid, $sid]);
                if ($upd->rowCount() > 0) {
                    $success = 'دسترسی دستگاه انتخاب‌شده لغو شد و یک ظرفیت آزاد گردید.';
                } else {
                    $error = 'دستگاه موردنظر یافت نشد یا قبلاً لغو شده است.';
                }
            } catch (Throwable $e) {
                error_log('AsamPing mobile.php revoke error: ' . get_class($e));
                $error = 'لغو دسترسی دستگاه انجام نشد. لطفاً دوباره تلاش کنید.';
            }
        }
    } elseif ($postAction === 'generate') {
        if (!feature43('app_activation', $uid)) {
            http_response_code(403);
            $error = 'قابلیت فعال‌سازی اپلیکیشن در حال حاضر توسط مدیریت غیرفعال است.';
        } elseif (!webRateLimit('mobile_code_gen', 10, 300)) {
            http_response_code(429);
            $error = 'تعداد درخواست صدور کد بیش از حد مجاز است. چند دقیقه دیگر تلاش کنید.';
        } else {
            try {
                $pdo = db();
                $pdo->beginTransaction();

                $st = $pdo->prepare('SELECT id, service_code FROM services WHERE service_code = ? AND user_id = ? FOR UPDATE');
                $st->execute([$sid, $uid]);
                $svcRow = $st->fetch(PDO::FETCH_ASSOC);
                if (!$svcRow) {
                    throw new RuntimeException('service_not_owned');
                }
                $serviceId = (int)$svcRow['id'];

                // Generate exact 16 uppercase hex characters matching Android regex [A-F0-9]{16}
                $raw = strtoupper(bin2hex(random_bytes(8)));
                $ttlMinutes = 30;
                $pdo->prepare('DELETE FROM ap_purchase_codes WHERE service_id = ?')->execute([$serviceId]);
                $pdo->prepare(
                    'INSERT INTO ap_purchase_codes (service_id, user_id, code_hash, expires_at, created_at) ' .
                    'VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . $ttlMinutes . ' MINUTE), NOW())'
                )->execute([$serviceId, $uid, hash('sha256', $raw)]);

                $pdo->commit();
                $code = $raw;
                $codeExpiresAt = time() + ($ttlMinutes * 60);
            } catch (Throwable $e) {
                if (isset($pdo) && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('AsamPing mobile.php error: ' . get_class($e));
                $error = 'ساخت کد فعال‌سازی انجام نشد. مالکیت سرویس و نصب بودن جداول دیتابیس را بررسی کنید.';
            }
        }
    }
}

$selectedItem = null;
foreach ($allServices as $it) {
    if ((string)$it['id'] === $sid) {
        $selectedItem = $it;
        break;
    }
}

$activeDeviceCount = 0;
$deviceCapacity = 1;
$devicesList = [];
$canRemoveDevice = feature43('device_remove', $uid);
if ($selectedItem) {
    try {
        $stSvc = db()->prepare('SELECT id FROM services WHERE service_code = ? AND user_id = ? LIMIT 1');
        $stSvc->execute([$sid, $uid]);
        $dbSvcId = (int)$stSvc->fetchColumn();
        if ($dbSvcId > 0) {
            $deviceCapacity = ulCapacity($sid);
            try {
                $stDev = db()->prepare(
                    'SELECT id, device_name, device_os, app_version, last_seen_at, expires_at FROM ap_purchase_devices ' .
                    'WHERE service_id = ? AND user_id = ? AND revoked_at IS NULL AND expires_at > NOW() ' .
                    'ORDER BY id DESC'
                );
                $stDev->execute([$dbSvcId, $uid]);
                $devicesList = $stDev->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $ignored) {
                $stDev = db()->prepare(
                    'SELECT id, device_name, last_seen_at, expires_at FROM ap_purchase_devices ' .
                    'WHERE service_id = ? AND user_id = ? AND revoked_at IS NULL AND expires_at > NOW() ' .
                    'ORDER BY id DESC'
                );
                $stDev->execute([$dbSvcId, $uid]);
                $devicesList = $stDev->fetchAll(PDO::FETCH_ASSOC);
            }
            $activeDeviceCount = count($devicesList);
        }
    } catch (Throwable $ignored) {}
}

$hasDeviceLimit = $deviceCapacity > 0;
$capacityPercent = $hasDeviceLimit ? min(100, (int)round(($activeDeviceCount / max(1, $deviceCapacity)) * 100)) : 0;
$isCapacityFull = $hasDeviceLimit && $activeDeviceCount >= $deviceCapacity;
$formattedCode = $code !== '' ? implode('-', str_split($code, 4)) : '';
$deepLink = $code !== '' ? ('asamping://activate?code=' . rawurlencode($code)) : '';
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>فعال‌سازی اپلیکیشن AsamPing</title>
<style>
  :root{
    --bg:#080619;--bg2:#100B24;--card:#17112F;--primary:#9333EA;--neon:#C026FF;
    --bright:#D946EF;--text:#F6F4FF;--muted:#B3B4CF;--gold:#FFD54A;--ok:#34D399;--cyan:#22D3EE;--err:#FB7185;
  }
  *{box-sizing:border-box}
  body{
    margin:0;min-height:100vh;background:radial-gradient(circle at 50% 0%,#26114d 0%,var(--bg) 55%);
    color:var(--text);font-family:Vazirmatn,Tahoma,system-ui,sans-serif;line-height:1.7;padding:20px 14px 48px;
  }
  .wrap{max-width:580px;margin:0 auto}
  header{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:20px;flex-wrap:wrap}
  .brand{display:flex;align-items:center;gap:10px;font-weight:800;font-size:18px;letter-spacing:.4px}
  .brand-mark{
    width:38px;height:38px;border-radius:12px;display:grid;place-items:center;
    background:linear-gradient(135deg,#7C3AED,var(--neon),var(--bright));color:#fff;font-weight:900;
    box-shadow:0 0 18px rgba(192,38,255,.55);
  }
  .nav-links{display:flex;gap:8px;flex-wrap:wrap}
  a.nav-link{
    color:var(--muted);text-decoration:none;font-size:12.5px;padding:7px 11px;
    border:1px solid rgba(147,51,234,.35);border-radius:11px;background:rgba(23,17,47,.6);
  }
  a.nav-link:hover{color:var(--text);border-color:var(--neon)}
  .card{
    background:rgba(23,17,47,.9);border:1px solid rgba(147,51,234,.45);border-radius:20px;
    padding:20px;margin-bottom:16px;box-shadow:0 12px 32px rgba(0,0,0,.45);backdrop-filter:blur(12px);
  }
  .card-vip{
    background:linear-gradient(135deg,#2e1065,#4c1d95 55%,#7e22ce);
    border-color:rgba(255,213,74,.55);box-shadow:0 14px 36px rgba(192,38,255,.35);
  }
  h1{font-size:21px;margin:0 0 6px}
  h2{font-size:16px;margin:0 0 10px}
  p{margin:0 0 10px;color:var(--muted);font-size:13.5px}
  .btn{
    display:inline-flex;align-items:center;justify-content:center;gap:8px;width:100%;
    padding:13px 18px;border:none;border-radius:14px;cursor:pointer;text-decoration:none;
    font-family:inherit;font-weight:700;font-size:15px;color:#fff;
    background:linear-gradient(90deg,#7C3AED,var(--neon),var(--bright));
    box-shadow:0 8px 24px rgba(192,38,255,.45);
  }
  .btn-secondary{
    background:rgba(147,51,234,.18);border:1px solid rgba(147,51,234,.55);box-shadow:none;color:var(--text);margin-top:10px;
  }
  .btn-cyan{
    background:rgba(34,211,238,.16);border:1px solid rgba(34,211,238,.55);box-shadow:none;color:var(--cyan);margin-top:10px;
  }
  .btn-danger-sm{
    border:1px solid rgba(251,113,133,.55);background:rgba(251,113,133,.14);color:var(--err);
    padding:6px 12px;border-radius:10px;cursor:pointer;font-family:inherit;font-size:12px;font-weight:700;
    min-height:36px;
  }
  .code-box{
    direction:ltr;text-align:center;font-family:ui-monospace,SFMono-Regular,Consolas,monospace;
    font-size:24px;font-weight:800;letter-spacing:2px;padding:16px;border-radius:14px;
    background:#0b071e;border:1.5px solid var(--gold);color:var(--gold);user-select:all;margin:12px 0;
  }
  .timer{text-align:center;font-size:13px;color:var(--ok);margin-bottom:10px;font-weight:700}
  .alert{padding:12px 14px;border-radius:14px;font-size:13px;margin-bottom:14px}
  .alert-err{background:rgba(251,113,133,.16);border:1px solid var(--err);color:var(--err)}
  .alert-ok{background:rgba(52,211,153,.14);border:1px solid var(--ok);color:var(--ok)}
  .alert-warn{background:rgba(255,213,74,.14);border:1px solid var(--gold);color:var(--gold)}
  .svc-item{
    display:flex;align-items:center;justify-content:space-between;padding:13px 14px;border-radius:14px;
    background:rgba(255,255,255,.04);border:1px solid rgba(147,51,234,.3);margin-bottom:10px;
    text-decoration:none;color:var(--text);
  }
  .svc-item.active{border-color:var(--neon);background:rgba(192,38,255,.14)}
  .pill{font-size:11px;padding:3px 10px;border-radius:999px;font-weight:700;background:rgba(52,211,153,.18);color:var(--ok)}
  .meta-badge{
    display:inline-block;font-size:11px;padding:2px 8px;border-radius:8px;margin-left:6px;margin-top:4px;
    background:rgba(147,51,234,.2);border:1px solid rgba(147,51,234,.35);color:var(--muted);direction:ltr;
  }
  .meter{height:8px;border-radius:999px;background:rgba(255,255,255,.08);overflow:hidden;margin:8px 0 12px}
  .meter-fill{height:100%;border-radius:999px;background:linear-gradient(90deg,var(--ok),var(--cyan))}
  .meter-fill.full{background:linear-gradient(90deg,var(--gold),var(--err))}
  .qr-wrap{display:flex;justify-content:center;background:#fff;padding:12px;border-radius:14px;width:fit-content;margin:14px auto 8px}
  .dev-row{
    display:flex;align-items:center;justify-content:space-between;gap:10px;padding:11px 0;
    border-bottom:1px solid rgba(255,255,255,.08);font-size:13px;
  }
  .dev-row:last-child{border-bottom:none}
  ol{margin:0;padding-right:20px;color:var(--muted);font-size:13px}
  li{margin-bottom:6px}
</style>
</head>
<body>
<div class="wrap">
  <header>
    <div class="brand"><div class="brand-mark">A</div><span>AsamPing</span></div>
    <div class="nav-links">
      <a class="nav-link" href="app_download.php">دانلود برنامه اندروید</a>
      <a class="nav-link" href="dashboard.php?tab=services">سرویس‌ها ←</a>
    </div>
  </header>

  <section class="card">
    <h1>فعال‌سازی اپلیکیشن اندروید</h1>
    <p>سرویس خود را انتخاب کنید، کد ۱۶ رقمی یک‌بارمصرف بسازید و داخل اپ <b>AsamPing</b> وارد کنید.</p>
    <a class="btn btn-secondary" href="app_download.php">صفحه دانلود برنامه اندروید AsamPing</a>
  </section>

  <?php if ($error !== ''): ?>
    <div class="alert alert-err"><?=e($error)?></div>
  <?php endif ?>
  <?php if ($success !== ''): ?>
    <div class="alert alert-ok"><?=e($success)?></div>
  <?php endif ?>

  <?php if ($code !== ''): ?>
    <section class="card card-vip">
      <h2>👑 کد فعال‌سازی سرویس <bdi><?=e($sid)?></bdi></h2>
      <div class="code-box" id="actCode"><?=e($formattedCode)?></div>
      <div class="timer" id="countdown">اعتبار باقی‌مانده: ۳۰:۰۰</div>
      <button type="button" class="btn" id="copyBtn">کپی کد فعال‌سازی</button>
      <a class="btn btn-cyan" href="<?=e($deepLink)?>">باز کردن مستقیم در اپلیکیشن AsamPing</a>
      <div class="qr-wrap" id="qrBox" aria-label="QR کد فعال‌سازی"></div>
      <p style="text-align:center;color:#e9d5ff;font-size:12px">این کد یک‌بارمصرف است و فقط روی یک دستگاه جدید مصرف می‌شود. آن را در اختیار دیگران قرار ندهید.</p>
    </section>
  <?php endif ?>

  <?php if (!$allServices): ?>
    <section class="card">
      <h2>هنوز سرویسی ندارید</h2>
      <p>برای دریافت کد فعال‌سازی ابتدا یک اشتراک پریمیوم تهیه کنید.</p>
      <a class="btn" href="purchase.php">خرید سرویس</a>
    </section>
  <?php else: ?>
    <section class="card">
      <h2>انتخاب سرویس</h2>
      <?php foreach ($allServices as $item): $itemId = (string)$item['id']; ?>
        <a class="svc-item <?= $itemId === $sid ? 'active' : '' ?>" href="mobile.php?sid=<?=rawurlencode($itemId)?>">
          <div>
            <strong><?=e($item['title'] ?? 'اشتراک پریمیوم')?></strong>
            <div style="font-size:12px;color:var(--muted)"><bdi><?=e($itemId)?></bdi></div>
          </div>
          <span class="pill"><?= $itemId === $sid ? 'انتخاب‌شده' : 'انتخاب' ?></span>
        </a>
      <?php endforeach ?>
    </section>
  <?php endif ?>

  <?php if ($selectedItem): ?>
    <section class="card">
      <h2>صدور کد برای <bdi><?=e($sid)?></bdi></h2>
      <?php if ($hasDeviceLimit): ?>
        <p style="margin-bottom:4px">ظرفیت دستگاه‌های فعال این پلن نامحدود: <b><?= (int)$activeDeviceCount ?> / <?= (int)$deviceCapacity ?></b></p>
        <div class="meter"><div class="meter-fill <?= $isCapacityFull ? 'full' : '' ?>" style="width:<?= (int)$capacityPercent ?>%"></div></div>
        <?php if ($isCapacityFull): ?>
          <div class="alert alert-warn">ظرفیت دستگاه‌های فعال این سرویس پر است. <?php if ($canRemoveDevice): ?>برای اتصال دستگاه جدید، یکی از دستگاه‌های زیر را لغو کنید.<?php else: ?>برای افزایش ظرفیت یا حذف دستگاه قدیمی با پشتیبانی در ارتباط باشید.<?php endif ?></div>
        <?php endif ?>
      <?php else: ?>
        <p style="margin-bottom:6px;color:var(--ok)">دستگاه‌های فعال: <b><?= (int)$activeDeviceCount ?></b> (بدون محدودیت دستگاه)</p>
      <?php endif ?>
      <p>صدور کد تازه، کد استفاده‌نشدهٔ قبلی این سرویس را باطل می‌کند. اعتبار هر کد <b>۳۰ دقیقه</b> است.</p>
      <?php if (feature43('app_activation', $uid)): ?>
        <form method="post">
          <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
          <input type="hidden" name="action" value="generate">
          <input type="hidden" name="sid" value="<?=e($sid)?>">
          <button class="btn" type="submit"><?= $code !== '' ? 'صدور مجدد کد' : 'ساخت کد فعال‌سازی ۱۶ رقمی' ?></button>
        </form>
      <?php else: ?>
        <div class="alert alert-err">ساخت کد فعال‌سازی برای این حساب غیرفعال شده است.</div>
      <?php endif ?>

      <?php if ($devicesList): ?>
        <h2 style="margin-top:20px">دستگاه‌های فعال روی این سرویس</h2>
        <?php foreach ($devicesList as $d): ?>
          <div class="dev-row">
            <div>
              <div><strong><?=e((string)$d['device_name'])?></strong></div>
              <div>
                <?php if (!empty($d['device_os'])): ?><span class="meta-badge"><?=e((string)$d['device_os'])?></span><?php endif ?>
                <?php if (!empty($d['app_version'])): ?><span class="meta-badge">v<?=e((string)$d['app_version'])?></span><?php endif ?>
                <span class="meta-badge">آخرین فعالیت: <?=e(function_exists('toJalali') ? toJalali($d['last_seen_at'] ?? '') : (string)($d['last_seen_at'] ?? ''))?></span>
              </div>
            </div>
            <?php if ($canRemoveDevice): ?>
              <form method="post" onsubmit="return confirm('دسترسی این دستگاه لغو شود؟');">
                <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
                <input type="hidden" name="action" value="revoke_device">
                <input type="hidden" name="sid" value="<?=e($sid)?>">
                <input type="hidden" name="device_id" value="<?=(int)$d['id']?>">
                <button class="btn-danger-sm" type="submit">حذف</button>
              </form>
            <?php endif ?>
          </div>
        <?php endforeach ?>
      <?php endif ?>
    </section>
  <?php endif ?>

  <section class="card">
    <h2>راهنمای سریع فعال‌سازی</h2>
    <ol>
      <li>دکمه <b>ساخت کد فعال‌سازی ۱۶ رقمی</b> را بزنید.</li>
      <li>کد را کپی کنید یا روی دکمه <b>باز کردن مستقیم در اپلیکیشن</b> بزنید.</li>
      <li>در صفحه «فعال‌سازی اشتراک پریمیوم» اپ، کد را جای‌گذاری و روی <b>فعال‌سازی</b> بزنید.</li>
    </ol>
  </section>
</div>

<?php if ($code !== ''): ?>
<script src="qr-local.js"></script>
<script>
(function(){
  const rawCode = <?=json_encode($code)?>;
  const copyBtn = document.getElementById('copyBtn');
  if (copyBtn) {
    copyBtn.addEventListener('click', async function(){
      try {
        await navigator.clipboard.writeText(rawCode);
        copyBtn.textContent = '✓ کد کپی شد!';
        setTimeout(() => copyBtn.textContent = 'کپی کد فعال‌سازی', 2200);
      } catch (e) {
        const range = document.createRange();
        range.selectNode(document.getElementById('actCode'));
        window.getSelection().removeAllRanges();
        window.getSelection().addRange(range);
        document.execCommand('copy');
        copyBtn.textContent = '✓ کد کپی شد!';
      }
    });
  }

  const endMs = <?= (int)$codeExpiresAt ?> * 1000;
  const timerEl = document.getElementById('countdown');
  function tick(){
    const rem = Math.max(0, Math.floor((endMs - Date.now()) / 1000));
    const m = String(Math.floor(rem / 60)).padStart(2, '0');
    const s = String(rem % 60).padStart(2, '0');
    if (rem > 0) {
      timerEl.textContent = 'اعتبار باقی‌مانده: ' + m + ':' + s;
    } else {
      timerEl.textContent = 'کد منقضی شد؛ لطفاً مجدد صادر کنید.';
      timerEl.style.color = '#FB7185';
    }
  }
  tick();
  setInterval(tick, 1000);

  // Render QR code using the site's bundled window.APQRCode (Kazuhiko Arase API)
  const qrBox = document.getElementById('qrBox');
  if (qrBox && typeof window.APQRCode === 'function') {
    try {
      const qr = new window.APQRCode(-1, 1);
      qr.addData(rawCode);
      qr.make();
      const count = qr.getModuleCount();
      const scale = 5;
      const canvas = document.createElement('canvas');
      canvas.width = canvas.height = (count + 8) * scale;
      canvas.style.maxWidth = '160px';
      canvas.style.height = 'auto';
      const ctx = canvas.getContext('2d');
      ctx.fillStyle = '#FFFFFF';
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      ctx.fillStyle = '#080619';
      for (let r = 0; r < count; r++) {
        for (let c = 0; c < count; c++) {
          if (qr.isDark(r, c)) {
            ctx.fillRect((c + 4) * scale, (r + 4) * scale, scale, scale);
          }
        }
      }
      qrBox.appendChild(canvas);
    } catch (e) {
      qrBox.textContent = 'نمایش QR انجام نشد؛ کد را کپی کنید.';
      qrBox.style.color = '#080619';
      qrBox.style.fontSize = '12px';
    }
  }
})();
</script>
<?php endif ?>
</body>
</html>
