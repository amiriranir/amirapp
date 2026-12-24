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
        } elseif (isset($_POST['upload_release'])) {
            $verName = trim((string)($_POST['rel_version'] ?? ''));
            $verCode = (int)($_POST['rel_version_code'] ?? 0);
            $minCode = (int)($_POST['rel_min_code'] ?? 1);
            $notes = trim((string)($_POST['rel_notes'] ?? ''));

            if (!preg_match('/^[0-9A-Za-z._-]{1,32}$/', $verName)) {
                throw new RuntimeException('شماره نسخه معتبر نیست (مثال: 0.4).');
            }
            if ($verCode < 1 || $verCode > 999999) {
                throw new RuntimeException('کد نسخه (version_code) باید عددی بزرگ‌تر از صفر باشد.');
            }
            if ($minCode < 1 || $minCode > $verCode) {
                $minCode = 1;
            }
            if (mb_strlen($notes) > 600) {
                $notes = mb_substr($notes, 0, 600);
            }

            $apkPath = __DIR__ . '/Asamping.apk';
            $sha256 = '';
            $sizeBytes = 0;

            if (isset($_FILES['apk_file']) && (int)($_FILES['apk_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $f = $_FILES['apk_file'];
                if ((int)$f['error'] !== UPLOAD_ERR_OK) {
                    throw new RuntimeException('آپلود فایل APK ناموفق بود (محدودیت حجم PHP هاست را بررسی کنید).');
                }
                $origName = (string)($f['name'] ?? '');
                if (strtolower(pathinfo($origName, PATHINFO_EXTENSION)) !== 'apk') {
                    throw new RuntimeException('فقط فایل با پسوند .apk مجاز است.');
                }
                $tmpUpload = (string)$f['tmp_name'];
                $fSize = (int)@filesize($tmpUpload);
                if ($fSize < 100 * 1024 || $fSize > 180 * 1024 * 1024) {
                    throw new RuntimeException('حجم فایل APK نامعتبر است.');
                }
                $fh = @fopen($tmpUpload, 'rb');
                $magic = $fh ? @fread($fh, 4) : '';
                if ($fh) {
                    fclose($fh);
                }
                if (strlen((string)$magic) !== 4 || $magic[0] !== "\x50" || $magic[1] !== "\x4B") {
                    throw new RuntimeException('فایل آپلودشده یک APK/ZIP معتبر نیست.');
                }

                $staging = __DIR__ . '/.Asamping.apk.tmp';
                if (!@move_uploaded_file($tmpUpload, $staging)) {
                    throw new RuntimeException('امکان ذخیره فایل روی هاست وجود ندارد (دسترسی پوشه را بررسی کنید).');
                }
                @chmod($staging, 0644);
                if (!@rename($staging, $apkPath)) {
                    @unlink($staging);
                    throw new RuntimeException('جایگزینی فایل Asamping.apk انجام نشد.');
                }
                $sha256 = (string)hash_file('sha256', $apkPath);
                $sizeBytes = (int)@filesize($apkPath);
            } elseif (is_file($apkPath)) {
                $sha256 = (string)hash_file('sha256', $apkPath);
                $sizeBytes = (int)@filesize($apkPath);
            }

            $hostRaw = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'asamping.ir'));
            $dirRaw = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/asamping/app_admin.php'))), '/');
            $downloadUrl = 'https://' . ($hostRaw !== '' ? $hostRaw : 'asamping.ir') . $dirRaw . '/Asamping.apk';

            $payload = [
                'name' => 'AsamPing',
                'version' => $verName,
                'version_code' => $verCode,
                'build_date' => gmdate('Y-m-d'),
                'notes' => $notes,
                'download_url' => $downloadUrl,
                'min_supported_code' => $minCode,
                'sha256' => $sha256,
                'size_bytes' => $sizeBytes,
            ];
            $verPath = __DIR__ . '/version.json';
            $verTmp = __DIR__ . '/.version.json.tmp';
            if (@file_put_contents($verTmp, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
                throw new RuntimeException('ذخیره version.json ناموفق بود.');
            }
            @chmod($verTmp, 0644);
            @rename($verTmp, $verPath);
            $msg = 'نسخه ' . $verName . ' (کد ' . $verCode . ') با موفقیت ثبت شد و برای کاربران داخل اپ فعال است.';
            if (strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true, 'message' => $msg, 'version' => $verName, 'version_code' => $verCode], JSON_UNESCAPED_UNICODE);
                exit;
            }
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
} catch (RuntimeException $re) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $msgType = 'err';
    $msg = $re->getMessage();
    if (strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => $msg], JSON_UNESCAPED_UNICODE);
        exit;
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $msgType = 'err';
    $msg = 'عملیات انجام نشد. جدول‌ها، دامنه و مجوز کلید پنل را بررسی کنید.';
    if (strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => $msg], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$verFile = __DIR__ . '/version.json';
