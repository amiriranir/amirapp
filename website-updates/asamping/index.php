<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/unlimited_lib.php';
$config = getConfig();
$user = currentUser();
$priceGb = $user ? pricePerGb($user) : pricePerGb(null);
$hasPrivateAccess = true;
$buyUrl = $user ? 'purchase.php' : 'register.php';
$unlimitedPlans = ulActivePlans();

$plans = [
  ['name' => 'نقره‌ای', 'en' => 'Silver', 'gb' => 20, 'users' => 2, 'icon' => '◎'],
  ['name' => 'طلایی', 'en' => 'Gold', 'gb' => 30, 'users' => 3, 'icon' => '♛', 'featured' => true],
  ['name' => 'پلاتینیوم', 'en' => 'Platinum', 'gb' => 40, 'users' => 4, 'icon' => '▣'],
  ['name' => 'الماسی', 'en' => 'Diamond', 'gb' => 50, 'users' => 5, 'icon' => '◇'],
  ['name' => 'اگزوتیک', 'en' => 'Exotic', 'gb' => 100, 'users' => 5, 'icon' => '✦'],
];
$minGb = max(1, (int)($config[isPrivilegedUser($user) ? 'min_gb_rep' : 'min_gb_public'] ?? 25));
foreach ($plans as &$p) { $p['gb']=max($minGb,$p['gb']); } unset($p);
function planPrice(int $gb, int $rate): int {
  return $gb * $rate;
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#050505">
<title>AsamPing — پینگ کمتر برای بازی آنلاین</title>
<meta name="description" content="AsamPing سرویس کاهش تأخیر برای بازی‌های آنلاین است. اتصال پایدارتر روی گوشی و سیستم، با پلن‌های شفاف و پشتیبانی واقعی.">
<meta name="robots" content="index, follow">
<link rel="canonical" href="https://asamping.ir/asamping/">
<meta property="og:type" content="website">
<meta property="og:locale" content="fa_IR">
<meta property="og:site_name" content="AsamPing">
<meta property="og:title" content="AsamPing — پینگ کمتر برای بازی آنلاین">
<meta property="og:description" content="اتصال پایدارتر و پینگ کمتر برای بازی آنلاین؛ پلن‌های شفاف و پشتیبانی واقعی.">
<meta property="og:url" content="https://asamping.ir/asamping/">
<meta property="og:image" content="https://asamping.ir/asamping/hero-purple.webp">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="AsamPing — پینگ کمتر برای بازی آنلاین">
<meta name="twitter:description" content="اتصال پایدارتر و پینگ کمتر برای بازی آنلاین.">
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "Organization",
  "name": "AsamPing",
  "alternateName": ["آسام پینگ", "اسام پینگ"],
  "url": "https://asamping.ir/asamping/",
  "logo": "https://asamping.ir/asamping/logo.jpg",
  "description": "سرویس کاهش پینگ برای بازی‌های آنلاین"
}
</script>
<link rel="stylesheet" href="style.css">
<style>
:root{
  --bg:#050505; --card:#0c0c0e; --line:rgba(255,255,255,.12);
  --text:#f5f5f7; --muted:#9a9aa3;
}
*{box-sizing:border-box}
body{
  margin:0; background:#030303; color:var(--text); font-family:Vazirmatn,Tahoma,sans-serif;
  background-image:
    radial-gradient(ellipse 80% 50% at 20% 10%, rgba(80,140,200,.14), transparent 55%),
    radial-gradient(ellipse 60% 40% at 85% 70%, rgba(100,100,120,.1), transparent 50%);
  overflow-x:hidden;
}
a{color:inherit;text-decoration:none}
.shell{max-width:1100px;margin:0 auto;padding:0 18px}
.nav{
  display:flex;align-items:center;justify-content:space-between;gap:12px;
  margin:14px auto 0;padding:10px 18px;border:1px solid var(--line);border-radius:40px;
  background:rgba(10,10,12,.88);backdrop-filter:blur(16px);position:sticky;top:10px;z-index:30;
}
.brand{display:flex;align-items:center;gap:8px;font-weight:900;font-size:18px}
.brand img{height:32px;width:auto;border-radius:6px}
.nav-links{display:flex;gap:22px;font-size:14px;color:#d0d0d6}
.nav-links a:hover{color:#fff}
.nav-actions{display:flex;align-items:center;gap:8px}
.badge-safe{font-size:12px;color:#ccc;display:flex;align-items:center;gap:4px}
.btn{
  display:inline-flex;align-items:center;justify-content:center;gap:6px;
  border-radius:24px;padding:10px 18px;font-size:14px;font-weight:700;border:1px solid transparent;cursor:pointer;
}
.btn-outline{border-color:var(--line);background:transparent;color:#fff}
.btn-solid{background:#fff;color:#0a0a0a;border-color:#fff}
.btn-block{width:100%}
.hero{
  display:grid;grid-template-columns:1.05fr .95fr;gap:20px;align-items:center;
  min-height:420px;padding:36px 0 28px;
}
.hero-copy{order:2}
.hero-visual{order:1}
.hero h1{
  font-size:clamp(40px,7vw,64px);line-height:1.25;margin:0 0 14px;font-weight:900;letter-spacing:-1px;
}
.hero h1 .line2{display:block}
.hero .lead{font-size:17px;line-height:2;color:#c4c4ca;max-width:440px;margin:0 0 22px}
.hero-actions{display:flex;flex-wrap:wrap;gap:10px}
.hero-visual{position:relative;display:flex;align-items:center;justify-content:center;min-height:340px}
.hero-visual img{
  width:min(100%,480px);height:auto;max-height:380px;object-fit:contain;
  filter:drop-shadow(0 24px 48px rgba(0,0,0,.7));border-radius:12px;
}
.feats{
  display:grid;grid-template-columns:repeat(4,1fr);gap:0;
  border:1px solid var(--line);border-radius:22px;background:rgba(255,255,255,.04);
  margin:8px 0 36px;overflow:hidden;
}
.feat{
  display:flex;align-items:center;justify-content:center;gap:10px;
  padding:18px 12px;border-left:1px solid var(--line);font-size:15px;font-weight:700;
}
.feat:last-child{border-left:0}
.feat span{font-size:18px}
.sec-head{text-align:center;margin:10px 0 22px}
.sec-head h2{font-size:clamp(26px,4.5vw,36px);margin:0 0 10px;font-weight:900}
.sec-head p{margin:0;color:var(--muted);font-size:17px;line-height:1.8}
.plans{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:16px}
.plans-row2{display:grid;grid-template-columns:repeat(2,minmax(0,320px));gap:14px;justify-content:center;margin-bottom:40px}
.plan{
  background:linear-gradient(180deg,#121214,#0a0a0c);border:1px solid var(--line);
  border-radius:20px;padding:20px 18px;display:flex;flex-direction:column;gap:10px;position:relative;transition:.2s;
}
.plan:hover{border-color:rgba(255,255,255,.28);transform:translateY(-2px)}
.plan.featured{border-color:rgba(180,200,255,.45);box-shadow:0 0 28px rgba(120,160,255,.12)}
.plan-top{display:flex;align-items:flex-start;justify-content:space-between;gap:8px}
.plan-top h3{margin:0;font-size:20px}
.plan-top .en{font-size:13px;color:var(--muted);margin-top:2px}
.plan-ico{font-size:24px;opacity:.9}
.plan-price{margin:6px 0 4px}
.plan-price strong{font-size:36px;font-weight:900;letter-spacing:-1px}
.plan-price span{font-size:14px;color:var(--muted);margin-right:4px}
.plan ul{list-style:none;margin:0;padding:0;display:grid;gap:10px;flex:1}
.plan li{display:flex;align-items:center;gap:8px;font-size:15px;color:#d6d6dc}
.plan li i{font-style:normal;width:18px;text-align:center;opacity:.85}
.plan .btn{margin-top:8px;font-size:14px;padding:11px 14px}
.why{margin:30px 0 40px}
.why-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
.why-card{border:2px solid var(--line);border-radius:18px;padding:22px;background:rgba(255,255,255,.03)}
.why-card .ico{font-size:28px}
.why-card h3{margin:10px 0 8px;font-size:18px}
.why-card p{margin:0;font-size:15px;color:var(--muted);line-height:1.9}
.cta{
  text-align:center;border:1px solid var(--line);border-radius:24px;padding:28px 18px;
  background:radial-gradient(ellipse at 50% 0,rgba(255,255,255,.08),transparent 60%),#0c0c0e;margin-bottom:36px;
}
.cta h2{margin:0 0 8px;font-size:24px}
.cta p{margin:0 0 16px;color:var(--muted);font-size:15px}
.footer{text-align:center;padding:10px 0 36px;color:#777;font-size:13px}
.footer .brand{justify-content:center;margin-bottom:6px}
@media(max-width:900px){
  .hero{grid-template-columns:1fr;text-align:center}
  .hero-copy{order:1}.hero-visual{order:2;min-height:260px}
  .hero .lead{margin-left:auto;margin-right:auto}
  .hero-actions{justify-content:center}
  .plans{grid-template-columns:1fr 1fr}
  .plans-row2{grid-template-columns:1fr 1fr}
  .why-grid{grid-template-columns:1fr}
  .feats{grid-template-columns:1fr 1fr}
  .feat{border-left:0;border-bottom:1px solid var(--line)}
  .feat:nth-child(odd){border-left:1px solid var(--line)}
}
@media(max-width:560px){
  .nav{flex-wrap:wrap;border-radius:18px}
  .nav-links{order:3;width:100%;justify-content:center;border-top:1px solid var(--line);padding-top:8px;font-size:13px;gap:16px}
  .badge-safe{display:none}
  .plans,.plans-row2{grid-template-columns:1fr}
  .hero h1{font-size:36px}
  .hero .lead{font-size:15px}
  .feat{font-size:13px;padding:14px 8px}
  .plan-price strong{font-size:30px}
  .plan li{font-size:14px}
}

body{background:#08070b}.shell{max-width:1480px;padding:0 4%}.nav{margin:0 auto;border:0;border-bottom:1px solid #29242e;border-radius:0;top:0;padding:14px 0;background:#08070b}.badge-safe{display:none}.btn{border-radius:12px}.btn-solid{background:linear-gradient(110deg,#9235ed,#6413cf);border-color:#a64cf2;color:white}.hero{grid-template-columns:1fr 1fr;min-height:460px;gap:5%;padding:35px 0}.hero-copy{order:1}.hero-visual{order:2}.hero-visual img{width:100%;max-height:none;filter:none}.hero h1 .line2{color:#a13af2}.hero h1{font-size:clamp(42px,6vw,80px)}.plans{grid-template-columns:repeat(5,minmax(0,1fr));direction:ltr;gap:16px}.plan{direction:rtl;text-align:center;align-items:center;padding:20px 12px;background:#111015}.plan .rank{object-fit:contain}.plan h3{font-size:23px}.plan p{color:#c6becd;font-size:14px}.plan strong{font-size:15px}.plan.featured{border-color:#9349db;box-shadow:0 0 25px #7524b62c}.plan .btn{border-color:#a34ee8;margin-top:auto}.feats{margin-top:32px}.nav-links a:first-child{color:#b56cff}.sec-head p{font-size:14px}.btn:focus-visible,a:focus-visible{outline:3px solid #cfa0ff;outline-offset:3px}@media(max-width:900px){.hero{grid-template-columns:1fr;min-height:0;text-align:center}.hero-visual img{max-width:580px}.plans{grid-template-columns:repeat(2,minmax(0,1fr))}.hero-actions{justify-content:center}}@media(max-width:560px){.nav{flex-wrap:wrap}.nav-links{overflow-x:auto;justify-content:flex-start;white-space:nowrap}.plans{gap:10px}.plan{padding:12px 8px}.plan h3{font-size:19px}.hero h1{font-size:44px}.hero-visual{min-height:0}.hero{padding:24px 0}.nav-actions .btn{padding:7px 10px}}
</style>
<link rel="stylesheet" href="purple-global.css?v=7">
<link rel="stylesheet" href="purple-ui.css?v=7"><link rel="stylesheet" href="premium.css?v=7"><link rel="stylesheet" href="layout-v7.css?v=20261221"><link rel="stylesheet" href="design45.css?v=45">
</head>
<body class="ap-index">
<div class="shell">
  <header class="nav">
    <a class="brand" href="index.php"><img src="<?= e(asset_url('assets/v3/mark.webp')) ?>" alt="AsamPing" width="32" height="32"><span>AsamPing</span></a>
    <nav class="nav-links">
      <a href="#home">خانه</a>
      <a href="#plans">تعرفه‌ها</a>
      <a href="#why">راهنما</a>
      <a href="#support">پشتیبانی</a>
    </nav>
    <div class="nav-actions">
      <span class="badge-safe">✓ امن و مطمئن</span>
      <?php if ($user): ?>
        <a class="btn btn-outline" href="dashboard.php">پنل کاربری</a>
      <?php else: ?>
        <a class="btn btn-outline" href="login.php">ورود</a>
        <a class="btn btn-solid" href="register.php">ثبت‌نام</a>
      <?php endif; ?>
    </div>
  </header>

  <main>
    <section class="hero" id="home">
      <div class="hero-copy">
        <h1>پینگ کمتر<br><span class="line2">بازی بهتر</span></h1>
        <p class="lead">با سرویس کاهش پینگ AsamPing، اتصال پایدارتر و تجربه روان‌تری در بازی‌های آنلاین داشته باشید.</p>
        <div class="hero-actions">
          <a class="btn btn-solid" href="<?= e($buyUrl) ?>">خرید سرویس</a>
        </div>
      </div>
 
      <div class="hero-visual">
        <img src="hero-purple.webp" alt="AsamPing" width="745" height="495" loading="eager">
      </div>
    </section>

    <section id="plans">
      <div class="sec-head plan-heading">
        <h2>تعرفه‌ها</h2>
        <p>پلن مناسب خود را انتخاب کنید</p>
      </div>
      <div class="plans">
        <?php foreach ($plans as $plan): ?>
        <article class="plan <?= $plan['en']==='Diamond'?'featured':'' ?>">
          <img class="rank" src="<?= e('products/badge-'.strtolower($plan['en']).'.webp') ?>" alt="" width="104" height="78" loading="lazy">
          <h3><?= e($plan['en']) ?></h3>
          <p><?= e($plan['name']) ?> · <?= (int)$plan['gb'] ?> گیگابایت</p>
          <strong><?= number_format(planPrice((int)$plan['gb'],$priceGb)) ?> تومان</strong>
          <a class="btn btn-outline btn-block" href="<?= e($buyUrl.'?gb='.(int)$plan['gb']) ?>">خرید پلن</a>
        </article>
        <?php endforeach; ?>
      </div>
    </section>

    <?php if (!empty($unlimitedPlans)): ?>
    <section id="unlimited-plans" style="margin-top:26px">
      <div class="sec-head plan-heading">
        <h2>اشتراک‌های نامحدود</h2>
        <p>مخصوص اپلیکیشن AsamPing با ظرفیت مشخص کاربر</p>
      </div>
      <div class="plans">
        <?php foreach ($unlimitedPlans as $ulPlan): ?>
        <article class="plan featured">
          <h3><?=(int)$ulPlan['seats']?> کاربره</h3>
          <p>نامحدود · <?=(int)$ulPlan['months']?> ماهه</p>
          <strong><?=number_format((int)$ulPlan['price'])?> تومان</strong>
          <a class="btn btn-outline btn-block" href="<?=e($buyUrl.'#unlimited')?>">خرید اشتراک</a>
        </article>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>
    

    <section class="why" id="why">
      <div class="sec-head">
        <h2>چرا AsamPing؟</h2>
        <p>سرویس ساده، پایدار و مناسب بازی آنلاین</p>
      </div>
      <div class="why-grid">
        <article class="why-card">
          <div class="ico">⚡</div>
          <h3>پینگ کمتر، بازی روان‌تر</h3>
          <p>مسیر اتصال بهینه‌شده برای کاهش تأخیر در بازی‌های آنلاین.</p>
        </article>
        <article class="why-card">
          <div class="ico">🛡</div>
          <h3>امن و پایدار</h3>
          <p>مدیریت ساده اشتراک از پنل کاربری با اتصال امن و پایدار.</p>
        </article>
        <article class="why-card" id="support">
          <div class="ico">🎧</div>
          <h3>پشتیبانی</h3>
          <p>در صورت نیاز از طریق تیکت با پشتیبانی در ارتباط باشید.</p>
          <a class="btn btn-outline" href="dashboard.php?tab=support">ثبت تیکت</a>
        </article>
      </div>
    </section>

    <div class="cta">
      <h2>آماده شروع هستید؟</h2>
      <p>حساب کاربری بسازید و پلن مورد نظر خود را فعال کنید.</p>
      <a class="btn btn-solid" href="<?= e($buyUrl) ?>">شروع استفاده از AsamPing</a>
    </div>
  </main>

  <?php require __DIR__ . '/ui-footer.php'; ?>
</div>
<script src="purple-ui.js?v=7" defer></script></body>
</html>