<?php
declare(strict_types=1);
session_start();
require __DIR__.'/captcha.php';
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
if (($_GET['type'] ?? '') === 'refresh') { if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_CAPTCHA_REFRESH'] ?? '') !== '1') {http_response_code(405);exit;} if (time() - (int)($_SESSION['captcha_refresh_at'] ?? 0) < 2) {http_response_code(429);exit;} $_SESSION['captcha_refresh_at']=time(); captchaPrepare(true); http_response_code(204);exit;}
if (!isset($_SESSION['signup_captcha']) || time() >= $_SESSION['signup_captcha']['expires']) {http_response_code(410); exit;}
$code=$_SESSION['signup_captcha']['code'];
session_write_close();
if (($_GET['type'] ?? '') === 'audio') {
    $pcm='';
    foreach(str_split($code) as $digit){$wav=file_get_contents(__DIR__.'/private-captcha/'.$digit.'.wav');$pos=strpos($wav,'data',12); if($pos===false){http_response_code(500);exit;} $len=unpack('V',substr($wav,$pos+4,4))[1]; $pcm.=substr($wav,$pos+8,$len).str_repeat("\0", random_int(4000,9000)*2);}
    header('Content-Type: audio/wav'); header('Content-Length: '.(44+strlen($pcm))); header('Accept-Ranges: none');
    echo 'RIFF'.pack('V',36+strlen($pcm)).'WAVEfmt '.pack('VvvVVvv',16,1,1,22050,44100,2,16).'data'.pack('V',strlen($pcm)).$pcm; exit;
}
// Render digits as paths, not selectable text. No GD dependency.
$glyphs=['M0 0H18V30H0Z','M9 0V30','M0 0H18V15H0V30H18','M0 0H18V30H0M0 15H18','M0 0V15H18M18 0V30','M18 0H0V15H18V30H0','M18 0H0V30H18V15H0','M0 0H18L5 30','M0 0H18V30H0ZM0 15H18','M18 30V0H0V15H18'];
header('Content-Type: image/svg+xml');
echo '<svg xmlns="http://www.w3.org/2000/svg" width="240" height="80" viewBox="0 0 240 80"><rect width="240" height="80" rx="10" fill="#171022"/>';
for($i=0;$i<25;$i++) echo '<circle cx="'.random_int(0,240).'" cy="'.random_int(0,80).'" r="'.random_int(1,3).'" fill="#7853a0" opacity=".5"/>';
foreach(str_split($code) as $i=>$d) echo '<path d="'.$glyphs[(int)$d].'" transform="translate('.(20+$i*44).' '.random_int(18,30).') rotate('.random_int(-12,12).')" fill="none" stroke="#f4e9ff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>';
for($i=0;$i<3;$i++) echo '<path d="M0 '.random_int(10,70).' Q120 '.random_int(0,80).' 240 '.random_int(10,70).'" fill="none" stroke="#ad77eb" opacity=".55"/>';
echo '</svg>';
