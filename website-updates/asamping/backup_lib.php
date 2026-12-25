<?php
declare(strict_types=1);
function backupDir(): string {
 $home=__DIR__; while(basename($home)!=='public_html' && dirname($home)!==$home) $home=dirname($home);
 if(basename($home)!=='public_html') throw new RuntimeException('مسیر امن پشتیبان مشخص نیست.');
 $dir=dirname($home).'/.asamping-backups'; if(!is_dir($dir)&&!mkdir($dir,0700,true)) throw new RuntimeException('ساخت پوشه ناموفق بود.'); return $dir;
}
function backupSettings(): array { $p=backupDir().'/settings.json'; return array_merge(['enabled'=>true,'hours'=>5,'days'=>5],is_file($p)?(json_decode(file_get_contents($p),true)?:[]):[]); }
function backupFiles(): array { $a=glob(backupDir().'/backup-*.sql.gz')?:[]; rsort($a); return $a; }
function backupRun(bool $manual=false): string {
 $dir=backupDir(); $lock=fopen($dir.'/run.lock','c'); if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)) return 'عملیات دیگری در حال اجراست.';
 $tmp=null;$cred=null;try {
 $s=backupSettings();$files=backupFiles(); if(!$manual&&(!$s['enabled']||($files&&time()-filemtime($files[0])<(int)$s['hours']*3600))) return 'هنوز موعد پشتیبان نیست.';
 $cfg=(require __DIR__.'/config.php')['db']; $bin=null;foreach(['/usr/bin/mysqldump','/usr/local/bin/mysqldump','/usr/bin/mariadb-dump'] as $b)if(is_executable($b)){$bin=$b;break;} if(!$bin||!function_exists('proc_open'))throw new RuntimeException('mysqldump یا proc_open در دسترس نیست.');
 $cred=tempnam($dir,'auth-');chmod($cred,0600);$q=static fn($v)=>'"'.str_replace(['\\','"',"\n","\r"],['\\\\','\\"','\\n','\\r'],(string)$v).'"';
 file_put_contents($cred,"[client]\nuser=".$q($cfg['user'])."\npassword=".$q($cfg['pass'])."\nhost=".$q($cfg['host'])."\nport=".(int)$cfg['port']."\n");
 $tmp=tempnam($dir,'dump-');chmod($tmp,0600);$err=$dir.'/dump-error.log';$cmd=[$bin,'--defaults-extra-file='.$cred,'--single-transaction','--quick','--skip-lock-tables','--no-tablespaces',$cfg['name']];
 $proc=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file',$tmp,'w'],2=>['file',$err,'w']],$pipes);if(!is_resource($proc)||proc_close($proc)!==0||filesize($tmp)<100)throw new RuntimeException('خروجی دیتابیس ناموفق بود.');
 $dest=$dir.'/backup-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3)).'.sql.gz';$in=fopen($tmp,'rb');$out=gzopen($dest.'.part','wb9');if(!$in||!$out)throw new RuntimeException('فشرده سازی ناموفق.');while(!feof($in)){ $chunk=fread($in,65536);if($chunk===false||gzwrite($out,$chunk)!==strlen($chunk))throw new RuntimeException('نوشتن ناموفق.');}fclose($in);gzclose($out);chmod($dest.'.part',0600);if(!rename($dest.'.part',$dest))throw new RuntimeException('ذخیره ناموفق.');
 foreach(backupFiles() as $f)if($f!==$dest&&filemtime($f)<time()-(int)$s['days']*86400)unlink($f);return 'پشتیبان ایجاد شد.';
 }finally{if($tmp&&is_file($tmp))unlink($tmp);if($cred&&is_file($cred))unlink($cred);flock($lock,LOCK_UN);fclose($lock);}
}
