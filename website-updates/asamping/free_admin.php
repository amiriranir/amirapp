<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/web_security.php';
require_once __DIR__ . '/free_lib.php';

webSessionStart();
if (!isAdmin()) {
    header('Location: amir.php');
    exit;
}
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$msg = '';
$msgType = 'ok';
$previewCount = null;

try {
    $current = freeLoadSettings();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        webRequireCsrf();

        if (isset($_POST['toggle_free'])) {
            $newState = ((int)($_POST['new_state'] ?? 0)) === 1;
            $current['enabled'] = $newState;
            freeSaveSettings($current);
            $msg = $newState
                ? 'بخش رایگان فعال شد و در اپلیکیشن نمایش داده می‌شود.'
                : 'بخش رایگان غیرفعال شد و در اپلیکیشن مخفی و قطع گردید.';
        } elseif (isset($_POST['save_free'])) {
            $enabled = isset($_POST['enabled']);
            $title = trim((string)($_POST['title'] ?? 'اشتراک رایگان'));
            $notice = trim((string)($_POST['notice'] ?? ''));
            $disabledMsg = trim((string)($_POST['disabled_msg'] ?? 'بخش رایگان در حال حاضر غیرفعال است.'));
            $subUrl = trim((string)($_POST['sub_url'] ?? ''));
            $linksRaw = (string)($_POST['links_raw'] ?? '');

            if ($subUrl !== '' && !freeIsSafePublicHttpsUrl($subUrl)) {
                throw new RuntimeException('لینک اشتراک باید یک آدرس HTTPS عمومی و معتبر باشد.');
            }
            $links = freeNormalizeLinks($linksRaw);

            $updated = [
                'enabled' => $enabled,
                'title' => $title !== '' ? $title : 'اشتراک رایگان',
                'notice' => $notice,
                'disabled_msg' => $disabledMsg !== '' ? $disabledMsg : 'بخش رایگان در حال حاضر غیرفعال است.',
                'sub_url' => $subUrl,
                'links' => $links,
            ];
            freeSaveSettings($updated);
            $current = freeLoadSettings();
            $msg = 'تنظیمات بخش رایگان ذخیره شد (' . count($links) . ' لینک مستقیم معتبر).';
        } elseif (isset($_POST['test_free'])) {
            freeClearCache();
            $found = freeGetActiveLinks(true);
            $previewCount = count($found);
            $msg = $previewCount > 0
                ? "بررسی انجام شد: تعداد {$previewCount} کانفیگ معتبر آماده اتصال پیدا شد."
                : 'هیچ کانفیگ معتبری (vless:// یا vmess://) یافت نشد. تا زمانی که کانفیگ اضافه نشود بخش رایگان در اپ نمایش داده نمی‌شود.';
            $msgType = $previewCount > 0 ? 'ok' : 'err';
        }
    }
} catch (RuntimeException $re) {
    $msgType = 'err';
    $msg = $re->getMessage();
} catch (Throwable $e) {
    $msgType = 'err';
    $msg = 'خطا در انجام عملیات: ' . $e->getMessage();
}

$current = freeLoadSettings();
$isEnabled = !empty($current['enabled']);
$directCount = count($current['links']);
$updatedLabel = $current['updated_at'] > 0
    ? (function_exists('toJalali') ? toJalali($current['updated_at']) : gmdate('Y-m-d H:i', $current['updated_at']))
    : 'هنوز ثبت نشده';
