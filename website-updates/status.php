<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/web_security.php';
require_once __DIR__ . '/feature43.php';

webSessionStart();
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$dbOk = false;
$activationEnabled = false;
$devicesTableOk = false;
$versionInfo = ['name' => 'AsamPing Pro', 'version' => '0.3', 'version_code' => 3];

$verPath = __DIR__ . '/version.json';
if (is_file($verPath)) {
    $parsed = json_decode((string)@file_get_contents($verPath), true);
    if (is_array($parsed)) {
        $versionInfo = array_merge($versionInfo, $parsed);
    }
}

try {
    db()->query('SELECT 1')->fetchColumn();
    $dbOk = true;
    $activationEnabled = feature43('app_activation');
    try {
        db()->query('SELECT 1 FROM ap_purchase_devices LIMIT 1');
        $devicesTableOk = true;
    } catch (Throwable $ignored) {}
} catch (Throwable $ignored) {}

$httpsActive = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
$apkReady = is_file(__DIR__ . '/Asamping.apk');
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>وضعیت سرویس آسام پینگ پرو</title>
<style>
  :root{
    --bg:#080619;--card:#17112F;--primary:#9333EA;--neon:#C026FF;
    --text:#F6F4FF;--muted:#B3B4CF;--ok:#34D399;--gold:#FFD54A;--err:#FB7185;--cyan:#22D3EE;
  }
  *{box-sizing:border-box}
  body{
    margin:0;min-height:100vh;background:radial-gradient(circle at 50% 0%,#26114d 0%,var(--bg) 56%);
    color:var(--text);font-family:Vazirmatn,Tahoma,system-ui,sans-serif;line-height:1.7;padding:20px 14px 48px;
  }
  .wrap{max-width:640px;margin:0 auto}
  header{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:20px}
  .brand{display:flex;align-items:center;gap:10px;font-weight:800;font-size:18px}
  .mark{width:36px;height:36px;border-radius:11px;display:grid;place-items:center;background:linear-gradient(135deg,#7C3AED,var(--neon));font-weight:900}
  .nav{display:flex;gap:8px;flex-wrap:wrap}
  .nav a{text-decoration:none;color:var(--muted);font-size:12.5px;padding:7px 11px;border-radius:10px;border:1px solid rgba(147,51,234,.35);background:rgba(23,17,47,.65)}
  .card{background:rgba(23,17,47,.9);border:1px solid rgba(147,51,234,.45);border-radius:20px;padding:20px;margin-bottom:16px}
  h1{font-size:21px;margin:0 0 6px}
  p{color:var(--muted);font-size:13px;margin:0 0 12px}
  .row{display:flex;align-items:center;justify-content:space-between;padding:11px 0;border-bottom:1px solid rgba(255,255,255,.08);font-size:14px}
  .row:last-child{border-bottom:none}
  .pill{font-size:12px;padding:3px 11px;border-radius:999px;font-weight:700}
  .ok{background:rgba(52,211,153,.16);color:var(--ok)}
  .warn{background:rgba(255,213,74,.16);color:var(--gold)}
  .err{background:rgba(251,113,133,.16);color:var(--err)}
  button{
    width:100%;padding:12px 16px;border:none;border-radius:13px;cursor:pointer;font-family:inherit;
    font-weight:700;font-size:14px;color:#fff;background:linear-gradient(90deg,#7C3AED,var(--neon));
  }
  .latency{font-family:ui-monospace,monospace;direction:ltr;color:var(--cyan);font-weight:700}
</style>
</head>
<body>
<div class="wrap">
  <header>
    <div class="brand"><div class="mark">A</div><span>وضعیت سرویس</span></div>
    <nav class="nav">
      <a href="mobile.php">فعال‌سازی</a>
      <a href="app_download.php">دانلود اپ</a>
      <a href="index.php">خانه</a>
    </nav>
  </header>

  <section class="card">
    <h1>سلامت زیرساخت <?=e((string)$versionInfo['name'])?></h1>
    <p>بررسی زندهٔ آماده بودن سرور برای اتصال اپلیکیشن اندروید (بدون افشای اطلاعات حساس).</p>

    <div class="row">
      <span>ارتباط امن HTTPS</span>
      <span class="pill <?= $httpsActive ? 'ok' : 'warn' ?>"><?= $httpsActive ? 'فعال' : 'غیرفعال' ?></span>
    </div>
    <div class="row">
      <span>پایگاه داده</span>
      <span class="pill <?= $dbOk ? 'ok' : 'err' ?>"><?= $dbOk ? 'آنلاین' : 'خطا' ?></span>
    </div>
    <div class="row">
      <span>جداول دستگاه‌های اپلیکیشن</span>
      <span class="pill <?= $devicesTableOk ? 'ok' : 'warn' ?>"><?= $devicesTableOk ? 'نصب‌شده' : 'نیاز به آپدیت SQL' ?></span>
    </div>
    <div class="row">
      <span>فعال‌سازی اپلیکیشن</span>
      <span class="pill <?= $activationEnabled ? 'ok' : 'warn' ?>"><?= $activationEnabled ? 'فعال' : 'غیرفعال' ?></span>
    </div>
    <div class="row">
      <span>فایل نصبی APK</span>
      <span class="pill <?= $apkReady ? 'ok' : 'warn' ?>"><?= $apkReady ? 'آماده دانلود' : 'بارگذاری نشده' ?></span>
    </div>
    <div class="row">
      <span>نسخه فعلی اپ</span>
      <span class="latency">v<?=e((string)$versionInfo['version'])?> (<?=(int)$versionInfo['version_code']?>)</span>
    </div>
    <div class="row">
      <span>پاسخ API از مرورگر شما</span>
      <span class="latency" id="apiPing">—</span>
    </div>
  </section>

  <button type="button" id="retestBtn">بررسی مجدد زمان پاسخ API</button>
</div>
<script>
async function testPing(){
  const el = document.getElementById('apiPing');
  el.textContent = '...';
  try {
    const t0 = performance.now();
    const res = await fetch('mobile_api.php?action=ping', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
    const ms = Math.round(performance.now() - t0);
    el.textContent = res.ok ? (ms + ' ms · OK') : ('HTTP ' + res.status);
    el.style.color = res.ok ? '#34D399' : '#FB7185';
  } catch (e) {
    el.textContent = 'Offline';
    el.style.color = '#FB7185';
  }
}
document.getElementById('retestBtn').addEventListener('click', testPing);
testPing();
</script>
</body>
</html>
