<?php
declare(strict_types=1);

function apSettings(): array {
    return db()->query('SELECT * FROM asamping_mobile_settings WHERE id=1')->fetch() ?: [];
}

function apExpiry(mixed $value): int {
    if (!$value) return 0;
    if (is_numeric($value)) return (int)$value;
    return (new DateTimeImmutable((string)$value,new DateTimeZone('UTC')))->getTimestamp();
}

function apSummary(array $remote,string $id): array {
    $end=apExpiry($remote['expire']??0);
    $limit=(int)($remote['data_limit']??0);
    $used=(int)($remote['used_traffic']??0);
    $status=$remote['status']??'unknown';
    return ['id'=>$id,'status'=>$status,'expire'=>$end,
        'days'=>$end ? max(0,(int)ceil(($end-time())/86400)) : -1,
        'limit'=>$limit,'used'=>$used,
        'active'=>$status==='active' && (!$end || $end>time()) && (!$limit || $used<$limit)];
}

function apUrl(string $url,string $base,string $sub): string {
    if (str_starts_with($url,'/') && !str_starts_with($url,'//')) $url=rtrim($base,'/').$url;
    $u=parse_url($url);
    $host=strtolower($u['host']??'');
    if (($u['scheme']??'')!=='https' || !$host || isset($u['user']) || isset($u['pass']) ||
        empty($u['path']) || str_contains($url,chr(92)) || preg_match('/[\x00-\x20]/',$url) ||
        !in_array($host,[strtolower((string)parse_url($base,PHP_URL_HOST)),strtolower($sub)],true))
        throw new RuntimeException('subscription_host');
    $path=rtrim($u['path'],'/');
    if (!preg_match('~/links(_base64)?$~',$path)) $path.='/links';
    return 'https://'.$host.(isset($u['port'])?':'.$u['port']:'').$path.(isset($u['query'])?'?'.$u['query']:'');
}

function apLinks(string $body): array {
    if (!str_contains($body,'://')) $body=base64_decode(strtr(trim($body),'-_','+/'),true) ?: '';
    $list=[];
    foreach (preg_split('/\R/',$body) as $line) {
        $line=trim($line);
        if (strlen($line)<=8192 && preg_match('~^(vless|vmess)://~',$line)) $list[]=$line;
        if(count($list)>=12) break;
    }
    return $list;
}

function apFetch(string $url): array {
    $ch=curl_init($url);
    $body='';
    curl_setopt_array($ch,[CURLOPT_TIMEOUT=>8,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_USERAGENT=>'Asamping/3',
        CURLOPT_WRITEFUNCTION=>static function($ch,$part)use(&$body){
            if(strlen($body)+strlen($part)>524288)return 0;
            $body.=$part;
            return strlen($part);
        }]);
    if(!curl_exec($ch) || curl_getinfo($ch,CURLINFO_HTTP_CODE)!==200) throw new RuntimeException('subscription_failed');
    return apLinks($body);
}
