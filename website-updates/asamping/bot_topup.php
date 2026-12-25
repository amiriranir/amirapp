<?php
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '0');
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/Zibal.php';

function bt_cfg(): array {
    static $c = null;
    if ($c === null) {
        $c = require __DIR__ . '/bot_topup_config.php';
        if (empty($c['bot_token']) || str_starts_with($c['bot_token'], 'PUT_') ||
            empty($c['shared_secret']) || str_starts_with($c['shared_secret'], 'REPLACE_') ||
            empty($c['bot_api_url']) || str_contains($c['bot_api_url'], 'YOUR-BOT')) {
            throw new RuntimeException('تنظیمات اتصال مینی‌اپ کامل نشده است.');
        }
    }
    return $c;
}

function bt_json(int $status, array $data): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function bt_validate_init_data(string $initData): array {
    $cfg = bt_cfg();
    if ($initData === '' || strlen($initData) > 8192) throw new RuntimeException('اطلاعات تلگرام نامعتبر است.');
    parse_str($initData, $fields);
    $hash = (string)($fields['hash'] ?? '');
    $authDate = (int)($fields['auth_date'] ?? 0);
    if (!preg_match('/^[a-f0-9]{64}$/i', $hash) || $authDate <= 0) throw new RuntimeException('امضای تلگرام موجود نیست.');
    if ($authDate > time() + 30 || time() - $authDate > (int)$cfg['init_data_max_age']) throw new RuntimeException('نشست تلگرام منقضی شده است. مینی‌اپ را دوباره باز کنید.');
    unset($fields['hash']);
    ksort($fields, SORT_STRING);
    $parts = [];
    foreach ($fields as $key => $value) $parts[] = $key . '=' . $value;
    $checkString = implode("\n", $parts);
    $secretKey = hash_hmac('sha256', (string)$cfg['bot_token'], 'WebAppData', true);
    $calculated = hash_hmac('sha256', $checkString, $secretKey);
    if (!hash_equals($calculated, strtolower($hash))) throw new RuntimeException('اعتبارسنجی تلگرام ناموفق بود.');
    $user = json_decode((string)($fields['user'] ?? ''), true);
    $telegramId = (int)($user['id'] ?? 0);
    if ($telegramId <= 0) throw new RuntimeException('شناسه کاربر تلگرام معتبر نیست.');
    return ['telegram_id' => $telegramId, 'user' => $user];
}

function bt_create_order(int $telegramId, int $amount): array {
    $siteCfg = getConfig();
    $bt = bt_cfg();
    $minimum = max(100, (int)($siteCfg['min_charge'] ?? 200000), (int)($bt['min_amount_toman'] ?? 200000));
    $maximum = (int)$bt['max_amount_toman'];
    if ($amount < $minimum || $amount > $maximum) throw new RuntimeException('مبلغ خارج از محدوده مجاز است.');
    $orderCode = 'BOT' . date('ymdHis') . strtoupper(bin2hex(random_bytes(5)));
    $pdo = db();
    $pdo->prepare('INSERT INTO bot_topups (order_code, telegram_id, amount_toman, status, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())')
        ->execute([$orderCode, $telegramId, $amount, 'creating']);

    try {
        $callback = rtrim((string)($siteCfg['site_url'] ?? ''), '/') . '/bot_topup_callback.php';
        if (!str_starts_with($callback, 'https://')) throw new RuntimeException('آدرس سایت باید HTTPS باشد.');
        $zibal = new Zibal($siteCfg);
        $request = $zibal->request($amount, $callback, $orderCode, 'شارژ کیف پول ربات NinaServer');
        $trackId = (int)$request['trackId'];
        $pdo->prepare('UPDATE bot_topups SET track_id = ?, status = ?, updated_at = NOW() WHERE order_code = ? AND status = ?')
            ->execute([(string)$trackId, 'pending', $orderCode, 'creating']);
        return ['order_code' => $orderCode, 'track_id' => $trackId, 'payment_url' => $zibal->getStartUrl($trackId)];
    } catch (Throwable $e) {
        $pdo->prepare('UPDATE bot_topups SET status = ?, last_error = ?, updated_at = NOW() WHERE order_code = ?')
            ->execute(['failed', mb_substr($e->getMessage(), 0, 500), $orderCode]);
        throw $e;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $body = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($body)) throw new RuntimeException('درخواست نامعتبر است.');
        $identity = bt_validate_init_data((string)($body['initData'] ?? ''));
        $amount = filter_var($body['amount'] ?? null, FILTER_VALIDATE_INT);
        if ($amount === false) throw new RuntimeException('مبلغ معتبر نیست.');
        $order = bt_create_order((int)$identity['telegram_id'], (int)$amount);
        bt_json(200, ['ok' => true, 'order_code' => $order['order_code'], 'payment_url' => $order['payment_url']]);
    } catch (Throwable $e) {
        error_log('[bot_topup] ' . $e->getMessage());
        bt_json(400, ['ok' => false, 'message' => $e->getMessage()]);
    }
}