$currentRelease = is_file($verFile) ? (json_decode((string)@file_get_contents($verFile), true) ?: []) : [];
$apkFile = __DIR__ . '/Asamping.apk';
$apkExists = is_file($apkFile);
$apkSizeMb = $apkExists ? round((float)@filesize($apkFile) / 1048576, 2) : 0.0;
$apkUpdated = $apkExists ? (function_exists('toJalali') ? toJalali((int)@filemtime($apkFile)) : gmdate('Y-m-d H:i', (int)@filemtime($apkFile))) : '—';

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
        $where .= ' AND (u.username LIKE ? OR u.mobile LIKE ? OR s.service_code LIKE ? OR s.vpn_username LIKE ? OR d.device_name LIKE ?)';
        $params = [$like, $like, $like, $like, $like];
    }

    try {
        $st = db()->prepare(
            'SELECT d.id, d.device_name, d.device_os, d.app_version, d.last_seen_at, d.expires_at, s.service_code, s.vpn_username, u.username, u.mobile ' .
            'FROM ap_purchase_devices d ' .
            'JOIN services s ON d.service_id = s.id AND d.user_id = s.user_id ' .
            'JOIN users u ON u.id = d.user_id ' .
            $where . ' ORDER BY d.last_seen_at DESC LIMIT 150'
        );
        $st->execute($params);
        $devices = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $ignored) {
        $fallbackWhere = 'WHERE d.revoked_at IS NULL AND d.expires_at > NOW()';
        $fallbackParams = [];
        if ($search !== '') {
            $like = '%' . $search . '%';
            $fallbackWhere .= ' AND (u.username LIKE ? OR s.service_code LIKE ? OR d.device_name LIKE ?)';
            $fallbackParams = [$like, $like, $like];
        }
        $st = db()->prepare(
            'SELECT d.id, d.device_name, d.last_seen_at, d.expires_at, s.service_code, u.username ' .
            'FROM ap_purchase_devices d ' .
            'JOIN services s ON d.service_id = s.id AND d.user_id = s.user_id ' .
            'JOIN users u ON u.id = d.user_id ' .
            $fallbackWhere . ' ORDER BY d.last_seen_at DESC LIMIT 150'
        );
        $st->execute($fallbackParams);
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
<title>مدیریت اپلیکیشن AsamPing</title>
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
  input[type=text],input[type=password],input[type=search],input[type=number],input[type=file],textarea{
    width:100%;margin-top:5px;padding:11px 13px;border-radius:12px;color:var(--text);
    background:#0c0820;border:1px solid rgba(147,51,234,.45);font-family:inherit;font-size:14px;
  }
  .grid-3{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px}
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
    <div class="brand"><div class="mark">A</div><span>مدیریت AsamPing</span></div>
    <nav class="nav">
      <a href="feature_admin.php">مدیریت امکانات</a>
      <a href="messages47.php">پیام‌های داخل اپ</a>
      <a href="unlimited_admin.php">پلن چندکاربره</a>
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

  <section class="card" style="border-color:rgba(34,211,238,.55)">
    <h2>آپلود و انتشار نسخه جدید اپلیکیشن (بروزرسانی داخل اپ)</h2>
    <p>
      نسخه فعلی ثبت‌شده: <b style="color:var(--cyan)" dir="ltr">v<?=e((string)($currentRelease['version'] ?? '0.3'))?> (<?=(int)($currentRelease['version_code'] ?? 3)?>)</b>
      · فایل <b dir="ltr">Asamping.apk</b>:
      <?php if ($apkExists): ?>
        <b style="color:var(--ok)"><?=e((string)$apkSizeMb)?> MB</b> (آخرین آپلود: <bdi><?=e($apkUpdated)?></bdi>)
      <?php else: ?>
        <b style="color:var(--err)">هنوز آپلود نشده</b>
      <?php endif ?>
    </p>
    <form id="releaseUploadForm" method="post" enctype="multipart/form-data" autocomplete="off">
      <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
      <input type="hidden" name="upload_release" value="1">
      <div class="grid-3">
        <label>شماره نسخه (مثال: 0.4)
          <input name="rel_version" type="text" dir="ltr" required value="<?=e((string)($currentRelease['version'] ?? '0.3'))?>">
        </label>
        <label>کد عددی نسخه (version_code)
          <input name="rel_version_code" type="number" min="1" dir="ltr" required value="<?=(int)($currentRelease['version_code'] ?? 3)?>">
        </label>
        <label>حداقل نسخه مجاز (اجباری)
          <input name="rel_min_code" type="number" min="1" dir="ltr" value="<?=(int)($currentRelease['min_supported_code'] ?? 1)?>">
        </label>
      </div>
      <label>تغییرات نسخه جدید (در پنجره بروزرسانی اپ نمایش داده می‌شود)
        <textarea name="rel_notes" rows="2" maxlength="600" placeholder="بهبود سرعت، رفع خطاها و..."><?=e((string)($currentRelease['notes'] ?? ''))?></textarea>
      </label>
      <label>فایل APK جدید (اختیاری اگر فقط متن/شماره نسخه را ویرایش می‌کنید)
        <input id="apkFileInput" name="apk_file" type="file" accept=".apk,application/vnd.android.package-archive">
      </label>
      <div id="uploadProgressBox" style="display:none;margin:12px 0 14px;padding:12px 14px;border-radius:14px;background:#0b071e;border:1px solid rgba(34,211,238,.45)">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;font-size:13px;margin-bottom:8px;flex-wrap:wrap">
          <span id="uploadStatusText" style="color:var(--cyan);font-weight:700">در حال آماده‌سازی آپلود...</span>
          <span id="uploadPercentText" dir="ltr" style="color:var(--text);font-weight:800;font-family:ui-monospace,monospace">0%</span>
        </div>
        <div style="height:10px;border-radius:999px;background:rgba(255,255,255,.1);overflow:hidden">
          <div id="uploadProgressBar" style="width:0%;height:100%;border-radius:999px;background:linear-gradient(90deg,#7C3AED,#C026FF,#22D3EE);transition:width .18s ease"></div>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:11.5px;color:var(--muted);margin-top:6px" dir="ltr">
          <span id="uploadBytesText">0 MB / 0 MB</span>
          <span id="uploadSpeedText">—</span>
        </div>
      </div>
      <div id="uploadResultMsg" style="display:none;margin:10px 0" class="alert"></div>
      <div class="row-actions">
        <button id="uploadSubmitBtn" type="submit" name="upload_release" value="1">آپلود و انتشار بروزرسانی</button>
        <a href="app_download.php" style="color:var(--cyan);font-size:13px;text-decoration:none">مشاهده صفحه دانلود ↗</a>
      </div>
    </form>
    <script>
    (function(){
      var form = document.getElementById('releaseUploadForm');
      if (!form || !window.XMLHttpRequest || !window.FormData) return;
      var box = document.getElementById('uploadProgressBox');
      var bar = document.getElementById('uploadProgressBar');
      var pctEl = document.getElementById('uploadPercentText');
      var stEl = document.getElementById('uploadStatusText');
      var bytesEl = document.getElementById('uploadBytesText');
      var speedEl = document.getElementById('uploadSpeedText');
      var btn = document.getElementById('uploadSubmitBtn');
      var resEl = document.getElementById('uploadResultMsg');
      function fmtMb(b) { return (b / 1048576).toFixed(2) + ' MB'; }
      form.addEventListener('submit', function(ev){
        ev.preventDefault();
        var fd = new FormData(form);
        var xhr = new XMLHttpRequest();
        var start = Date.now();
        box.style.display = 'block';
        resEl.style.display = 'none';
        bar.style.width = '0%';
        pctEl.textContent = '0%';
        stEl.textContent = 'در حال آپلود فایل...';
        stEl.style.color = '#22D3EE';
        bytesEl.textContent = '0 MB / ...';
        speedEl.textContent = '—';
        btn.disabled = true;
        var origBtn = btn.textContent;
        btn.textContent = 'در حال آپلود...';
        xhr.open('POST', window.location.href, true);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.upload.addEventListener('progress', function(e){
          if (!e.lengthComputable) return;
          var pct = Math.min(100, Math.round((e.loaded / e.total) * 100));
          bar.style.width = pct + '%';
          pctEl.textContent = pct + '%';
          bytesEl.textContent = fmtMb(e.loaded) + ' / ' + fmtMb(e.total);
          var elapsed = Math.max(0.2, (Date.now() - start) / 1000);
          var mbps = (e.loaded / 1048576) / elapsed;
          speedEl.textContent = mbps.toFixed(2) + ' MB/s';
          if (pct >= 100) {
            stEl.textContent = 'آپلود تمام شد؛ در حال پردازش و ذخیره روی سرور...';
          } else {
            stEl.textContent = 'در حال آپلود فایل... (' + pct + '%)';
          }
        });
        xhr.addEventListener('load', function(){
          btn.disabled = false;
          btn.textContent = origBtn;
          try {
            var data = JSON.parse(xhr.responseText);
            if (xhr.status >= 200 && xhr.status < 300 && data && data.ok) {
              bar.style.width = '100%';
              pctEl.textContent = '100%';
              stEl.textContent = '✓ آپلود با موفقیت انجام شد!';
              stEl.style.color = '#34D399';
              resEl.className = 'alert alert-ok';
              resEl.textContent = data.message || 'بروزرسانی با موفقیت ثبت شد.';
              resEl.style.display = 'block';
              setTimeout(function(){ window.location.reload(); }, 1500);
              return;
            }
            stEl.textContent = 'خطا در آپلود';
            stEl.style.color = '#FB7185';
            resEl.className = 'alert alert-err';
            resEl.textContent = (data && data.message) ? data.message : 'آپلود ناموفق بود.';
            resEl.style.display = 'block';
          } catch (err) {
            stEl.textContent = 'خطا در پاسخ سرور';
            stEl.style.color = '#FB7185';
            resEl.className = 'alert alert-err';
            resEl.textContent = 'آپلود انجام نشد (ممکن است محدودیت حجم PHP هاست کمتر از حجم APK باشد).';
            resEl.style.display = 'block';
          }
        });
        xhr.addEventListener('error', function(){
          btn.disabled = false;
          btn.textContent = origBtn;
          stEl.textContent = 'خطای اتصال به سرور';
          stEl.style.color = '#FB7185';
          resEl.className = 'alert alert-err';
          resEl.textContent = 'ارتباط با سرور قطع شد؛ اینترنت و حجم فایل را بررسی کنید.';
          resEl.style.display = 'block';
        });
        xhr.send(fd);
      });
    })();
    </script>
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
      <input type="search" name="q" value="<?=e($search)?>" placeholder="جستجو با شماره تماس، نام کاربری، نام کانفیگ یا شناسه سرویس..." style="flex:1;margin:0">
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
              <span class="badge">آخرین فعالیت: <?=e(function_exists('toJalali') ? toJalali($d['last_seen_at'] ?? '') : (string)($d['last_seen_at'] ?? ''))?></span>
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
