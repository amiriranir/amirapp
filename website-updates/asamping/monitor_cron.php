<?php
declare(strict_types=1);
require_once __DIR__.'/db.php';
$config=require __DIR__.'/config.php';
$secret=(string)($config['monitor']['secret'] ?? '');
if(PHP_SAPI!=='cli') { http_response_code(403); exit('CLI only'); }
if($secret==='') { fwrite(STDERR,"Set ASAMPING_MONITOR_SECRET first.\n"); exit(2); }
$pdo=db(); $nodes=$pdo->query('SELECT * FROM server_nodes WHERE is_active=1')->fetchAll(PDO::FETCH_ASSOC);
foreach($nodes as $n) {
 $start=microtime(true); $ch=curl_init($n['health_url']); curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_NOBODY=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>5, CURLOPT_USERAGENT=>'AsamPing-Monitor/2.0']); curl_exec($ch); $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); $err=curl_errno($ch); curl_close($ch); $lat=(int)round((microtime(true)-$start)*1000); $status=($err===0 && $code>=200 && $code<500)?'online':'offline';
 $pdo->prepare('UPDATE server_nodes SET last_status=?,last_code=?,last_checked_at=NOW() WHERE id=?')->execute([$status,$code,(int)$n['id']]);
 $pdo->prepare('INSERT INTO server_metrics(node_id,status,http_code,latency_ms,checked_at) VALUES(?,?,?,?,NOW())')->execute([(int)$n['id'],$status,$code,$lat]);
}
