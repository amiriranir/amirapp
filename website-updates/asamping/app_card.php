<?php
require_once __DIR__ . '/unlimited_lib.php';
$isUnlimitedCard = ulIsUnlimited((string)($appSid ?? ''));
?>
<section class="ap-sub-card" dir="rtl" style="padding:20px;margin:16px 0;background:linear-gradient(135deg,#1f1142,#17112f);border:1px solid rgba(147,51,234,.5);border-radius:18px;color:#F6F4FF;box-shadow:0 10px 28px rgba(0,0,0,.35)">
<?php if ($isUnlimitedCard): ?>
  <p style="color:#E9D5FF;font-size:13.5px;margin:0 0 12px">این اشتراک نامحدود مخصوص اتصال داخل اپلیکیشن است و لینک سابسکرایب ندارد. لطفاً از طریق کد فعال‌سازی متصل شوید.</p>
<?php else: ?>
  <h3 style="margin:0 0 10px;font-size:16px">لینک اشتراک و QR</h3>
  <?php
  $link = trim((string)($appUrl ?? ''));
  if (str_starts_with($link, '/') && !str_starts_with($link, '//')) {
      $link = rtrim((string)($config['base_url'] ?? ''), '/') . $link;
  }
  ?>
  <?php if (preg_match('~^https?://~i', $link)): ?>
    <input readonly dir="ltr" style="width:100%;box-sizing:border-box;padding:10px 12px;border-radius:11px;background:#0b071e;border:1px solid rgba(147,51,234,.45);color:#F6F4FF;margin-bottom:10px" value="<?=e($link)?>" class="ap-sub-link" onclick="this.focus();this.select();">
    <button type="button" class="btn btn-outline ap-copy" data-copy-bound="1" style="border-color:rgba(192,38,255,.55);color:#F6F4FF;min-height:44px;cursor:pointer">کپی لینک اشتراک</button>
    <div class="ap-qr" style="margin:14px auto;text-align:center"></div>
  <?php else: ?>
    <p style="color:#B3B4CF">لینک اشتراک در دسترس نیست.</p>
  <?php endif; ?>
<?php endif; ?>
<?php if (empty($hideActivation)): ?>
  <h3 style="margin:12px 0 10px;font-size:16px">اتصال با اپلیکیشن AsamPing</h3>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="btn btn-primary" href="mobile.php?sid=<?=rawurlencode((string)($appSid ?? ''))?>" style="background:linear-gradient(90deg,#7C3AED,#C026FF);border:none">دریافت کد فعال‌سازی / دستگاه‌ها</a>
    <a class="btn btn-outline" href="app_download.php" style="border-color:rgba(34,211,238,.55);color:#22D3EE">دانلود برنامه اندروید</a>
  </div>
<?php endif; ?>
</section>
<?php if (!$isUnlimitedCard): ?>
<script>
(function(){
  if (window.__apCopyInit) return;
  window.__apCopyInit = true;
  function fallbackCopy(text) {
    try {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.setAttribute('readonly', '');
      ta.style.position = 'fixed';
      ta.style.top = '-9999px';
      ta.style.left = '-9999px';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.focus();
      ta.select();
      ta.setSelectionRange(0, text.length);
      var ok = document.execCommand('copy');
      document.body.removeChild(ta);
      return ok;
    } catch (e) {
      return false;
    }
  }
  function markCopied(btn) {
    var orig = btn.getAttribute('data-orig-label') || 'کپی لینک اشتراک';
    if (!btn.getAttribute('data-orig-label')) btn.setAttribute('data-orig-label', orig);
    btn.textContent = '✓ کپی شد';
    btn.style.borderColor = '#34D399';
    btn.style.color = '#34D399';
    clearTimeout(btn._apCopyTimer);
    btn._apCopyTimer = setTimeout(function(){
      btn.textContent = orig;
      btn.style.borderColor = 'rgba(192,38,255,.55)';
      btn.style.color = '#F6F4FF';
    }, 2200);
  }
  document.addEventListener('click', function(ev){
    var btn = ev.target && ev.target.closest ? ev.target.closest('.ap-copy') : null;
    if (!btn) return;
    var card = btn.closest('.ap-sub-card');
    var input = card ? card.querySelector('.ap-sub-link') : null;
    if (!input || !input.value) return;
    ev.preventDefault();
    var text = input.value;
    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function' && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(function(){
        markCopied(btn);
      }).catch(function(){
        if (fallbackCopy(text)) {
          markCopied(btn);
        } else {
          input.focus();
          input.select();
          input.setSelectionRange(0, text.length);
          btn.textContent = 'متن انتخاب شد؛ دستی کپی کنید';
        }
      });
    } else if (fallbackCopy(text)) {
      markCopied(btn);
    } else {
      input.focus();
      input.select();
      input.setSelectionRange(0, text.length);
      btn.textContent = 'متن انتخاب شد؛ دستی کپی کنید';
    }
  }, true);
})();
</script>
<script src="ap-qr.js?v=42" defer></script>
<?php endif; ?>
