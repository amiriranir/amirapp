<?php
declare(strict_types=1);
require_once __DIR__ . '/helpers.php';

function bt_deliver_order(string $orderCode): bool {
    $cfg=require __DIR__ . '/bot_topup_config.php';
    $st=db()->prepare('SELECT * FROM bot_topups WHERE order_code=? LIMIT 1'); $st->execute([$orderCode]); $o=$st->fetch();
    if(!$o || !in_array($o['status'],['paid','credited'],true)) return false;
    if($o['status']==='credited') return true;
    $ts=time(); $amount=(int)$o['amount_toman']; $uid=(int)$o['telegram_id'];
    $trackId=(string)($o['track_id']??'');
    $canonical=$orderCode.'|'.$uid.'|'.$amount.'|'.$trackId.'|'.$ts;
    $signature=hash_hmac('sha256',$canonical,(string)$cfg['shared_secret']);
    $payload=json_encode(['order_code'=>$orderCode,'telegram_id'=>$uid,'amount_toman'=>$amount,'track_id'=>(string)$o['track_id'],'ts'=>$ts,'signature'=>$signature],JSON_UNESCAPED_SLASHES);
    $ch=curl_init((string)$cfg['bot_api_url']);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-Topup-Secret: '.$cfg['shared_secret']],CURLOPT_POSTFIELDS=>$payload,CURLOPT_TIMEOUT=>12,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_SSL_VERIFYPEER=>true]);
    $raw=curl_exec($ch); $err=curl_error($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    if($err || $status<200 || $status>=300) {
      db()->prepare('UPDATE bot_topups SET last_error=?, updated_at=NOW() WHERE order_code=?')->execute([mb_substr((string)$err.' HTTP '.$status,0,500),$orderCode]);
      return false;
    }
    $response=json_decode((string)$raw,true);
    if(!is_array($response) || empty($response['ok'])) return false;
    db()->prepare('UPDATE bot_topups SET status=?, credited_at=NOW(), last_error=NULL, updated_at=NOW() WHERE order_code=? AND status=?')->execute(['credited',$orderCode,'paid']);
    return true;
}
