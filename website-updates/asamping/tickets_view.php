<?php
require_once __DIR__.'/web_security.php';
require_once __DIR__.'/tickets_schema.php';
$ta=$ticketAdmin && isAdmin(); $uid=$ta?0:(int)$user['id']; $tid=(int)($_GET['ticket']??0); $ts=['open'=>'در انتظار پاسخ','answered'=>'پاسخ داده شده','closed'=>'بسته']; $cats=['technical'=>'فنی و اتصال','payment'=>'پرداخت','renew'=>'تمدید','other'=>'سایر']; $base=$ta?'amir.php':'dashboard.php';
try{ensureTicketSchema();$st=db()->prepare('SELECT * FROM ap_tickets'.($ta?'':' WHERE user_id=?').' ORDER BY updated_at DESC,id DESC');$st->execute($ta?[]:[$uid]);$tickets=$st->fetchAll();$selected=null;$messages=[];foreach($tickets as $t)if((int)$t['id']===$tid)$selected=$t;if($selected){$st=db()->prepare('SELECT * FROM ap_ticket_messages WHERE ticket_id=? ORDER BY id');$st->execute([$tid]);$messages=$st->fetchAll();}}catch(Throwable $ex){echo '<p>بخش تیکت پشتیبانی در دسترس نیست.</p>';return;}
?>
<style>
.ap-support-wrap{display:grid;gap:16px;max-width:960px;margin:0 auto}
.ap-ticket{background:rgba(20,17,34,.92);border:1px solid #3c3456;border-radius:16px;padding:18px 20px;box-sizing:border-box}
.ap-ticket h2,.ap-ticket h3{margin:0 0 12px;font-size:18px;font-weight:800}
.ap-ticket-stats{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:14px}
.ap-ticket-stat{padding:6px 14px;border-radius:999px;background:rgba(139,92,246,.14);border:1px solid rgba(167,139,250,.3);font-size:13px;color:#e6ddff}
.ap-ticket label{display:block;font-size:13px;color:#b8b0cc;margin:10px 0 4px}
.ap-ticket textarea,.ap-ticket input,.ap-ticket select{box-sizing:border-box;width:100%;margin:0 0 10px;padding:11px 12px;border-radius:10px;border:1px solid #40365a;background:#110e1d;color:#f4f1fb;font-family:inherit;font-size:14px}
.ap-ticket textarea{resize:vertical;min-height:96px}
.ap-ticket details summary{cursor:pointer;font-weight:700;padding:10px 14px;border-radius:10px;background:rgba(146,53,237,.18);border:1px solid rgba(166,76,242,.38);list-style:none}
.ap-ticket details[open] summary{margin-bottom:12px}
.ap-ticket-filter{display:grid;grid-template-columns:160px 1fr auto;gap:10px;align-items:end;margin-bottom:14px}
.ap-ticket-filter label{margin:0 0 4px}
.ap-ticket-filter input,.ap-ticket-filter select{margin:0}
.ap-ticket-list{display:grid;gap:8px}
.ap-ticket-list a{display:flex;justify-content:space-between;align-items:center;gap:12px;border:1px solid #352e4f;background:#141022;border-radius:12px;padding:12px 14px;text-decoration:none;color:inherit;transition:.15s}
.ap-ticket-list a:hover,.ap-ticket-list a.active{border-color:#9b5de5;background:#1d1634}
.ap-ticket-list strong{font-size:14px;display:block;margin-bottom:3px}
.ap-ticket-list small{color:#a89ec0;font-size:12px}
.ap-ticket-badge{padding:4px 10px;border-radius:999px;font-size:12px;white-space:nowrap;background:rgba(139,92,246,.16);color:#d7c2ff;border:1px solid rgba(167,139,250,.3)}
.ap-ticket-badge.answered{background:rgba(16,185,129,.14);color:#6ee7b7;border-color:rgba(16,185,129,.35)}
.ap-ticket-badge.closed{background:rgba(148,163,184,.14);color:#cbd5e1;border-color:rgba(148,163,184,.3)}
.ap-ticket-msg{white-space:pre-wrap;overflow-wrap:anywhere;padding:12px 14px;border-radius:12px;margin:10px 0;background:#1f1a33;border:1px solid #383056;color:#f5f2ff;font-size:14px;line-height:1.8}
.ap-ticket-msg.admin{background:#123029;border-color:#1f5e4f}
.ap-ticket-msg small{display:block;opacity:.78;margin-bottom:4px;font-size:12px}
.ap-ticket-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}
@media(max-width:640px){.ap-ticket{padding:14px}.ap-ticket-filter{grid-template-columns:1fr}.ap-ticket-list a{flex-direction:column;align-items:flex-start}}
</style>
<div class="ap-support-wrap">
  <section class="ap-ticket">
    <h2>پشتیبانی</h2>
    <div class="ap-ticket-stats">
      <span class="ap-ticket-stat">باز: <?=count(array_filter($tickets,fn($t)=>$t['status']==='open'))?></span>
      <span class="ap-ticket-stat">پاسخ داده شده: <?=count(array_filter($tickets,fn($t)=>$t['status']==='answered'))?></span>
      <span class="ap-ticket-stat">بسته: <?=count(array_filter($tickets,fn($t)=>$t['status']==='closed'))?></span>
    </div>
    <?php if(!$ta): ?>
    <details <?= !$tickets?'open':'' ?>>
      <summary>ثبت تیکت جدید</summary>
      <form method="post">
        <input type="hidden" name="action" value="ticket_action">
        <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
        <input type="hidden" name="ticket_op" value="create">
        <label>موضوع</label>
        <input name="subject" required maxlength="150" placeholder="موضوع درخواست">
        <label>دسته‌بندی</label>
        <select name="category"><?php foreach($cats as $k=>$v):?><option value="<?=e($k)?>"><?=e($v)?></option><?php endforeach;?></select>
        <label>شرح درخواست</label>
        <textarea name="body" required minlength="5" maxlength="5000" rows="4" placeholder="توضیحات خود را بنویسید..."></textarea>
        <button class="btn btn-primary" type="submit">ارسال تیکت</button>
      </form>
    </details>
    <?php endif; ?>
  </section>

  <?php if($selected):?>
  <section class="ap-ticket">
    <h3>#<?=$tid?> · <?=e($selected['subject'])?></h3>
    <?php foreach($messages as $m):?>
    <div class="ap-ticket-msg <?= $m['author']==='admin'?'admin':'' ?>">
      <small><?= $m['author']==='admin'?'پشتیبانی':'کاربر' ?> · <?=e(toJalali($m['created_at']))?></small>
      <div><?=e($m['body'])?></div>
    </div>
    <?php endforeach;?>
    <?php if($selected['status']!=='closed'):?>
    <form method="post">
      <input type="hidden" name="action" value="ticket_action">
      <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
      <input type="hidden" name="ticket_id" value="<?=$tid?>">
      <textarea name="body" maxlength="5000" rows="3" placeholder="متن پاسخ..."></textarea>
      <div class="ap-ticket-actions">
        <button class="btn btn-primary" name="ticket_op" value="reply">ارسال پاسخ</button>
        <button class="btn btn-outline" name="ticket_op" value="close">بستن تیکت</button>
      </div>
    </form>
    <?php endif;?>
  </section>
  <?php endif;?>

  <section class="ap-ticket">
    <h3>فهرست تیکت‌ها</h3>
    <form method="get" class="ap-ticket-filter">
      <input type="hidden" name="tab" value="support">
      <div>
        <label>وضعیت</label>
        <select name="status"><option value="">همه</option><?php foreach($ts as $k=>$v):?><option value="<?=e($k)?>" <?=($_GET['status']??'')===$k?'selected':''?>><?=e($v)?></option><?php endforeach;?></select>
      </div>
      <div>
        <label>جستجو</label>
        <input name="ticket_q" placeholder="موضوع، شماره تیکت یا نام کاربر" value="<?=e((string)($_GET['ticket_q']??''))?>">
      </div>
      <button class="btn btn-outline" type="submit">جستجو</button>
    </form>
    <div class="ap-ticket-list">
      <?php $shown=0; foreach($tickets as $t): if(!empty($_GET['status']) && $t['status']!==$_GET['status'])continue; $q=trim((string)($_GET['ticket_q']??'')); if($q!=='' && mb_stripos($t['subject'].' '.$t['id'].' '.$t['username'],$q)===false)continue; $shown++; ?>
      <a class="<?=(int)$t['id']===$tid?'active':''?>" href="<?=$base?>?tab=support&amp;ticket=<?=(int)$t['id']?>">
        <div>
          <strong>#<?=(int)$t['id']?> · <?=e($t['subject'])?></strong>
          <small><?=e($cats[$t['category']]??'')?> · <?=e(toJalali($t['updated_at']))?><?= $ta?' · '.e($t['username']):'' ?></small>
        </div>
        <span class="ap-ticket-badge <?=e($t['status'])?>"><?=e($ts[$t['status']]??'')?></span>
      </a>
      <?php endforeach;?>
      <?php if($shown===0):?><p style="color:#9a92b0;margin:8px 0 0">تیکتی یافت نشد.</p><?php endif;?>
    </div>
  </section>

  <?php $legacy=$ta?($supportList??[]):($supportMsgs??[]);if($legacy):?>
  <section class="ap-ticket">
    <h3>پیام‌های قبلی پشتیبانی</h3>
    <?php foreach($legacy as $m):?>
    <div class="ap-ticket-msg">
      <small><?=e($m['username']??'')?> · <?=e(toJalali($m['created_at']??''))?></small>
      <div><?=e($m['message']??'')?></div>
      <?php if(!empty($m['reply'])):?><div style="margin-top:6px;color:#6ee7b7">پاسخ: <?=e($m['reply'])?></div><?php elseif($ta):?><form method="post" style="margin-top:8px"><input type="hidden" name="action" value="reply_support"><input type="hidden" name="csrf" value="<?=e(webCsrf())?>"><input type="hidden" name="msg_id" value="<?=(int)$m['id']?>"><input name="reply" required placeholder="پاسخ..."><button class="btn btn-primary" type="submit">ارسال پاسخ</button></form><?php endif;?>
    </div>
    <?php endforeach;?>
  </section>
  <?php endif;?>
</div>
