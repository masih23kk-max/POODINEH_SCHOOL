<?php
$requiredRole = 'teacher';
require_once __DIR__ . '/../includes/auth.php';
date_default_timezone_set('Asia/Tehran');
$teacherId = (int) $_SESSION['user_id'];
if (empty($_SESSION['discipline_teacher_csrf'])) {
    $_SESSION['discipline_teacher_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['discipline_teacher_csrf'];
function teacherDisciplineEscape($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$classesStmt = $pdo->prepare("SELECT DISTINCT c.id,c.grade,c.class_name FROM teacher_assignments ta INNER JOIN classes c ON c.id=ta.class_id WHERE ta.teacher_id=? AND c.is_active=1 AND c.grade IN (7,8,9) ORDER BY c.grade,c.class_name");
$classesStmt->execute(array($teacherId));
$classes = $classesStmt->fetchAll(PDO::FETCH_ASSOC);
$allowed = array_map('intval', array_column($classes, 'id'));
$classId = isset($_REQUEST['class_id']) && is_scalar($_REQUEST['class_id']) ? (int)$_REQUEST['class_id'] : 0;
$error = '';
$success = isset($_GET['saved']) ? 'گزارش انضباطی با موفقیت ثبت شد.' : '';
if ($classId && !in_array($classId, $allowed, true)) { http_response_code(403); exit('این کلاس به شما اختصاص داده نشده است.'); }
$students = array();
if ($classId) {
    $q=$pdo->prepare("SELECT s.id,u.full_name,s.student_number FROM students s INNER JOIN users u ON u.id=s.user_id WHERE s.class_id=? AND u.role='student' AND u.is_active=1 ORDER BY u.full_name");
    $q->execute(array($classId)); $students=$q->fetchAll(PDO::FETCH_ASSOC);
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $token=isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    $studentId=isset($_POST['student_id']) && is_scalar($_POST['student_id']) ? (int)$_POST['student_id'] : 0;
    $title=isset($_POST['title']) && is_string($_POST['title']) ? trim($_POST['title']) : '';
    $description=isset($_POST['description']) && is_string($_POST['description']) ? trim($_POST['description']) : '';
    $severity=isset($_POST['severity']) && is_string($_POST['severity']) ? $_POST['severity'] : '';
    $parentVisible=isset($_POST['parent_visible']) && $_POST['parent_visible']==='1' ? 1 : 0;
    if (!hash_equals($csrf,$token)) $error='درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.';
    elseif (!$classId || !in_array($classId,$allowed,true)) $error='کلاس انتخاب‌شده معتبر نیست.';
    elseif ($studentId<=0 || !in_array($studentId,array_map('intval',array_column($students,'id')),true)) $error='دانش‌آموز انتخاب‌شده متعلق به این کلاس نیست.';
    elseif (mb_strlen($title,'UTF-8')<3 || mb_strlen($title,'UTF-8')>150) $error='عنوان باید بین ۳ تا ۱۵۰ نویسه باشد.';
    elseif (mb_strlen($description,'UTF-8')>3000) $error='توضیحات نباید بیشتر از ۳۰۰۰ نویسه باشد.';
    elseif (!in_array($severity,array('notice','warning','serious'),true)) $error='سطح تذکر معتبر نیست.';
    else {
        $save=$pdo->prepare("INSERT INTO student_discipline_records (student_id,class_id,teacher_id,title,description,severity,parent_visible) VALUES (?,?,?,?,?,?,?)");
        $save->execute(array($studentId,$classId,$teacherId,$title,$description,$severity,$parentVisible));
        header('Location: discipline.php?class_id='.$classId.'&saved=1'); exit;
    }
}
$list=$pdo->prepare("SELECT d.id,d.title,d.description,d.severity,d.status,d.parent_visible,d.created_at,u.full_name AS student_name,c.class_name FROM student_discipline_records d INNER JOIN students s ON s.id=d.student_id INNER JOIN users u ON u.id=s.user_id INNER JOIN classes c ON c.id=d.class_id WHERE d.teacher_id=? ORDER BY d.created_at DESC,d.id DESC LIMIT 100");
$list->execute(array($teacherId)); $records=$list->fetchAll(PDO::FETCH_ASSOC);
$severityLabels=array('notice'=>'تذکر','warning'=>'اخطار','serious'=>'مورد جدی');
$statusLabels=array('pending'=>'در انتظار بررسی','reviewed'=>'بررسی‌شده','resolved'=>'رسیدگی‌شده');
?>
<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>ثبت انضباطی | پودینه</title><link rel="stylesheet" href="../assets/css/liquid-glass.css"><style>
body{margin:0;background:#11101b;color:#f5f2ff;font-family:Tahoma,Arial,sans-serif;padding:24px}.wrap{max-width:1100px;margin:auto}.panel{background:#1c1a2a;border:1px solid #39334e;border-radius:20px;padding:22px;margin:18px 0}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}input,select,textarea{width:100%;box-sizing:border-box;padding:12px;border-radius:10px;border:1px solid #51496d;background:#11101b;color:#fff;margin-top:7px}textarea{min-height:100px}button,.back{display:inline-block;background:#a99aff;color:#171326;border:0;border-radius:10px;padding:12px 20px;font-weight:bold;text-decoration:none;cursor:pointer;margin-top:14px}.msg{padding:12px;border-radius:10px;background:#243c37;margin:12px 0}.err{background:#4a2934}table{width:100%;border-collapse:collapse}th,td{text-align:right;padding:12px;border-bottom:1px solid #39334e}small{color:#c3badf}@media(max-width:600px){body{padding:12px}.panel{padding:14px;overflow-x:auto}}
</style></head><body><main class="wrap"><a class="back" href="dashboard.php">بازگشت به پنل معلم</a><h1>ثبت گزارش انضباطی دانش‌آموز</h1><p>ثبت گزارش فقط برای کلاس‌های اختصاص‌یافته به شما امکان‌پذیر است.</p>
<?php if($success): ?><div class="msg"><?php echo teacherDisciplineEscape($success); ?></div><?php endif; ?><?php if($error): ?><div class="msg err"><?php echo teacherDisciplineEscape($error); ?></div><?php endif; ?>
<section class="panel"><form method="get"><label>انتخاب کلاس<select name="class_id" required><option value="">انتخاب کنید</option><?php foreach($classes as $c): ?><option value="<?php echo (int)$c['id']; ?>" <?php echo $classId===(int)$c['id']?'selected':''; ?>>پایه <?php echo (int)$c['grade']; ?> - <?php echo teacherDisciplineEscape($c['class_name']); ?></option><?php endforeach; ?></select></label><button type="submit">نمایش دانش‌آموزان</button></form>
<?php if($classId): ?><form method="post"><input type="hidden" name="csrf_token" value="<?php echo teacherDisciplineEscape($csrf); ?>"><input type="hidden" name="class_id" value="<?php echo $classId; ?>"><div class="grid"><label>دانش‌آموز<select name="student_id" required><option value="">انتخاب دانش‌آموز</option><?php foreach($students as $s): ?><option value="<?php echo (int)$s['id']; ?>"><?php echo teacherDisciplineEscape($s['full_name']); ?></option><?php endforeach; ?></select></label><label>نوع گزارش<select name="severity"><option value="notice">تذکر</option><option value="warning">اخطار</option><option value="serious">مورد جدی</option></select></label><label>عنوان<input name="title" maxlength="150" required></label></div><label>شرح موضوع<textarea name="description" maxlength="3000"></textarea></label><label><input style="width:auto" type="checkbox" name="parent_visible" value="1" checked> والد دانش‌آموز بتواند این گزارش را ببیند</label><br><button type="submit">ثبت گزارش</button></form><?php endif; ?></section>
<section class="panel"><h2>گزارش‌های ثبت‌شده توسط من</h2><table><thead><tr><th>دانش‌آموز</th><th>کلاس</th><th>عنوان</th><th>نوع</th><th>وضعیت</th><th>تاریخ</th></tr></thead><tbody><?php foreach($records as $r): ?><tr><td><?php echo teacherDisciplineEscape($r['student_name']); ?></td><td><?php echo teacherDisciplineEscape($r['class_name']); ?></td><td><?php echo teacherDisciplineEscape($r['title']); ?><br><small><?php echo teacherDisciplineEscape($r['description']); ?></small></td><td><?php echo $severityLabels[$r['severity']]??'—'; ?></td><td><?php echo $statusLabels[$r['status']]??'—'; ?></td><td><?php echo teacherDisciplineEscape($r['created_at']); ?></td></tr><?php endforeach; ?><?php if(!$records): ?><tr><td colspan="6">هنوز گزارشی ثبت نکرده‌اید.</td></tr><?php endif; ?></tbody></table></section></main></body></html>
