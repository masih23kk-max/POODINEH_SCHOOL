<?php
$requiredRole='teacher';
require_once __DIR__.'/../includes/auth.php';
date_default_timezone_set('Asia/Tehran');
function attemptReviewEsc($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
$teacherId=(int)$_SESSION['user_id'];
$assessmentId=(int)($_GET['id']??0);
$attemptId=(int)($_GET['attempt_id']??0);
if($assessmentId<=0||$attemptId<=0){http_response_code(400);exit('شناسه آزمون یا تلاش معتبر نیست.');}
$st=$pdo->prepare('SELECT a.id,a.title,a.subject_name,c.grade,c.class_name FROM teacher_assessments a JOIN classes c ON c.id=a.class_id AND c.is_active=1 AND c.grade IN (7,8,9) WHERE a.id=? AND a.teacher_id=? LIMIT 1');
$st->execute([$assessmentId,$teacherId]);$assessment=$st->fetch(PDO::FETCH_ASSOC);
if(!$assessment){http_response_code(404);exit('آزمون پیدا نشد یا دسترسی ندارید.');}
$st=$pdo->prepare('SELECT t.id,t.attempt_no,t.started_at,t.submitted_at,t.score,t.status,u.full_name,s.student_number FROM assessment_attempts t JOIN students s ON s.id=t.student_id JOIN users u ON u.id=s.user_id WHERE t.id=? AND t.assessment_id=? AND t.status IN (?,?) LIMIT 1');
$st->execute([$attemptId,$assessmentId,'submitted','timed_out']);$attempt=$st->fetch(PDO::FETCH_ASSOC);
if(!$attempt){http_response_code(404);exit('تلاش آزمون پیدا نشد.');}
$st=$pdo->prepare('SELECT q.question_text,q.option_a,q.option_b,q.option_c,q.option_d,q.correct_option,q.points,aa.selected_option,aa.is_correct,aa.awarded_points FROM assessment_attempt_answers aa JOIN assessment_questions q ON q.id=aa.question_id WHERE aa.attempt_id=? AND q.assessment_id=? ORDER BY q.sort_order,q.id');
$st->execute([$attemptId,$assessmentId]);$answers=$st->fetchAll(PDO::FETCH_ASSOC);
$options=['a'=>'الف','b'=>'ب','c'=>'ج','d'=>'د'];
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>بررسی پاسخ‌ها | پودینه</title><link rel="stylesheet" href="../assets/css/main.css"><link rel="stylesheet" href="../assets/css/assessments.css"><link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>
<body class="assessments"><main class="shell"><header><div><small>POODINEH · TEACHER</small><h1>بررسی پاسخ‌های آزمون</h1><p><?php echo attemptReviewEsc($assessment['title']);?></p></div><a href="assessment_results.php?id=<?php echo $assessmentId;?>">بازگشت به نتایج</a></header><section class="panel"><h2><?php echo attemptReviewEsc($attempt['full_name']);?></h2><p>شماره دانش‌آموزی: <?php echo attemptReviewEsc($attempt['student_number']);?> · تلاش شماره <?php echo (int)$attempt['attempt_no'];?> · نمره <?php echo attemptReviewEsc($attempt['score']);?></p><?php if(!$answers):?><p class="notice">برای این تلاش پاسخ جزئی ذخیره نشده است؛ ممکن است مربوط به آزمونی باشد که پیش از فعال‌شدن بررسی سؤال‌به‌سؤال انجام شده است.</p><?php else:foreach($answers as $i=>$answer):$chosen=$answer['selected_option']&&isset($options[$answer['selected_option']])?$options[$answer['selected_option']].' · '.$answer['option_'. $answer['selected_option']]: 'بدون پاسخ';$correct=$options[$answer['correct_option']].' · '.$answer['option_'.$answer['correct_option']];?><article class="card"><h3><?php echo ($i+1).'. '.attemptReviewEsc($answer['question_text']);?></h3><p>پاسخ دانش‌آموز: <?php echo attemptReviewEsc($chosen);?></p><p>پاسخ صحیح: <?php echo attemptReviewEsc($correct);?></p><p><?php echo (int)$answer['is_correct']===1?'درست':'نادرست';?> · امتیاز <?php echo attemptReviewEsc($answer['awarded_points']);?> از <?php echo attemptReviewEsc($answer['points']);?></p></article><?php endforeach;endif;?></section></main></body></html>