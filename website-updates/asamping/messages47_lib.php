<?php
require_once __DIR__.'/feature43.php';
function messages47(int $uid): array {
 if(!feature43('announcements',$uid))return [];
 $s=db()->prepare("SELECT m.id,m.title,m.body,m.kind,(r.user_id IS NOT NULL) AS seen FROM ap_messages47 m JOIN users u ON u.id=? LEFT JOIN ap_message_reads47 r ON r.message_id=m.id AND r.user_id=u.id WHERE m.enabled=1 AND m.publish_at<=NOW() AND (m.expires_at IS NULL OR m.expires_at>NOW()) AND (m.audience='all' OR (m.audience='user' AND m.user_id=u.id) OR (m.audience='reseller' AND u.is_rep=1) OR (m.audience='regular' AND u.is_rep=0) OR (m.audience='active' AND EXISTS(SELECT 1 FROM services s WHERE s.user_id=u.id AND s.expire_at>NOW())) OR (m.audience='expired' AND EXISTS(SELECT 1 FROM services s WHERE s.user_id=u.id AND s.expire_at<=NOW()))) ORDER BY m.id DESC LIMIT 50");$s->execute([$uid]);return $s->fetchAll();
}
function read47(int $uid,int $id): bool {foreach(messages47($uid) as $m)if((int)$m['id']===$id){db()->prepare('INSERT IGNORE INTO ap_message_reads47(message_id,user_id) VALUES(?,?)')->execute([$id,$uid]);return true;}return false;}
