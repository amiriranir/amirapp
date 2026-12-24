<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/web_security.php';
require_once __DIR__ . '/feature43.php';

webSessionStart();
header('X-Content-Type-Options: nosniff');

$versionPath = __DIR__ . '/version.json';
$verRaw = is_file($versionPath) ? json_decode((string)@file_get_contents($versionPath), true) : null;
$appInfo = is_array($verRaw) ? $verRaw : [];

$appName = (string)($appInfo['name'] ?? 'AsamPing Pro');
$appVersion = (string)($appInfo['version'] ?? '0.3');
$appBuild = (int)($appInfo['version_code'] ?? 3);
$buildDate = (string)($appInfo['build_date'] ?? '');
$notes = (string)($appInfo['notes'] ?? '');
$downloadUrl = (string)($appInfo['download_url'] ?? 'Asamping.apk');

$apkPath = __DIR__ . '/Asamping.apk';
$apkExists = is_file($apkPath);
$apkSizeMb = $apkExists ? round(filesize($apkPath) / 1048576, 1) : 0;
$apkSha256 = ($apkExists && filesize($apkPath) <= 220 * 1048576) ? (hash_file('sha256', $apkPath) ?: '') : '';
$downloadAllowed = feature43('app_download');
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>دانلود اپلیکیشن <?=e($appName)?></title>
<style>
  :root{
    --bg:#080619;--card:#17112F;--primary:#9333EA;--neon:#C026FF;--bright:#D946EF;
    --text:#F6F4FF;--muted:#B3B4CF;--gold:#FFD54A;--ok:#34D399;--cyan:#22D3EE;--err:#FB7185;
  }
  *{box-sizing:border-box}
  body{
    margin:0;min-height:100vh;background:radial-gradient(circle at 50% 0%,#2d1261 0%,var(--bg) 56%);
    color:var(--text);font-family:Vazirmatn,Tahoma,system-ui,sans-serif;line-height:1.75;padding:20px 14px 56px;
  }
  .wrap{max-width:780px;margin:0 auto}
  header{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:24px}
  .brand{display:flex;align-items:center;gap:10px;font-weight:800;font-size:19px}
  .mark{
    width:40px;height:40px;border-radius:12px;display:grid;place-items:center;
    background:linear-gradient(135deg,#7C3AED,var(--neon),var(--bright));font-weight:900;
    box-shadow:0 0 22px rgba(192,38,255,.55);
  }
  .nav{display:flex;gap:8px;flex-wrap:wrap}
  .nav a{
    text-decoration:none;color:var(--muted);font-size:13px;padding:7px 12px;border-radius:11px;
    border:1px solid rgba(147,51,234,.35);background:rgba(23,17,47,.65);
  }
  .nav a:hover{color:var(--text);border-color:var(--neon)}
  .hero{
    background:linear-gradient(135deg,#24104d,#17112F 60%,#110c28);
    border:1px solid rgba(192,38,255,.55);border-radius:24px;padding:28px 22px;margin-bottom:18px;
    box-shadow:0 18px 46px rgba(0,0,0,.5);text-align:center;
  }
  .pill{
    display:inline-flex;align-items:center;gap:6px;padding:4px 12px;border-radius:999px;font-size:12px;
    font-weight:700;background:rgba(52,211,153,.16);border:1px solid rgba(52,211,153,.4);color:var(--ok);margin-bottom:12px;
  }
  h1{font-size:28px;margin:0 0 8px}
  .hero p{color:var(--muted);font-size:14.5px;max-width:560px;margin:0 auto 20px}
  .cta-row{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
  .btn{
    display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:13px 24px;
    border-radius:14px;text-decoration:none;font-weight:800;font-size:15px;color:#fff;
    background:linear-gradient(90deg,#7C3AED,var(--neon),var(--bright));
    box-shadow:0 10px 26px rgba(192,38,255,.45);
  }
  .btn-outline{
    background:rgba(147,51,234,.16);border:1px solid rgba(147,51,234,.55);box-shadow:none;color:var(--text);
  }
  .meta{display:flex;justify-content:center;gap:16px;flex-wrap:wrap;margin-top:16px;font-size:12.5px;color:var(--muted)}
  .sha{
    direction:ltr;font-family:ui-monospace,monospace;font-size:11px;color:var(--muted);word-break:break-all;
    background:#0b071e;border:1px solid rgba(147,51,234,.3);border-radius:10px;padding:8px 12px;margin-top:12px;
  }
  .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-bottom:18px}
  .card{
    background:rgba(23,17,47,.9);border:1px solid rgba(147,51,234,.4);border-radius:20px;padding:18px;
  }
  .card h3{margin:0 0 6px;font-size:15.5px;color:var(--text)}
  .card p{margin:0;font-size:13px;color:var(--muted)}
  .icon-badge{
    width:36px;height:36px;border-radius:11px;display:grid;place-items:center;margin-bottom:10px;
    background:rgba(192,38,255,.16);border:1px solid rgba(192,38,255,.4);font-size:18px;
  }
  details{border-bottom:1px solid rgba(255,255,255,.08);padding:10px 0}
  details:last-child{border-bottom:none}
  summary{cursor:pointer;font-weight:700;font-size:14px;color:var(--text)}
  details p{margin:8px 0 0;font-size:13px;color:var(--muted)}
</style>
</head>
<body>
<div class="wrap">
  <header>
    <div class="brand"><div class="mark">A</div><span><?=e($appName)?></span></div>
    <nav class="nav">
      <a href="mobile.php">فعال‌سازی کد</a>
      <a href="status.php">وضعیت سرور</a>
      <a href="dashboard.php?tab=services">پنل کاربری</a>
      <a href="index.php">صفحه اصلی</a>
    </nav>
  </header>

  <section class="hero">
    <div class="pill" id="liveBadge">● در حال بررسی وضعیت API...</div>
    <h1>اپلیکیشن اختصاصی <?=e($appName)?></h1>
    <p>اتصال سریع گیمینگ با هستهٔ بومی Xray، انتخاب هوشمند کم‌پینگ‌ترین سرور، مدیریت دستگاه‌ها، تست سرعت ایزوله و فعال‌سازی آسان با کد ۱۶ رقمی یا لینک مستقیم.</p>
    <div class="cta-row">
      <?php if ($downloadAllowed): ?>
        <a class="btn" download href="<?=e($downloadUrl)?>">دانلود اندروید (نسخه <?=e($appVersion)?>)</a>
      <?php else: ?>
        <span class="btn btn-outline">دانلود موقتاً غیرفعال است</span>
      <?php endif ?>
      <a class="btn btn-outline" href="mobile.php">دریافت کد فعال‌سازی</a>
    </div>
    <div class="meta">
      <span>نسخه: <bdi><?=e($appVersion)?> (<?= (int)$appBuild ?>)</bdi></span>
      <?php if ($buildDate !== ''): ?><span>تاریخ انتشار: <bdi><?=e($buildDate)?></bdi></span><?php endif ?>
      <?php if ($apkExists): ?><span>حجم فایل: <bdi><?=e((string)$apkSizeMb)?> MB</bdi></span><?php endif ?>
      <span>اندروید ۸.۰ به بالا</span>
    </div>
    <?php if ($apkSha256 !== ''): ?>
      <div class="sha">SHA-256: <?=e($apkSha256)?></div>
    <?php endif ?>
  </section>

  <?php if ($notes !== ''): ?>
    <section class="card" style="margin-bottom:18px">
      <h3>تغییرات نسخه <?=e($appVersion)?></h3>
      <p style="direction:ltr;text-align:left"><?=e($notes)?></p>
    </section>
  <?php endif ?>

  <section class="grid">
    <div class="card">
      <div class="icon-badge">⚡</div>
      <h3>هستهٔ بومی Xray Core</h3>
      <p>پشتیبانی از تونل سیستم اندروید برای VLESS و VMess با مسیریابی بهینه و نمایش لحظه‌ای سرعت و پینگ.</p>
    </div>
    <div class="card">
      <div class="icon-badge">📱</div>
      <h3>مدیریت واقعی دستگاه‌ها</h3>
      <p>مشاهدهٔ ظرفیت، تغییر نام دستگاه فعلی و حذف دستگاه‌های قبلی مستقیم از داخل اپلیکیشن یا وب‌سایت.</p>
    </div>
    <div class="card">
      <div class="icon-badge">🚀</div>
      <h3>تست سرعت ایزوله</h3>
      <p>اندازه‌گیری پینگ، جیتر، دانلود و آپلود بدون قطع شدن تونل VPN و با حالت صرفه‌جویی دیتا.</p>
    </div>
    <div class="card">
      <div class="icon-badge">🔐</div>
      <h3>امنیت کلید سخت‌افزاری</h3>
      <p>ذخیره‌سازی رمزنگاری‌شدهٔ توکن دسترسی با Android Keystore و ارتباط کاملاً امن HTTPS.</p>
    </div>
  </section>

  <section class="card">
    <h3 style="margin-bottom:10px">سوالات متداول</h3>
    <details>
      <summary>چگونه اپلیکیشن را فعال کنم؟</summary>
      <p>وارد صفحه «دریافت کد فعال‌سازی» شوید، سرویس خود را انتخاب کنید و کد ۱۶ رقمی را کپی کنید یا روی دکمه باز کردن مستقیم داخل اپ بزنید.</p>
    </details>
    <details>
      <summary>اگر خطای پر بودن ظرفیت دستگاه گرفتم چه کار کنم؟</summary>
      <p>از صفحه فعال‌سازی در سایت یا بخش «دستگاه‌ها» داخل اپ، دستگاه قدیمی را حذف کنید تا ظرفیت فوراً آزاد شود.</p>
    </details>
    <details>
      <summary>کد فعال‌سازی تا چه مدت معتبر است؟</summary>
      <p>هر کد فعال‌سازی ۳۰ دقیقه اعتبار دارد و یک‌بارمصرف است. در صورت انقضا، می‌توانید یک کد جدید بسازید.</p>
    </details>
  </section>
</div>

<script>
(async function(){
  const badge = document.getElementById('liveBadge');
  try {
    const t0 = performance.now();
    const res = await fetch('mobile_api.php?action=ping', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
    const ms = Math.round(performance.now() - t0);
    if (res.ok) {
      badge.textContent = '● سرور فعال است · پاسخ: ' + ms + ' ms';
    } else {
      badge.textContent = '● اختلال موقت در سرور (' + res.status + ')';
      badge.style.color = '#FFD54A';
      badge.style.borderColor = 'rgba(255,213,74,.45)';
    }
  } catch (e) {
    badge.textContent = '● خطا در ارتباط با API';
    badge.style.color = '#FB7185';
    badge.style.borderColor = 'rgba(251,113,133,.45)';
  }
})();
</script>
</body>
</html>
