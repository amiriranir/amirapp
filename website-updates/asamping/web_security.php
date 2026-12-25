<?php
declare(strict_types=1);
function webSessionStart(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    ini_set('session.use_strict_mode','1');
    ini_set('session.use_only_cookies','1');
    $secure = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Lax']);
    session_start();
}
function webCsrf(): string {
    if (empty($_SESSION['web_csrf'])) $_SESSION['web_csrf']=bin2hex(random_bytes(32));
    return $_SESSION['web_csrf'];
}
function webRequireCsrf(): void {
    $token=$_POST['csrf']??'';
    if (!is_string($token)||empty($_SESSION['web_csrf'])||!hash_equals($_SESSION['web_csrf'],$token)) {http_response_code(403);exit('درخواست نامعتبر است. صفحه را دوباره باز کنید.');}
}
function webRateLimit(string $scope,int $limit,int $seconds): bool {
    $now=time();$attempts=$_SESSION['rate_'.$scope]??[];
    $attempts=array_values(array_filter($attempts,static fn($t)=>is_int($t)&&$t>$now-$seconds));
    if(count($attempts)>=$limit)return false;
    $attempts[]=$now;$_SESSION['rate_'.$scope]=$attempts;return true;
}
