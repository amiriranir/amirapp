<?php
if (!isset($featureUid) || !feature43('announcements',$featureUid)) return;
try {$st=db()->prepare('SELECT title,body FROM ap_announcements44 WHERE enabled=1 AND (user_id IS NULL OR user_id=?) AND (expires_at IS NULL OR expires_at>NOW()) ORDER BY id DESC LIMIT 20');$st->execute([$featureUid]);foreach($st->fetchAll() as $notice){?>
<section class="card" style="margin:12px 0;padding:16px"><h3><?=e($notice['title'])?></h3><p><?=nl2br(e($notice['body']))?></p></section>
<?php }}catch(Throwable $ex){error_log('Announcement query failed');}
