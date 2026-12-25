<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/Zibal.php';
require_once __DIR__ . '/bot_topup_delivery.php';
function btc_done(string $title, string $message, int $code=200): never {
 http_response_code($code); header('Content-Type: text/html; charset=utf-8');
 echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="purple-global.css?v=6"><body class="ap-bot_topup_callback" style="padding:35px;text-align:center"><h2>'.htmlspecialchars($title,ENT_QUOTES,'UTF-8').'</h2><p>'.htmlspecialchars($message,ENT_QUOTES,'UTF-8').'</p><p>برای مشاهده موجودی به ربات تلگرام برگردید.</p></body></html>'; exit;
}
try {
 $trackId=(string)($_GET['trackId']??'');
 if(!ctype_digit($trackId) || (int)$trackId<=0) throw new RuntimeException('شناسه پرداخت معتبر نیست.');
 $st=db()->prepare('SELECT * FROM bot_topups WHERE track_id=? LIMIT 1'); $st->execute([$trackId]); $order=$st->fetch();
 if(!$order) throw new RuntimeException('سفارش پرداخت پیدا نشد.');
 $cfg=getConfig(); $zibal=new Zibal($cfg); $verify=$zibal->verify((int)$trackId);
 $result=(int)($verify['result']??0);
 if(!in_array($result,[100,201],true)) throw new RuntimeException('درگاه پرداخت را تأیید نکرد.');
 $factor=max(1,(int)($cfg['zibal']['rial_factor']??10));
 $paidRial=(int)($verify['amount']??0); $expectedRial=(int)$order['amount_toman']*$factor;
 if($paidRial!==$expectedRial) throw new RuntimeException('مبلغ تأییدشده با مبلغ سفارش یکسان نیست.');
 $pdo=db(); $pdo->beginTransaction();
 try {
   $lock=$pdo->prepare('SELECT * FROM bot_topups WHERE order_code=? FOR UPDATE'); $lock->execute([$order['order_code']]); $fresh=$lock->fetch();
   if(!$fresh) throw new RuntimeException('سفارش حذف شده است.');
   if(!in_array($fresh['status'],['paid','credited'],true)) {
     $pdo->prepare('UPDATE bot_topups SET status=?, paid_at=NOW(), updated_at=NOW(), gateway_ref=? WHERE order_code=?')
       ->execute(['paid',(string)($verify['refNumber']??''),$order['order_code']]);
   }
   $pdo->commit();
 } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 $delivered=bt_deliver_order((string)$order['order_code']);
 if($delivered) btc_done('پرداخت موفق بود','پرداخت تأیید شد و کیف پول ربات شارژ شد.');
 btc_done('پرداخت تأیید شد','پرداخت ثبت شده است؛ ارتباط با ربات موقتاً برقرار نشد. شارژ به‌صورت خودکار دوباره تلاش می‌شود.',202);
} catch(Throwable $e){ error_log('[bot_topup_callback] '.$e->getMessage()); btc_done('پرداخت تکمیل نشد',$e->getMessage(),400); }
