<?php
function asampingTelegramNotify(string $message, array $config): bool {
 $token=(string)($config['telegram']['bot_token']??''); $chat=(string)($config['telegram']['chat_id']??'');
 if($token===''||$chat===''||!function_exists('curl_init')) return false;
 $ch=curl_init('https://api.telegram.org/bot'.$token.'/sendMessage');
 curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['chat_id'=>$chat,'text'=>$message]),CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>10]);
 $raw=curl_exec($ch); $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch); $ok=$code===200;
 try { require_once __DIR__.'/db.php'; db()->prepare('INSERT INTO telegram_events(event_type,payload,status,created_at) VALUES(?,?,?,NOW())')->execute(['notification',mb_substr($message,0,4000),$ok?'sent':'failed']); } catch(Throwable $e) {}
 return $ok;
}
