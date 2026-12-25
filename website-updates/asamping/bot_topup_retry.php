<?php
// اجرا فقط از CLI/cron؛ سفارش‌های پرداخت‌شده‌ای را که به علت قطعی API شارژ نشده‌اند دوباره ارسال می‌کند.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/bot_topup_delivery.php';
$st=db()->query("SELECT order_code FROM bot_topups WHERE status='paid' ORDER BY id ASC LIMIT 100");
$count=0; foreach($st->fetchAll(PDO::FETCH_COLUMN) as $code){ if(bt_deliver_order((string)$code)) $count++; }
echo "credited={$count}\n";
