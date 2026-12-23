<?php
date_default_timezone_set('Asia/Tehran');
date_default_timezone_set('Asia/Tehran');
$requiredRole='admin';
require_once __DIR__.'/../includes/auth.php';
if(empty($_SESSION['announcement_csrf']))$_SESSION['announcement_csrf']=bin2hex(random_bytes(32));
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Method not allowed');}
$token=isset($_POST['csrf_token'])&&is_string($_POST['csrf_token'])?$_POST['csrf_token']:'';
if(!$token||!hash_equals($_SESSION['announcement_csrf'],$token)){$_SESSION['announcement_review_flash']='درخواست معتبر نیست.';header('Location: announcements.php');exit;}
$id=isset($_POST['announcement_id'])?(int)$_POST['announcement_id']:0;$decision=isset($_POST['decision'])&&is_string($_POST['decision'])?$_POST['decision']:'';
if($id<1||!in_array($decision,['approve','reject'],true)){$_SESSION['announcement_review_flash']='درخواست بررسی معتبر نیست.';header('Location: announcements.php');exit;}
$status=$decision==='approve'?'published':'rejected';$publishedAt=$decision==='approve'?date('Y-m-d H:i:s'):null;
$st=$pdo->prepare('UPDATE school_announcements SET status=?,published_at=? WHERE id=? AND status=?');$st->execute([$status,$publishedAt,$id,'pending']);
$_SESSION['announcement_review_flash']=$st->rowCount()?($decision==='approve'?'اطلاعیه تأیید و منتشر شد.':'اطلاعیه رد شد.'):'این اطلاعیه در صف بررسی نیست.';
header('Location: announcements.php');exit;