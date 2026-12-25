<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/helpers.php';
$config = getConfig();
$user = currentUser();
$priceGb = pricePerGb($user);
$plans = [
  ['slug' => 'silver',   'name' => 'نقره‌ای',   'gb' => 20,  'users' => 2, 'image' => 'products/vpn-silver.jpg'],
  ['slug' => 'gold',     'name' => 'طلایی',     'gb' => 30,  'users' => 3, 'image' => 'products/vpn-gold.jpg'],
  ['slug' => 'platinum', 'name' => 'پلاتینیوم', 'gb' => 40,  'users' => 4, 'image' => 'products/vpn-platinum.jpg'],
  ['slug' => 'diamond',  'name' => 'الماسی',    'gb' => 50,  'users' => 5, 'image' => 'products/vpn-diamond.jpg'],
  ['slug' => 'exotic',   'name' => 'اگزوتیک',   'gb' => 100, 'users' => 5, 'image' => 'products/vpn-exotic.jpg'],
];
$minGb = max(1, (int)($config[isPrivilegedUser($user) ? 'min_gb_rep' : 'min_gb_public'] ?? 25));
foreach ($plans as &$entry) { $entry['gb'] = max($minGb, $entry['gb']); } unset($entry);
function planPrice(int $gb, int $rate): int { return $gb * $rate; }
$title = 'پلن‌های کاهش پینگ';
$desc = 'سرویس گیمینگ AsamPing برای بازی آنلاین و اتصال پایدار.';
$banner = 'products/cat-vpn.jpg';
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | AsamPing</title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="https://asamping.ir/asamping/category.php?cat=vpn">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:image" content="https://asamping.ir/asamping/<?= e($banner) ?>">
<link rel="stylesheet" href="assets-market.css">
<link rel="stylesheet" href="purple-global.css?v=7">
<link rel="stylesheet" href="purple-ui.css?v=7"><link rel="stylesheet" href="premium.css?v=7"><link rel="stylesheet" href="layout-v7.css?v=20261221"><link rel="stylesheet" href="design45.css?v=45">
</head>
<body class="ap-category">
<header class="nav">
  <div class="container nav-inner">
    <a class="brand" href="index.php"><img src="<?= e(asset_url('assets/v3/mark.webp')) ?>" alt="AsamPing" width="36" height="36"><span>AsamPing</span></a>
    <nav class="nav-links">
      <a href="index.php">خانه</a>
      <a class="active" href="category.php?cat=vpn">تعرفه‌ها</a>
      <a href="dashboard.php">حساب کاربری</a>
    </nav>
  </div>
</header>
<main class="section">
  <div class="container">
    <div class="cat" style="min-height:180px;margin-bottom:22px">
      <img src="<?= e(asset_url($banner)) ?>" alt="<?= e($title) ?>">
      <div class="shade"></div>
      <div class="txt">
        <h1 style="margin:0 0 6px;font-size:1.8rem"><?= e($title) ?></h1>
        <p style="margin:0"><?= e($desc) ?></p>
      </div>
    </div>
    <div id="catalog-grid" class="grid">
      <?php foreach ($plans as $plan): $price = planPrice((int)$plan['gb'], $priceGb); ?>
        <article class="product">
          <a class="thumb" href="product.php?slug=<?= e($plan['slug']) ?>">
            <img src="<?= e(asset_url($plan['image'])) ?>" alt="<?= e($plan['name']) ?>" loading="lazy">
          </a>
          <div class="body">
            <div class="brand">AsamPing</div>
            <h3><?= e($plan['name']) ?></h3>
            <p class="desc"><?= (int)$plan['gb'] ?> گیگابایت · <?= (int)$plan['users'] ?> کاربر</p>
            <div class="price-row"><div class="price"><?= number_format($price) ?> <small>تومان / ماه</small></div></div>
            <a class="btn btn-primary btn-block" href="product.php?slug=<?= e($plan['slug']) ?>">مشاهده پلن</a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</main>
<?php require __DIR__ . '/ui-footer.php'; ?>
<script src="purple-ui.js?v=7" defer></script></body>
</html>
