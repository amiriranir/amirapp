<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/access_guard.php';
require_once __DIR__ . '/helpers.php';

if (currentUser() && !isUserDisabled(currentUser())) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
if (isset($_GET['disabled'])) {
    $error = 'حساب کاربری شما غیرفعال شده است. با پشتیبانی تماس بگیرید.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $user = findUserByUsername($username);
    if (!$user || !verifyPassword($password, $user['password_hash'] ?? '')) {
        $error = 'نام کاربری یا رمز عبور اشتباه است.';
    } elseif (isUserDisabled($user)) {
        $error = 'حساب کاربری شما غیرفعال شده است. با پشتیبانی تماس بگیرید.';
    } else {
        loginUser($username);
        header('Location: dashboard.php');
        exit;
    }
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>ورود | AsamPing</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .brand img { height: 30px; }
    .login-box {
      max-width: 380px;
      margin: 56px auto 40px;
      padding: 28px 24px;
    }
    .login-box .logo-wrap {
      text-align: center;
      margin-bottom: 18px;
    }
    .login-box .logo-wrap img {
      height: 52px;
      width: auto;
      object-fit: contain;
    }
    .login-box h1 {
      margin: 0 0 6px;
      font-size: 20px;
      text-align: center;
      font-weight: 800;
      letter-spacing: -.3px;
    }
    .login-box p {
      color: var(--muted);
      margin: 0 0 20px;
      font-size: 13px;
      text-align: center;
    }
    .login-box label { margin-bottom: 5px; }
    .login-box input { margin-bottom: 14px; }
  </style>

<link rel="stylesheet" href="purple-global.css?v=7">
<link rel="stylesheet" href="purple-ui.css?v=7"><link rel="stylesheet" href="premium.css?v=7"><link rel="stylesheet" href="layout-v7.css?v=20261221"><link rel="stylesheet" href="design45.css?v=45">
</head>
<body class="ap-login">
  <header class="topbar">
    <a class="brand" href="index.php"><img src="<?= e(asset_url('assets/v3/mark.webp')) ?>" alt="AsamPing"></a>
      <a class="btn btn-outline" href="register.php">ثبت‌نام</a>
  </header>

  <main class="auth-layout"><section class="auth-content"><div class="login-box">
    <div class="logo-wrap"><img src="<?= e(asset_url('assets/v3/mark.webp')) ?>" alt="AsamPing"></div>
    <h1>ورود به پنل</h1>
    <p>برای مدیریت سرویس‌ها وارد حساب خود شوید.</p>
    <?php if ($error): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <label>نام کاربری</label>
      <input type="text" name="username" required autocomplete="username" placeholder="نام کاربری">
      <label>رمز عبور</label>
      <input type="password" name="password" required autocomplete="current-password" placeholder="رمز عبور">
      <button class="btn btn-primary full" type="submit" style="width:100%">ورود</button>
    </form>
    <p style="margin-top:16px;text-align:center;font-size:13px;color:var(--muted)">حساب ندارید؟ <a href="register.php" style="color:var(--cyan)">ثبت‌نام</a></p>
  </div>
</section></main>
<?php require __DIR__ . '/ui-footer.php'; ?>
<script src="purple-ui.js?v=7" defer></script></body>
</html>
