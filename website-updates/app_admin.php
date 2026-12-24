<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/web_security.php';
require_once __DIR__ . '/mobile_lib.php';
require_once __DIR__ . '/PasarGuard.php';

webSessionStart();
if (!isAdmin()) {
    header('Location: amir.php');
    exit;
}
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$cfg = require __DIR__ . '/config.php';
$msg = '';
$msgType = 'ok';
$search = trim((string)($_GET['q'] ?? ''));

try {
    $settings = apSettings();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        webRequireCsrf();
        if (isset($_POST['revoke'])) {
            $st = db()->prepare('UPDATE ap_purchase_devices SET revoked_at = NOW() WHERE id = ?');
            $st->execute([(int)$_POST['revoke']]);
            $msg = 'دسترسی دستگاه به دریافت کانفیگ قطع شد.';
        } elseif (isset($_POST['purge_codes'])) {
            $st = db()->prepare('DELETE FROM ap_purchase_codes WHERE expires_at <= NOW() OR used_at IS NOT NULL');
            $st->execute();
            $msg = 'تعداد ' . (int)$st->rowCount() . ' کد منقضی‌شده یا مصرف‌شده پاک‌سازی شد.';
        } else {
            $host = strtolower(trim((string)($_POST['host'] ?? '')));
            $key = trim((string)($_POST['key'] ?? ''));
            $notice = trim((string)($_POST['notice'] ?? ''));
            if (
                !preg_match('/^[a-z0-9.-]{0,253}$/D', $host) ||
                preg_match('/[\x00-\x20]/', $key) ||
                strlen($key) > 2048 ||
                mb_strlen($notice) > 220
            ) {
                throw new RuntimeException('invalid_input');
            }
            $pdo = db();
            $pdo->beginTransaction();
            $st = $pdo->prepare('UPDATE asamping_mobile_settings SET api_key = ?, sub_host = ?, notice = ? WHERE id = 1');
            $newKey = isset($_POST['reset']) ? '' : ($key !== '' ? $key : (string)($settings['api_key'] ?? ''));
            $st->execute([$newKey, $host, $notice]);
            if ($key !== '' || isset($_POST['reset'])) {
                (new PasarGuard($cfg))->getGroups();
            }
            $pdo->commit();
            $msg = 'تنظیمات اپلیکیشن با موفقیت ذخیره شد.';
        }
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $msgType = 'err';
    $msg = 'عملیات انجام نشد. جدول‌ها، دامنه و مجوز کلید پنل را بررسی کنید.';
}

$stats = [
    'active_devices' => 0,
    'online_24h' => 0,
    'pending_codes' => 0,
    'revoked_devices' => 0,
];
$devices = [];

