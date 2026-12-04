<?php
$requiredRole='admin';
require_once __DIR__.'/../includes/auth.php';
if(empty($_SESSION['discipline_admin_csrf'])) $_SESSION['discipline_admin_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['discipline_admin_csrf'];
function adminDisciplineEscape($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$error=''; $success=isset($_GET['updated'])?'وضعیت گزارش به‌روزرسانی شد.':'';
$allowed=array('pending','reviewed','resolved');
if($_SERVER['REQUEST_METHOD']==='POST'){
 $token=isset($_POST['csrf_token'])&&is_string($_POST['csrf_token'])?$_POST['csrf_token']:'';
 $id=isset($_POST['record_id'])&&is_scalar($_POST['record_id'])?(int)$_POST['record_id']:0;
 $status=isset($_POST['status'])&&is_string($_POST['status'])?$_POST['status']:'';
 if(!hash_equals($csrf,$token)) $error='درخواست معتبر نیست.';
 elseif($id<=0||!in_array($status,$allowed,true)) $error='اطلاعات ارسالی معتبر نیست.';
 else{$q=$pdo->prepare("UPDATE student_discipline_records SET status=? WHERE id=?");$q->execute(array($status,$id));if($q->rowCount()===0){$check=$pdo->prepare("SELECT id FROM student_discipline_records WHERE id=?");$check->execute(array($id));if(!$check->fetchColumn())$error='گزارش موردنظر پیدا نشد.';}if(!$error){header('Location: discipline.php?updated=1');exit;}}
}
$filter=isset($_GET['status'])&&is_string($_GET['status'])&&in_array($_GET['status'],$allowed,true)?$_GET['status']:'';
$sql="SELECT d.id,d.title,d.description,d.severity,d.status,d.parent_visible,d.created_at,s.id AS student_id,u.full_name AS student_name,c.class_name,tu.full_name AS teacher_name FROM student_discipline_records d INNER JOIN students s ON s.id=d.student_id INNER JOIN users u ON u.id=s.user_id INNER JOIN classes c ON c.id=d.class_id INNER JOIN users tu ON tu.id=d.teacher_id";
$params=array(); if($filter!==''){$sql.=" WHERE d.status=?";$params[]=$filter;} $sql.=" ORDER BY CASE d.status WHEN 'pending' THEN 0 WHEN 'reviewed' THEN 1 ELSE 2 END,d.created_at DESC,d.id DESC LIMIT 200";
$q=$pdo->prepare($sql);$q->execute($params);$records=$q->fetchAll(PDO::FETCH_ASSOC);
$severityLabels=array('notice'=>'تذکر','warning'=>'اخطار','serious'=>'مورد جدی');$statusLabels=array('pending'=>'در انتظار بررسی','reviewed'=>'بررسی‌شده','resolved'=>'رسیدگی‌شده');
?>
<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>مدیریت انضباطی | پودینه</title><link rel="stylesheet" href="../assets/css/liquid-glass.css"><style>
body{margin:0;padding:24px;background:#11101b;color:#f5f2ff;font-family:Tahoma,Arial,sans-serif}.wrap{max-width:1200px;margin:auto}.panel{background:#1c1a2a;border:1px solid #39334e;border-radius:20px;padding:20px;margin-top:18px}.back,button{display:inline-block;background:#a99aff;color:#171326;border:0;border-radius:10px;padding:10px 16px;text-decoration:none;font-weight:bold;cursor:pointer}select{background:#11101b;color:white;border:1px solid #51496d;padding:9px;border-radius:9px}table{width:100%;border-collapse:collapse}th,td{text-align:right;padding:11px;border-bottom:1px solid #39334e;vertical-align:top}.msg{padding:12px;background:#243c37;border-radius:9px;margin:12px 0}.err{background:#4a2934}small{color:#c3badf}@media(max-width:700px){body{padding:12px}.panel{overflow-x:auto;padding:12px}}
</style></head><body><main class="wrap"><a class="back" href="dashboard.php">بازگشت به پنل مدیر</a><h1>مدیریت گزارش‌های انضباطی</h1><p>گزارش‌ها حذف نمی‌شوند؛ مدیر می‌تواند وضعیت رسیدگی را تغییر دهد.</p><?php if($success):?><div class="msg"><?php echo adminDisciplineEscape($success);?></div><?php endif;?><?php if($error):?><div class="msg err"><?php echo adminDisciplineEscape($error);?></div><?php endif;?>
<section class="panel"><form method="get">فیلتر وضعیت <select name="status"><option value="">همه گزارش‌ها</option><?php foreach($statusLabels as $k=>$v):?><option value="<?php echo $k;?>" <?php echo $filter===$k?'selected':'';?>><?php echo $v;?></option><?php endforeach;?></select> <button type="submit">اعمال فیلتر</button></form></section>
<section class="panel"><table><thead><tr><th>دانش‌آموز</th><th>کلاس</th><th>گزارش</th><th>معلم ثبت‌کننده</th><th>قابل مشاهده برای والد</th><th>وضعیت و رسیدگی</th></tr></thead><tbody><?php foreach($records as $r):?><tr><td><?php echo adminDisciplineEscape($r['student_name']);?></td><td><?php echo adminDisciplineEscape($r['class_name']);?></td><td><strong><?php echo adminDisciplineEscape($r['title']);?></strong><br><?php echo adminDisciplineEscape($r['description']);?><br><small><?php echo $severityLabels[$r['severity']]??'—';?> | <?php echo adminDisciplineEscape($r['created_at']);?></small></td><td><?php echo adminDisciplineEscape($r['teacher_name']);?></td><td><?php echo (int)$r['parent_visible']===1?'بله':'خیر';?></td><td><form method="post"><input type="hidden" name="csrf_token" value="<?php echo adminDisciplineEscape($csrf);?>"><input type="hidden" name="record_id" value="<?php echo (int)$r['id'];?>"><select name="status"><?php foreach($statusLabels as $k=>$v):?><option value="<?php echo $k;?>" <?php echo $r['status']===$k?'selected':'';?>><?php echo $v;?></option><?php endforeach;?></select> <button type="submit">ذخیره</button></form></td></tr><?php endforeach;?><?php if(!$records):?><tr><td colspan="6">گزارشی برای نمایش وجود ندارد.</td></tr><?php endif;?></tbody></table></section></main></body></html>