try {
    bt_cfg();
    $minimum = max(100, (int)(getConfig()['min_charge'] ?? 200000), (int)(bt_cfg()['min_amount_toman'] ?? 200000));
    $amount = isset($_GET['amount']) && ctype_digit((string)$_GET['amount']) ? (int)$_GET['amount'] : 0;
} catch (Throwable $e) {
    http_response_code(503); exit('تنظیمات مینی‌اپ کامل نیست.');
}
?>
<!doctype html>
<html lang="fa" dir="rtl"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>شارژ کیف پول نینا سرور</title>
<script src="https://telegram.org/js/telegram-web-app.js"></script>
<style>
*{box-sizing:border-box}body{margin:0;background:#0d1424;color:#f4f7ff;font-family:Tahoma,Arial,sans-serif;min-height:100vh;display:grid;place-items:center;padding:20px}.card{width:min(100%,440px);background:#172238;border:1px solid #293955;border-radius:22px;padding:25px;box-shadow:0 18px 55px #0005}h1{font-size:23px;margin:0 0 8px}.muted{color:#aab8cf;font-size:14px;line-height:2}.amount{font-size:28px;font-weight:800;margin:18px 0;color:#8fd7ff}.btn{width:100%;border:0;border-radius:13px;padding:16px;background:#1689d5;color:white;font-size:17px;font-weight:bold;margin-top:12px}.btn:disabled{opacity:.5}.msg{min-height:28px;color:#ffd18b;font-size:13px;margin-top:12px}
</style><link rel="stylesheet" href="purple-global.css?v=7">
<link rel="stylesheet" href="purple-ui.css?v=7"><link rel="stylesheet" href="premium.css?v=7"><link rel="stylesheet" href="layout-v7.css?v=20261221"><link rel="stylesheet" href="design45.css?v=45">
</head><body class="ap-bot_topup">
<div class="card"><h1>شارژ کیف پول نینا سرور</h1><div class="muted">مبلغ شارژ درخواستی شما</div>
<div class="amount" id="amountLabel"><?= number_format($amount) ?> تومان</div>
<div class="muted">پس از تأیید پرداخت توسط درگاه، کیف پول ربات به‌صورت خودکار شارژ می‌شود.</div>
<button class="btn" id="payBtn" type="button">پرداخت امن با درگاه</button><div class="msg" id="msg"></div></div>
<script>
(() => {
 const tg=window.Telegram?.WebApp; if(tg){tg.ready();tg.expand();}
 const amount=<?= json_encode($amount) ?>, minimum=<?= json_encode($minimum) ?>;
 const btn=document.getElementById('payBtn'), msg=document.getElementById('msg');
 btn.addEventListener('click', async()=>{
   if(!tg || !tg.initData){msg.textContent='این صفحه را فقط از داخل ربات تلگرام باز کنید.';return;}
   if(!Number.isSafeInteger(amount)||amount<minimum){msg.textContent='مبلغ معتبر نیست؛ از داخل ربات دوباره تلاش کنید.';return;}
   btn.disabled=true;msg.textContent='در حال ساخت سفارش پرداخت...';
   try{
     const r=await fetch(location.href,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({initData:tg.initData,amount})});
     const d=await r.json(); if(!r.ok||!d.ok) throw new Error(d.message||'ساخت سفارش ناموفق بود.');
     msg.textContent='در حال انتقال به درگاه پرداخت...';
     location.href=d.payment_url;
   }catch(e){msg.textContent=e.message||'خطا در اتصال';btn.disabled=false;}
 });
})();
</script><script src="purple-ui.js?v=7" defer></script></body></html>