try {
    $settings = apSettings();
    $stats['active_devices'] = (int)db()->query(
        'SELECT COUNT(*) FROM ap_purchase_devices WHERE revoked_at IS NULL AND expires_at > NOW()'
    )->fetchColumn();
    $stats['online_24h'] = (int)db()->query(
        'SELECT COUNT(*) FROM ap_purchase_devices WHERE revoked_at IS NULL AND expires_at > NOW() AND last_seen_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)'
    )->fetchColumn();
    $stats['pending_codes'] = (int)db()->query(
        'SELECT COUNT(*) FROM ap_purchase_codes WHERE used_at IS NULL AND expires_at > NOW()'
    )->fetchColumn();
    $stats['revoked_devices'] = (int)db()->query(
        'SELECT COUNT(*) FROM ap_purchase_devices WHERE revoked_at IS NOT NULL'
    )->fetchColumn();

    $where = 'WHERE d.revoked_at IS NULL AND d.expires_at > NOW()';
    $params = [];
    if ($search !== '') {
        $like = '%' . $search . '%';
        $where .= ' AND (u.username LIKE ? OR s.service_code LIKE ? OR d.device_name LIKE ?)';
        $params = [$like, $like, $like];
    }

    try {
        $st = db()->prepare(
            'SELECT d.id, d.device_name, d.device_os, d.app_version, d.last_seen_at, d.expires_at, s.service_code, u.username ' .
            'FROM ap_purchase_devices d ' .
            'JOIN services s ON d.service_id = s.id AND d.user_id = s.user_id ' .
            'JOIN users u ON u.id = d.user_id ' .
            $where . ' ORDER BY d.last_seen_at DESC LIMIT 150'
        );
        $st->execute($params);
        $devices = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $ignored) {
        $st = db()->prepare(
            'SELECT d.id, d.device_name, d.last_seen_at, d.expires_at, s.service_code, u.username ' .
            'FROM ap_purchase_devices d ' .
            'JOIN services s ON d.service_id = s.id AND d.user_id = s.user_id ' .
            'JOIN users u ON u.id = d.user_id ' .
            $where . ' ORDER BY d.last_seen_at DESC LIMIT 150'
        );
        $st->execute($params);
        $devices = $st->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    exit('ابتدا فایل upgrade_mobile_fix.sql (و mobile.sql) را در دیتابیس سایت اجرا کنید.');
}
?>
<!doctype html>
<html dir="rtl" lang="fa">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>مدیریت اپلیکیشن آسام پینگ پرو</title>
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
  .wrap{max-width:920px;margin:0 auto}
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
  .kpi-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:16px}
  .kpi{
    background:rgba(23,17,47,.9);border:1px solid rgba(147,51,234,.4);border-radius:16px;padding:16px;
  }
  .kpi small{color:var(--muted);font-size:12px;display:block}
  .kpi strong{font-size:24px;color:var(--text);margin-top:4px;display:block}
  .card{
    background:rgba(23,17,47,.9);border:1px solid rgba(147,51,234,.45);border-radius:20px;
    padding:20px;margin-bottom:16px;box-shadow:0 12px 30px rgba(0,0,0,.4);
  }
  h1{font-size:22px;margin:0 0 12px}
  h2{font-size:16px;margin:0 0 10px}
  p{color:var(--muted);font-size:13px;margin:0 0 12px}
  label{display:block;font-size:13px;color:var(--muted);margin-bottom:12px}
  input[type=text],input[type=password],input[type=search]{
    width:100%;margin-top:5px;padding:11px 13px;border-radius:12px;color:var(--text);
    background:#0c0820;border:1px solid rgba(147,51,234,.45);font-family:inherit;font-size:14px;
  }
  .row-actions{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
  button{
    padding:10px 16px;border:none;border-radius:12px;cursor:pointer;font-family:inherit;
    font-weight:700;font-size:13.5px;color:#fff;
    background:linear-gradient(90deg,#7C3AED,var(--neon));
  }
  button.secondary{background:rgba(147,51,234,.2);border:1px solid rgba(147,51,234,.5)}
  button.danger{background:rgba(251,113,133,.16);border:1px solid var(--err);color:var(--err)}
  .alert{padding:11px 14px;border-radius:12px;margin-bottom:14px;font-size:13px}
  .alert-ok{background:rgba(52,211,153,.14);border:1px solid var(--ok);color:var(--ok)}
  .alert-err{background:rgba(251,113,133,.14);border:1px solid var(--err);color:var(--err)}
  .dev{
    display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 0;
    border-bottom:1px solid rgba(255,255,255,.08);flex-wrap:wrap;
  }
  .dev:last-child{border-bottom:none}
  .badge{
    display:inline-block;font-size:11px;padding:2px 8px;border-radius:8px;margin-left:5px;margin-top:4px;
    background:rgba(147,51,234,.2);color:var(--muted);direction:ltr;
  }
</style>
</head>
<body>
<div class="wrap">
  <header>
    <div class="brand"><div class="mark">A</div><span>مدیریت AsamPing Pro</span></div>
    <nav class="nav">
      <a href="feature_admin.php">مدیریت امکانات</a>
      <a href="messages47.php">پیام‌های داخل اپ</a>
      <a href="unlimited_admin.php">پلن چندکاربره</a>
      <a href="status.php">وضعیت سرور</a>
      <a href="amir.php">پنل اصلی ←</a>
    </nav>
  </header>

  <h1>کنترل‌پنل اپلیکیشن اندروید</h1>

  <?php if ($msg !== ''): ?>
    <div class="alert <?= $msgType === 'err' ? 'alert-err' : 'alert-ok' ?>"><?=e($msg)?></div>
  <?php endif ?>

  <section class="kpi-grid">
    <div class="kpi"><small>دستگاه‌های فعال</small><strong style="color:var(--ok)"><?=(int)$stats['active_devices']?></strong></div>
    <div class="kpi"><small>آنلاین ۲۴ ساعت اخیر</small><strong style="color:var(--cyan)"><?=(int)$stats['online_24h']?></strong></div>
    <div class="kpi"><small>کدهای فعال منتظر مصرف</small><strong style="color:var(--gold)"><?=(int)$stats['pending_codes']?></strong></div>
    <div class="kpi"><small>دستگاه‌های لغوشده</small><strong style="color:var(--muted)"><?=(int)$stats['revoked_devices']?></strong></div>
  </section>

  <section class="card">
    <h2>تنظیمات اتصال پاسارگارد · <bdi><?=e((string)parse_url($cfg['base_url'], PHP_URL_HOST))?></bdi></h2>
    <p>کلید فعلی از <b><?=empty($settings['api_key']) ? 'تنظیمات سایت (config.php)' : 'تنظیمات پنل اپ'?></b> خوانده می‌شود.</p>
    <form method="post" autocomplete="off">
      <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
      <label>کلید جدید API (اختیاری)
        <input name="key" dir="ltr" type="password" autocomplete="new-password" placeholder="X-Api-Key">
      </label>
      <label>دامنهٔ اشتراک در صورت تفاوت با دامنهٔ پنل
        <input name="host" dir="ltr" type="text" placeholder="sub.example.com" value="<?=e((string)($settings['sub_host'] ?? ''))?>">
      </label>
      <label>اعلان عمومی داخل اپلیکیشن (حداکثر ۲۲۰ کاراکتر)
        <input name="notice" type="text" maxlength="220" value="<?=e((string)($settings['notice'] ?? ''))?>">
      </label>
      <div class="row-actions">
        <button type="submit">ذخیرهٔ تنظیمات</button>
        <button type="submit" name="reset" value="1" class="secondary">بازگشت به کلید سایت</button>
        <button type="submit" name="purge_codes" value="1" class="danger">پاک‌سازی کدهای منقضی</button>
      </div>
    </form>
  </section>

  <section class="card">
    <h2>دستگاه‌های مجاز (حداکثر ۱۵۰ مورد اخیر)</h2>
    <form method="get" class="row-actions" style="margin-bottom:14px">
      <input type="search" name="q" value="<?=e($search)?>" placeholder="جستجو بر اساس نام کاربری، کد سرویس یا نام دستگاه..." style="flex:1;margin:0">
      <button type="submit" class="secondary">جستجو</button>
      <?php if ($search !== ''): ?><a href="app_admin.php" style="color:var(--muted);font-size:13px">پاک کردن</a><?php endif ?>
    </form>
    <?php if (!$devices): ?>
      <p>دستگاه فعالی مطابق جستجو یافت نشد.</p>
    <?php else: ?>
      <?php foreach ($devices as $d): ?>
        <div class="dev">
          <div>
            <div><strong><bdi><?=e($d['username'])?></bdi></strong> · <bdi><?=e($d['service_code'])?></bdi></div>
            <div>
              <span class="badge"><?=e((string)$d['device_name'])?></span>
              <?php if (!empty($d['device_os'])): ?><span class="badge"><?=e((string)$d['device_os'])?></span><?php endif ?>
              <?php if (!empty($d['app_version'])): ?><span class="badge">v<?=e((string)$d['app_version'])?></span><?php endif ?>
              <span class="badge"><?=e((string)($d['last_seen_at'] ?? ''))?></span>
            </div>
          </div>
          <form method="post" onsubmit="return confirm('دسترسی این دستگاه لغو شود؟');">
            <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
            <button name="revoke" value="<?=(int)$d['id']?>" class="danger" type="submit">لغو دسترسی</button>
          </form>
        </div>
      <?php endforeach ?>
    <?php endif ?>
  </section>
</div>
</body>
</html>
