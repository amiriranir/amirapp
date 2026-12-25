<?php
declare(strict_types=1);
function captchaPrepare(bool $refresh = false): void {
    if ($refresh || !isset($_SESSION['signup_captcha']) || time() >= $_SESSION['signup_captcha']['expires']) {
        $_SESSION['signup_captcha'] = ['code'=>sprintf('%05d', random_int(0,99999)), 'expires'=>time()+120];
    }
}
function captchaVerify(): bool {
    $c = $_SESSION['signup_captcha'] ?? [];
    unset($_SESSION['signup_captcha']);
    $now=time();
    $attempts=array_values(array_filter($_SESSION['signup_attempts'] ?? [], static fn($t)=>$t>$now-300));
    if(count($attempts)>=8) return false;
    $attempts[]=$now; $_SESSION['signup_attempts']=$attempts;
    $v=$_POST['captcha_answer'] ?? '';
    if(!is_string($v)) return false;
    $v=strtr(trim($v),array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),str_split('01234567890123456789')));
    return isset($c['code'],$c['expires']) && $now<$c['expires'] && preg_match('/^[0-9]{5}$/D',$v) && hash_equals($c['code'],$v);
}
