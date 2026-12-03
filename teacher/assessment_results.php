<?php
$requiredRole = 'teacher';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
date_default_timezone_set('Asia/Tehran');
function resultEscape($value){return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');}
$teacherId=(int)$_SESSION['user_id'];
$assessmentId=isset($_GET['id'])?(int)$_GET['id']:0;
if($assessmentId<=0){http_response_code(400);exit('شناسه آزمون معتبر نیست.');}
$assessmentQuery=$pdo->prepare('SELECT a.id,a.title,a.kind,a.subject_name,c.grade,c.class_name FROM teacher_assessments a JOIN classes c ON c.id=a.class_id AND c.is_active=1 AND c.grade IN (7,8,9) WHERE a.id=? AND a.teacher_id=? LIMIT 1');
$assessmentQuery->execute([$assessmentId,$teacherId]);
$assessment=$assessmentQuery->fetch(PDO::FETCH_ASSOC);
if(!$assessment){http_response_code(404);exit('آزمون پیدا نشد یا دسترسی ندارید.');}
$attemptQuery=$pdo->prepare('SELECT t.id,t.student_id,t.attempt_no,t.started_at,t.submitted_at,t.score,t.status,u.full_name,s.student_number FROM assessment_attempts t JOIN students s ON s.id=t.student_id JOIN users u ON u.id=s.user_id WHERE t.assessment_id=? ORDER BY t.submitted_at DESC,t.started_at DESC');
$attemptQuery->execute([$assessmentId]);$attempts=$attemptQuery->fetchAll(PDO::FETCH_ASSOC);
$submitted=0;$participantIds=[];$scores=[];
foreach($attempts as $attempt){$participantIds[(int)$attempt['student_id']]=true;if($attempt['status']==='submitted'&&$attempt['score']!==null){$submitted++;$scores[]=(float)$attempt['score'];}}
$participantCount=count($participantIds);$averageScore=$scores?array_sum($scores)/count($scores):null;
$scoreQuery=$pdo->prepare('SELECT COALESCE(SUM(points),0) FROM assessment_questions WHERE assessment_id=?');$scoreQuery->execute([$assessmentId]);$maxScore=(float)$scoreQuery->fetchColumn();
function resultCsvSafe($value){$value=(string)$value;if(preg_match('/^[=+\-@\t\r]/',$value))$value="'".$value;return $value;}
if(isset($_GET['export'])&&$_GET['export']==='csv'){
 header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="poodineh-assessment-'.$assessmentId.'.csv"');header('Cache-Control: no-store');
 echo "\xEF\xBB\xBF";$out=fopen('php://output','w');fputcsv($out,['نام دانش‌آموز','شماره دانش‌آموزی','شماره تلاش','وضعیت','نمره','شروع','ثبت نهایی'],',','"','\\');
 foreach($attempts as $attempt){$status=$attempt['status']==='submitted'?'ثبت نهایی':($attempt['status']==='timed_out'?'پایان زمان':'در حال پاسخ');fputcsv($out,[resultCsvSafe($attempt['full_name']),resultCsvSafe($attempt['student_number']), (int)$attempt['attempt_no'],resultCsvSafe($status),$attempt['score']===null?'':number_format((float)$attempt['score'],2),resultCsvSafe($attempt['started_at']),resultCsvSafe($attempt['submitted_at'])],',','"','\\');}
 fclose($out);exit;
}
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>نتایج آزمون | پودینه</title><link rel="stylesheet" href="../assets/css/main.css"><link rel="stylesheet" href="../assets/css/assessments.css"><link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>
<body class="assessments"><main class="shell"><header><div><small>POODINEH · TEACHER</small><h1>نتایج آزمون</h1><p><?php echo resultEscape($assessment['title']);?></p></div><a href="exams.php">بازگشت به آزمون‌ها</a></header><section class="panel"><h2><?php echo resultEscape($assessment['title']);?></h2><p>پایه <?php echo (int)$assessment['grade'];?> · <?php echo resultEscape($assessment['class_name'].' · '.$assessment['subject_name']);?></p><div class="grid"><article class="card"><small>شرکت‌کنندگان</small><h2><?php echo $participantCount;?></h2></article><article class="card"><small>تلاش‌های ثبت‌شده</small><h2><?php echo count($attempts);?></h2></article><article class="card"><small>پاسخ‌های نهایی</small><h2><?php echo $submitted;?></h2></article><article class="card"><small>میانگین نمره</small><h2><?php echo $averageScore===null?'—':number_format($averageScore,2);?> / <?php echo number_format($maxScore,2);?></h2></article></div><p><a class="action" href="assessment_results.php?id=<?php echo $assessmentId;?>&amp;export=csv">دانلود گزارش CSV</a></p><?php if(!$attempts):?><p class="notice">هنوز دانش‌آموزی آزمون را شروع نکرده است.</p><?php else:?><div class="results-table-wrap"><table class="results-table"><thead><tr><th>دانش‌آموز</th><th>شماره دانش‌آموزی</th><th>تلاش</th><th>وضعیت</th><th>نمره</th><th>زمان ثبت</th><th>بررسی پاسخ‌ها</th></tr></thead><tbody><?php foreach($attempts as $attempt):?><tr><td><?php echo resultEscape($attempt['full_name']);?></td><td><?php echo resultEscape($attempt['student_number']);?></td><td><?php echo (int)$attempt['attempt_no'];?></td><td><?php echo $attempt['status']==='submitted'?'ثبت نهایی':($attempt['status']==='timed_out'?'پایان زمان':'در حال پاسخ');?></td><td><?php echo $attempt['score']===null?'—':number_format((float)$attempt['score'],2);?></td><td><?php echo $attempt['submitted_at']?resultEscape($attempt['submitted_at']):resultEscape($attempt['started_at']);?></td><td><?php if (in_array($attempt['status'], ['submitted', 'timed_out'], true)): ?><a href="assessment_attempt_review.php?id=<?php echo $assessmentId;?>&amp;attempt_id=<?php echo (int)$attempt['id'];?>">بررسی پاسخ‌ها</a><?php else: ?><span>پس از ثبت نهایی قابل بررسی است</span><?php endif; ?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section></main></body></html>