<?php
declare(strict_types=1);
session_start();
// ثبت‌نام از آدرس اصلی آزاد است؛ ورود و خرید فقط با لینک اختصاصی ممکن است.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/captcha.php';
require_once __DIR__.'/feature43.php';
$phoneEnabled=feature43('phone');if(!feature43('registration')&&!currentUser()){http_response_code(403);exit('ثبت نام موقتاً بسته است.');}

$hasPrivateAccess = true;
if (isset($_GET['gb']) && is_scalar($_GET['gb'])) $_SESSION['signup_gb']=max(1,min(2000,(int)$_GET['gb']));
if ($_SERVER['REQUEST_METHOD'] === 'GET') captchaPrepare(true);
if (!isset($_SESSION['signup_csrf'])) $_SESSION['signup_csrf']=bin2hex(random_bytes(32));

if (currentUser()) {
    // اگر قبلاً وارد شده و دسترسی خصوصی دارد → پنل؛ وگرنه به خانه
    if ($hasPrivateAccess) {
        header('Location: dashboard.php');
    } else {
        header('Location: index.php');
    }
    exit;
}

$error = '';
$ok = '';
if (isset($_GET['need'])) {
    $error = 'برای خرید سرویس ابتدا ثبت‌نام کنید.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['signup_csrf'], $_POST['csrf']) || !captchaVerify()) {
        $error = 'کد امنیتی نامعتبر یا منقضی است؛ در صورت تلاش زیاد پنج دقیقه صبر کنید.';
    } else {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $password2 = (string)($_POST['password2'] ?? '');
    $mobileRaw = trim((string)($_POST['mobile'] ?? ''));
    // Convert Persian/Arabic digits to English
    $mobile = strtr($mobileRaw, [
        '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        ' '=>'','-'=>'',
    ]);

    if (!preg_match('/^[a-zA-Z0-9_]{3,32}$/', $username)) {
        $error = 'نام کاربری باید ۳ تا ۳۲ کاراکتر انگلیسی، عدد یا زیرخط باشد.';
    } elseif ($mobile === '' || !preg_match('/^(09[0-9]{9}|\+989[0-9]{9})$/', $mobile)) {
        $error = 'لطفاً شماره موبایل معتبر وارد کنید (مثال: 09123456789).';
    } elseif (strlen($password) < 6) {
        $error = 'رمز عبور باید حداقل ۶ کاراکتر باشد.';
    } elseif ($password !== $password2) {
        $error = 'تکرار رمز مطابقت ندارد.';
    } elseif (findUserByUsername($username)) {
        $error = 'این نام کاربری قبلاً ثبت شده است.';
    } else {
        try {
            createLocalUser([
                'username' => $username,
                'password_hash' => hashPassword($password),
                'mobile' => $mobile,
                'balance' => 0,
                'created_by' => 'self',
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            loginUser($username);
            $gb=$_SESSION['signup_gb'] ?? null; unset($_SESSION['signup_gb']);
            header('Location: '.($gb ? 'purchase.php?gb='.$gb : 'dashboard.php?welcome=1'));
            exit;
        } catch (Exception $ex) {
            error_log('Registration failed: '.$ex->getMessage());
            $error = 'ثبت‌نام انجام نشد. دوباره تلاش کنید.';
        }
    }
    }
}
captchaPrepare();
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>ثبت‌نام | AsamPing</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .brand img { height: 40px; }
    .box {
      max-width: 400px; margin: 40px auto; padding: 28px;
      background: var(--panel); border-radius: 16px; border: 1px solid var(--line);
    }
    .box h1 { margin: 0 0 6px; font-size: 22px; text-align: center; }
    .box p { color: var(--muted); font-size: 13px; text-align: center; margin: 0 0 18px; }
    label { display: block; font-size: 12px; color: var(--muted); margin: 0 0 5px; }
    input {
      width: 100%; padding: 11px 12px; margin-bottom: 12px; border-radius: 10px;
      border: 1px solid #2a4565; background: #0f1c2e; color: #fff; font-family: Vazirmatn;
    }
    .err { background: #3a1a1a; border: 1px solid #7a3030; color: #ffb4b4; padding: 10px; border-radius: 10px; margin-bottom: 12px; font-size: 13px; }
    .ok { background: #1a3a2a; border: 1px solid #2a7a50; color: #b4ffd0; padding: 10px; border-radius: 10px; margin-bottom: 12px; font-size: 13px; }
  .captcha-panel{display:grid;gap:10px;justify-items:center;padding:12px;background:#171022;border:1px solid #51336e;border-radius:12px;margin-bottom:12px}.captcha-panel audio{width:100%;max-width:300px}.captcha-panel a{color:#c69aff}.box input{background:#121016;border-color:#40324e}.box{margin:32px auto;max-width:min(420px,calc(100% - 24px))}
</style>
<link rel="stylesheet" href="purple-global.css?v=7">
<link rel="stylesheet" href="purple-ui.css?v=7"><link rel="stylesheet" href="premium.css?v=7"><link rel="stylesheet" href="layout-v7.css?v=20261221"><link rel="stylesheet" href="design45.css?v=45">
</head>
<body class="ap-register">
  <header class="topbar">
    <a class="brand" href="index.php"><img src="<?= e(asset_url('assets/v3/mark.webp')) ?>" alt="AsamPing"></a>
    <a class="btn btn-outline" href="<?= $hasPrivateAccess ? 'login.php' : 'shop_697897' ?>">ورود</a>
  </header>
  <main class="auth-layout"><section class="auth-content"><div class="box">
    <h1>ایجاد حساب کاربری</h1><p>برای شروع، اطلاعات حساب خود را وارد کنید.</p>
    <?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>
    <?php if ($ok): ?><div class="ok"><?= e($ok) ?></div><?php endif; ?>
    <?php if (!$ok): ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e($_SESSION['signup_csrf']) ?>">
      <label>نام کاربری</label>
      <input type="text" name="username" autocomplete="username" required pattern="[A-Za-z0-9_]{3,32}" placeholder="مثلاً ali_01" value="<?= e($_POST['username'] ?? '') ?>">
      <label>رمز عبور</label>
      <input type="password" name="password" autocomplete="new-password" required minlength="6" placeholder="حداقل ۶ کاراکتر">
      <label>تکرار رمز</label>
      <input type="password" name="password2" autocomplete="new-password" required minlength="6">
      <label>شماره تماس</label>
      <input type="tel" name="mobile" inputmode="tel" dir="ltr" required maxlength="15" pattern="(09[0-9]{9}|\+989[0-9]{9})" placeholder="09123456789" value="<?= e($_POST['mobile'] ?? '') ?>">
      <label for="captcha_answer">کد امنیتی پنج رقمی</label>
      <div class="captcha-panel"><img id="captcha-image" src="captcha_media.php" alt="کد تصویری؛ نسخه صوتی در دسترس است" width="240" height="80"><div class="captcha-actions"><button type="button" id="captcha-play" aria-label="پخش صوتی کد" title="پخش صدا"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9h4l5-4v14l-5-4H3zM16 9a4 4 0 0 1 0 6M19 6a8 8 0 0 1 0 12"/></svg></button><button type="button" id="captcha-refresh" aria-label="دریافت کد جدید" title="کد جدید">↻</button></div><audio id="captcha-audio" preload="none" hidden></audio><small id="captcha-status" role="status">کد تصویر یا صدا را وارد کنید.</small><noscript><a href="register.php">کد جدید</a></noscript></div>
      <input id="captcha_answer" type="text" name="captcha_answer" required inputmode="numeric" maxlength="5" autocomplete="off" placeholder="کد تصویر یا صدا">
      <button class="btn btn-primary" type="submit" style="width:100%;margin-top:8px"><?= $hasPrivateAccess ? 'ثبت‌نام و ورود' : 'ثبت‌نام' ?></button>
    </form>
    <?php endif; ?>
    <p style="margin-top:16px">حساب دارید؟ <a href="<?= $hasPrivateAccess ? 'login.php' : 'shop_697897' ?>" style="color:var(--cyan)">ورود</a></p>
  </div>
</section></main>
<?php require __DIR__ . '/ui-footer.php'; ?>
<script src="purple-ui.js?v=7" defer></script></body>
</html>
