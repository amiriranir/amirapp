<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/helpers.php';
$config = getConfig();
$user = currentUser();
$priceGb = pricePerGb($user);
$plans = [
  ['slug'=>'silver','name'=>'نقره‌ای','en'=>'Silver','gb'=>20,'users'=>2,'image'=>'products/vpn-silver.jpg'],
  ['slug'=>'gold','name'=>'طلایی','en'=>'Gold','gb'=>30,'users'=>3,'image'=>'products/vpn-gold.jpg'],
  ['slug'=>'platinum','name'=>'پلاتینیوم','en'=>'Platinum','gb'=>40,'users'=>4,'image'=>'products/vpn-platinum.jpg'],
  ['slug'=>'diamond','name'=>'الماسی','en'=>'Diamond','gb'=>50,'users'=>5,'image'=>'products/vpn-diamond.jpg'],
  ['slug'=>'exotic','name'=>'اگزوتیک','en'=>'Exotic','gb'=>100,'users'=>5,'image'=>'products/vpn-exotic.jpg'],
];
$minGb = max(1, (int)($config[isPrivilegedUser($user) ? 'min_gb_rep' : 'min_gb_public'] ?? 25));
foreach ($plans as &$entry) { $entry['gb'] = max($minGb, $entry['gb']); } unset($entry);
function planPrice(int $gb, int $rate): int { return $gb * $rate; }
$slug = strtolower(trim((string)($_GET['slug'] ?? '')));
$plan = null;
foreach ($plans as $p) { if ($p['slug'] === $slug) { $plan = $p; break; } }
if (!$plan) { header('Location: category.php?cat=vpn'); exit; }
$price = planPrice((int)$plan['gb'], $priceGb);
$pageTitle = 'پلن ' . $plan['name'] . ' | AsamPing';
$pageDesc = 'پلن ' . $plan['name'] . ' با ' . $plan['gb'] . ' گیگ ترافیک.';
$canonical = 'https://asamping.ir/asamping/product.php?slug=' . urlencode($plan['slug']);
$img = $plan['image'];
$buy = $user ? ('purchase.php?gb='.(int)$plan['gb']) : ('register.php?next=purchase&gb='.(int)$plan['gb']);
$name = 'پلن ' . $plan['name'];
$absImg = asset_url($img);
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<meta name="description" content="<?= e($pageDesc) ?>">
<link rel="canonical" href="<?= e($canonical) ?>">
<meta property="og:type" content="product">
<meta property="og:title" content="<?= e($pageTitle) ?>">
<meta property="og:image" content="<?= e($absImg) ?>">
<script type="application/ld+json">
{"@context":"https://schema.org","@type":"Product","name":<?= json_encode($name, JSON_UNESCAPED_UNICODE) ?>,"image":[<?= json_encode($absImg) ?>],"description":<?= json_encode($pageDesc, JSON_UNESCAPED_UNICODE) ?>,"offers":{"@type":"Offer","priceCurrency":"IRR","price":"<?= (int)$price ?>0","availability":"https://schema.org/InStock"}}
</script>
<link rel="stylesheet" href="assets-market.css">
<style>
.pwrap{display:grid;grid-template-columns:1fr 1.05fr;gap:24px;padding:28px 0}
.gallery{border-radius:24px;overflow:hidden;border:1px solid var(--line);background:#0b1220}
.gallery img{width:100%;aspect-ratio:1;object-fit:cover}
.buybox{padding:22px;border-radius:24px;border:1px solid var(--line);background:var(--card)}
.buybox h1{margin:0 0 8px;font-size:1.7rem}
@media(max-width:800px){.pwrap{grid-template-columns:1fr}}
</style>
<link rel="stylesheet" href="purple-global.css?v=7">
<link rel="stylesheet" href="purple-ui.css?v=7"><link rel="stylesheet" href="premium.css?v=7"><link rel="stylesheet" href="layout-v7.css?v=20261221"><link rel="stylesheet" href="design45.css?v=45">
</head>
<body class="ap-product">
<header class="nav">
  <div class="container nav-inner">
    <a class="brand" href="index.php"><img src="<?= e(asset_url('assets/v3/mark.webp')) ?>" alt="AsamPing" width="36" height="36"><span>AsamPing</span></a>
    <nav class="nav-links">
      <a href="index.php">خانه</a>
      <a href="category.php?cat=vpn">تعرفه‌ها</a>
      <a href="dashboard.php">حساب کاربری</a>
    </nav>
  </div>
</header>
<main class="container pwrap" itemscope itemtype="https://schema.org/Product">
  <div class="gallery"><img itemprop="image" src="<?= e(asset_url($img)) ?>" alt="<?= e($name) ?>" width="600" height="600"></div>
  <div class="buybox">
    <h1 itemprop="name">پلن <?= e($plan['name']) ?></h1>
    <p style="color:var(--muted)"><?= (int)$plan['gb'] ?> گیگابایت · <?= (int)$plan['users'] ?> کاربر</p>
    <div style="font-size:2rem;font-weight:800"><?= number_format($price) ?> <small style="font-size:.9rem;color:var(--muted)">تومان / ماه</small></div>
    <ul style="padding:0;margin:16px 0;list-style:none">
      <li style="padding:8px 0;border-bottom:1px solid var(--line)">✓ ترافیک <?= (int)$plan['gb'] ?> گیگابایت</li>
      <li style="padding:8px 0;border-bottom:1px solid var(--line)">✓ <?= (int)$plan['users'] ?> کاربر همزمان</li>
      <li style="padding:8px 0;border-bottom:1px solid var(--line)">✓ مناسب بازی آنلاین</li>
    </ul>
    <a class="btn btn-primary btn-block" href="<?= e($buy) ?>">خرید این پلن</a>
  </div>
</main>
<?php require __DIR__ . '/ui-footer.php'; ?>
<script src="purple-ui.js?v=7" defer></script></body>
</html>