?>
<!doctype html>
<html dir="rtl" lang="fa">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>مدیریت بخش رایگان AsamPing</title>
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
  .wrap{max-width:860px;margin:0 auto}
  header{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:20px}
  .brand{display:flex;align-items:center;gap:10px;font-weight:800;font-size:18px}
  .mark{
    width:36px;height:36px;border-radius:11px;display:grid;place-items:center;
    background:linear-gradient(135deg,#0891B2,var(--cyan));color:#080619;font-weight:900;
  }
  .nav{display:flex;gap:8px;flex-wrap:wrap}
  .nav a{
    text-decoration:none;color:var(--muted);font-size:12.5px;padding:7px 11px;border-radius:10px;
    border:1px solid rgba(147,51,234,.35);background:rgba(23,17,47,.7);
  }
  .nav a:hover{color:var(--text);border-color:var(--cyan)}
  .card{
    background:rgba(23,17,47,.9);border:1px solid rgba(147,51,234,.45);border-radius:20px;
    padding:20px;margin-bottom:16px;box-shadow:0 12px 30px rgba(0,0,0,.4);
  }
  .status-banner{
    display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;
    border-color:<?= $isEnabled ? 'rgba(52,211,153,.55)' : 'rgba(251,113,133,.55)' ?>;
  }
  .pill{
    display:inline-flex;align-items:center;gap:7px;padding:6px 14px;border-radius:999px;font-size:13px;font-weight:800;
    background:<?= $isEnabled ? 'rgba(52,211,153,.16)' : 'rgba(251,113,133,.16)' ?>;
    border:1px solid <?= $isEnabled ? 'var(--ok)' : 'var(--err)' ?>;
    color:<?= $isEnabled ? 'var(--ok)' : 'var(--err)' ?>;
  }
  h1{font-size:22px;margin:0 0 12px}
  h2{font-size:16px;margin:0 0 10px}
  p{color:var(--muted);font-size:13px;margin:0 0 12px}
  label{display:block;font-size:13px;color:var(--muted);margin-bottom:12px}
  label.check{display:flex;align-items:center;gap:8px;color:var(--text);font-weight:700;cursor:pointer}
  input[type=text],input[type=url],textarea{
    width:100%;margin-top:5px;padding:11px 13px;border-radius:12px;color:var(--text);
    background:#0c0820;border:1px solid rgba(147,51,234,.45);font-family:inherit;font-size:13.5px;
  }
  textarea{font-family:ui-monospace,Consolas,monospace;font-size:12px;line-height:1.6}
  .row-actions{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
  button{
    padding:10px 18px;border:none;border-radius:12px;cursor:pointer;font-family:inherit;
    font-weight:700;font-size:13.5px;color:#fff;
    background:linear-gradient(90deg,#7C3AED,var(--neon));
  }
  button.ok{background:linear-gradient(90deg,#059669,#10B981)}
  button.danger{background:rgba(251,113,133,.18);border:1px solid var(--err);color:var(--err)}
  button.secondary{background:rgba(34,211,238,.14);border:1px solid rgba(34,211,238,.5);color:var(--cyan)}
  .alert{padding:11px 14px;border-radius:12px;margin-bottom:14px;font-size:13px}
  .alert-ok{background:rgba(52,211,153,.14);border:1px solid var(--ok);color:var(--ok)}
  .alert-err{background:rgba(251,113,133,.14);border:1px solid var(--err);color:var(--err)}
</style>
</head>
<body>
<div class="wrap">
  <header>
    <div class="brand"><div class="mark">F</div><span>بخش رایگان AsamPing</span></div>
    <nav class="nav">
      <a href="admin.php">پنل مدیریت جدید</a>
      <a href="app_admin.php">مدیریت اپلیکیشن</a>
      <a href="unlimited_admin.php">پلن چندکاربره</a>
      <a href="feature_admin.php">مدیریت امکانات</a>
      <a href="amir.php">پنل اصلی ←</a>
    </nav>
  </header>

  <h1>مدیریت و فعال/غیرفعال‌سازی بخش رایگان</h1>

  <?php if ($msg !== ''): ?>
    <div class="alert <?= $msgType === 'err' ? 'alert-err' : 'alert-ok' ?>"><?=e($msg)?></div>
  <?php endif ?>

  <section class="card status-banner">
    <div>
      <div class="pill"><?= $isEnabled ? '● بخش رایگان فعال است' : '● بخش رایگان غیرفعال است' ?></div>
      <p style="margin:8px 0 0">
        کانفیگ‌های مستقیم ثبت‌شده: <b style="color:var(--cyan)"><?=$directCount?></b>
        · آخرین ویرایش: <bdi><?=e($updatedLabel)?></bdi>
      </p>
    </div>
    <form method="post">
      <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
      <input type="hidden" name="toggle_free" value="1">
      <input type="hidden" name="new_state" value="<?= $isEnabled ? '0' : '1' ?>">
      <?php if ($isEnabled): ?>
        <button type="submit" class="danger">غیرفعال کردن بخش رایگان</button>
      <?php else: ?>
        <button type="submit" class="ok">فعال کردن بخش رایگان</button>
      <?php endif ?>
    </form>
  </section>

  <section class="card">
    <h2>تنظیمات و کانفیگ‌های بخش رایگان</h2>
    <p>
      وقتی بخش رایگان فعال باشد و حداقل یک کانفیگ معتبر (<b>vless://</b> یا <b>vmess://</b>) ثبت شده باشد، کارت «اشتراک رایگان» داخل اپلیکیشن ظاهر می‌شود و کاربران بدون نیاز به کد فعال‌سازی می‌توانند متصل شوند. با غیرفعال کردن، فوراً از اپ مخفی و اتصال رایگان قطع می‌شود.
    </p>
    <form method="post" autocomplete="off">
      <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
      <input type="hidden" name="save_free" value="1">
      <label class="check">
        <input type="checkbox" name="enabled" value="1" <?= $isEnabled ? 'checked' : '' ?>>
        بخش رایگان فعال باشد
      </label>
      <label>عنوان بخش رایگان در اپ
        <input type="text" name="title" maxlength="80" value="<?=e($current['title'])?>">
      </label>
      <label>لینک اشتراک HTTPS (اختیاری — برای دریافت خودکار کانفیگ‌های رایگان)
        <input type="url" name="sub_url" dir="ltr" placeholder="https://sub.example.com/..." value="<?=e($current['sub_url'])?>">
      </label>
      <label>کانفیگ‌های مستقیم رایگان (هر خط یک لینک vless:// یا vmess:// — حداکثر ۲۰ عدد)
        <textarea name="links_raw" rows="7" dir="ltr" placeholder="vless://...&#10;vmess://..."><?=e(implode("\n", $current['links']))?></textarea>
      </label>
      <label>پیام اختیاری هنگام فعال بودن بخش رایگان (نمایش در اعلان اپ)
        <input type="text" name="notice" maxlength="260" value="<?=e($current['notice'])?>" placeholder="مثال: سرعت سرورهای رایگان محدود است.">
      </label>
      <label>پیام نمایشی هنگام غیرفعال بودن بخش رایگان
        <input type="text" name="disabled_msg" maxlength="260" value="<?=e($current['disabled_msg'])?>">
      </label>
      <div class="row-actions">
        <button type="submit">ذخیره تنظیمات بخش رایگان</button>
        <button type="submit" name="test_free" value="1" class="secondary">بررسی و تست تعداد کانفیگ‌ها</button>
      </div>
    </form>
  </section>
</div>
</body>
</html>
