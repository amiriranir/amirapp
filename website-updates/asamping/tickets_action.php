<?php
if (!isset($action) || $action !== 'ticket_action') exit;
require_once __DIR__.'/web_security.php';
require_once __DIR__.'/tickets_schema.php';
webRequireCsrf();
try {
 $admin=!empty($ticketAdmin) && isAdmin(); $uid=$admin?0:(int)$user['id'];
 $op=$_POST['ticket_op']??''; $id=(int)($_POST['ticket_id']??0); $body=trim((string)($_POST['body']??'')); $subject=trim((string)($_POST['subject']??''));
 ensureTicketSchema(); $pdo=db(); $pdo->beginTransaction();
 if($op==='create' && !$admin){
  $category=(string)($_POST['category']??'other'); if(!in_array($category,['technical','payment','renew','other'],true)||mb_strlen($subject)<3||mb_strlen($subject)>150||mb_strlen($body)<5||mb_strlen($body)>5000) throw new RuntimeException();
  $pdo->prepare('INSERT INTO ap_tickets(user_id,username,subject,category,status) VALUES(?,?,?,?,?)')->execute([$uid,$user['username'],$subject,$category,'open']); $id=(int)$pdo->lastInsertId();
 } else {
  $st=$pdo->prepare('SELECT * FROM ap_tickets WHERE id=?'.($admin?'':' AND user_id=?').' FOR UPDATE'); $st->execute($admin?[$id]:[$id,$uid]); $ticket=$st->fetch(); if(!$ticket) throw new RuntimeException();
  if($op==='close'){ $pdo->prepare("UPDATE ap_tickets SET status='closed',updated_at=NOW() WHERE id=?")->execute([$id]); }
  elseif($op==='reply' && $ticket['status']!=='closed' && mb_strlen($body)>=2 && mb_strlen($body)<=5000){$pdo->prepare('UPDATE ap_tickets SET status=?,updated_at=NOW() WHERE id=?')->execute([$admin?'answered':'open',$id]);} else throw new RuntimeException();
 }
 if($op!=='close')$pdo->prepare('INSERT INTO ap_ticket_messages(ticket_id,author,body) VALUES(?,?,?)')->execute([$id,$admin?'admin':'user',$body]);
 $pdo->commit(); header('Location: '.($admin?'amir.php':'dashboard.php').'?tab=support&ticket='.$id); exit;
} catch(Throwable $ex){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();$error='ثبت تیکت انجام نشد؛ اطلاعات یا نصب جدول‌های تیکت را بررسی کنید.';}
