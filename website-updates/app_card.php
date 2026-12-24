<?php
require_once __DIR__ . '/unlimited_lib.php';
$isUnlimitedCard = ulCapacity((string)($appSid ?? '')) > 0;
?>
<section class="ap-sub-card" dir="rtl" style="padding:20px;margin:16px 0;background:linear-gradient(135deg,#1f1142,#17112f);border:1px solid rgba(147,51,234,.5);border-radius:18px;color:#F6F4FF;box-shadow:0 10px 28px rgba(0,0,0,.35)">
<?php if (!$isUnlimitedCard): ?>
  <h3 style="margin:0 0 10px;font-size:16px">لینک اشتراک و QR</h3>
  <?php
  $link = trim((string)($appUrl ?? ''));
  if (str_starts_with($link, '/') && !str_starts_with($link, '//')) {
      $link = rtrim((string)($config['base_url'] ?? ''), '/') . $link;
  }
  ?>
  <?php if (preg_match('~^https?://~i', $link)): ?>
    <input readonly dir="ltr" style="width:100%;box-sizing:border-box;padding:10px 12px;border-radius:11px;background:#0b071e;border:1px solid rgba(147,51,234,.45);color:#F6F4FF;margin-bottom:10px" value="<?=e($link)?>" class="ap-sub-link">
    <button type="button" class="btn btn-outline ap-copy" style="border-color:rgba(192,38,255,.55);color:#F6F4FF">کپی لینک اشتراک</button>
    <div class="ap-qr" style="margin:14px auto;text-align:center"></div>
  <?php else: ?>
    <p style="color:#B3B4CF">لینک اشتراک در دسترس نیست.</p>
  <?php endif; ?>
<?php endif; ?>
<?php if (empty($hideActivation)): ?>
  <h3 style="margin:12px 0 10px;font-size:16px">اتصال با اپلیکیشن AsamPing Pro</h3>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="btn btn-primary" href="mobile.php?sid=<?=rawurlencode((string)($appSid ?? ''))?>" style="background:linear-gradient(90deg,#7C3AED,#C026FF);border:none">دریافت کد فعال‌سازی / دستگاه‌ها</a>
    <a class="btn btn-outline" href="app_download.php" style="border-color:rgba(34,211,238,.55);color:#22D3EE">دانلود اندروید</a>
    <a class="btn btn-outline" href="status.php" style="border-color:rgba(147,51,234,.5);color:#B3B4CF">وضعیت سرور</a>
  </div>
<?php endif; ?>
</section>
<script src="ap-qr.js?v=41" defer></script>
