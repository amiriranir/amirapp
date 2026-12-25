<?php
require_once __DIR__.'/db.php';
function feature43List(): array {return ['unlimited'=>'فروش اشتراک نامحدود','renew'=>'تمدید سرویس','support'=>'پشتیبانی','representative'=>'درخواست نمایندگی','wallet'=>'افزایش موجودی','buy_volume'=>'خرید حجم اضافه','phone'=>'شماره تماس ثبت‌نام','announcements'=>'اطلاعیه‌ها','app_devices'=>'فهرست دستگاه‌ها در برنامه','app_device_rename'=>'تغییر نام دستگاه','app_notice'=>'اطلاعیه برنامه','app_activation'=>'فعال‌سازی برنامه','registration'=>'ثبت نام','purchase'=>'خرید سرویس','online_payment'=>'پرداخت آنلاین','wallet_payment'=>'پرداخت کیف پول','app_download'=>'دانلود برنامه'];}
function feature43(string $key,int $uid=0): bool {
 try { $s=db()->prepare('SELECT enabled FROM ap_features WHERE feature=?');$s->execute([$key]);$v=$s->fetchColumn();
 if($uid>0){$s=db()->prepare('SELECT enabled FROM ap_feature_users WHERE feature=? AND user_id=?');$s->execute([$key,$uid]);$u=$s->fetchColumn();if($u!==false)return (bool)$u; try {$s=db()->prepare('SELECT g.enabled FROM ap_feature_groups g JOIN users u ON u.id=? WHERE g.feature=? AND g.audience=IF(u.is_rep=1,\'reseller\',\'regular\')');$s->execute([$uid,$key]);$g=$s->fetchColumn();if($g!==false)return (bool)$g;}catch(Throwable $e){error_log('Feature group: '.$e->getCode());}} return $v!==false?(bool)$v:!in_array($key,['phone','announcements'],true);
 }catch(Throwable $e){return !in_array($key,['phone','announcements'],true);}
}
