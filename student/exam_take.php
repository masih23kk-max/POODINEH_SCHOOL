<?php
date_default_timezone_set('Asia/Tehran');$requiredRole='student';require_once __DIR__.'/../includes/auth.php';$uid=(int)$_SESSION['user_id'];if(empty($_SESSION['assessment_csrf']))$_SESSION['assessment_csrf']=bin2hex(random_bytes(32));
function takeEsc($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function takeFail($s){http_response_code(400);exit(takeEsc($s).' <a href="exams.php">بازگشت</a>');}
function takeDeadline($startedAt,$durationMinutes,$closesAt){$durationDeadline=strtotime($startedAt)+(int)$durationMinutes*60;return $closesAt!==null&&$closesAt!==''?min($durationDeadline,strtotime($closesAt)):$durationDeadline;}
$st=$pdo->prepare('SELECT id,class_id FROM students WHERE user_id=?');$st->execute([$uid]);$stu=$st->fetch(PDO::FETCH_ASSOC);if(!$stu)takeFail('حساب دانش‌آموز پیدا نشد.');
$id=(int)($_GET['id']??$_POST['assessment_id']??0);$st=$pdo->prepare('SELECT a.* FROM teacher_assessments a INNER JOIN classes active_class ON active_class.id=a.class_id AND active_class.is_active=1 AND active_class.grade IN (7,8,9) WHERE a.id=? AND a.class_id=? AND a.status=?');$st->execute([$id,$stu['class_id'],'published']);$a=$st->fetch(PDO::FETCH_ASSOC);if(!$a)takeFail('این آزمون برای کلاس شما نیست.');
$attemptId=(int)($_GET['attempt_id']??$_POST['attempt_id']??0);$attempt=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 $token=(string)($_POST['csrf_token']??'');if(!hash_equals($_SESSION['assessment_csrf'],$token))takeFail('درخواست نامعتبر');
 if(($_POST['action']??'')==='start'){
  $now=time();if(($a['opens_at']!==null&&$now<strtotime($a['opens_at']))||($a['closes_at']!==null&&$now>strtotime($a['closes_at'])))takeFail('زمان آزمون نیست.');
  try{$pdo->beginTransaction();$lockSql=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?'SELECT id FROM students WHERE id=? FOR UPDATE':'SELECT id FROM students WHERE id=?';$lockStudent=$pdo->prepare($lockSql);$lockStudent->execute([(int)$stu['id']]);if(!$lockStudent->fetchColumn())throw new RuntimeException('حساب دانش‌آموز پیدا نشد.');$st=$pdo->prepare('SELECT COUNT(*) FROM assessment_attempts WHERE assessment_id=? AND student_id=?');$st->execute([$id,$stu['id']]);$n=(int)$st->fetchColumn()+1;$limit=$a['kind']==='exam'?1:(int)$a['attempt_limit'];$st=$pdo->prepare('SELECT COUNT(*) FROM assessment_attempts WHERE assessment_id=? AND student_id=? AND status=?');$st->execute([$id,$stu['id'],'in_progress']);if((int)$st->fetchColumn()>0)throw new RuntimeException('یک تلاش در حال اجرا دارید؛ ابتدا همان را تکمیل کنید.');if($n>$limit)throw new RuntimeException('تعداد تلاش مجاز تمام شده.');$st=$pdo->prepare('INSERT INTO assessment_attempts(assessment_id,student_id,attempt_no,started_at,status) VALUES(?,?,?,?,?)');$st->execute([$id,$stu['id'],$n,date('Y-m-d H:i:s'),'in_progress']);$attemptId=(int)$pdo->lastInsertId();$pdo->commit();header('Location: exam_take.php?id='.$id.'&attempt_id='.$attemptId);exit;}catch(Exception $e){if($pdo->inTransaction())$pdo->rollBack();takeFail($e instanceof RuntimeException?$e->getMessage():'شروع آزمون ناموفق بود.');}
 }
 if(($_POST['action']??'')==='submit'&&$attemptId>0){
  try{
   $pdo->beginTransaction();
   $driver=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
   $attemptSql='SELECT * FROM assessment_attempts WHERE id=? AND assessment_id=? AND student_id=?'.($driver==='mysql'?' FOR UPDATE':'');
   $st=$pdo->prepare($attemptSql);$st->execute([$attemptId,$id,$stu['id']]);$attempt=$st->fetch(PDO::FETCH_ASSOC);
   if(!$attempt)throw new RuntimeException('تلاش آزمون پیدا نشد.');
   if($attempt['status']!=='in_progress'){$pdo->rollBack();header('Location: exam_take.php?id='.$id.'&attempt_id='.$attemptId);exit;}
   $deadline=takeDeadline($attempt['started_at'],$a['duration_minutes'],$a['closes_at']);
   $expired=time()>$deadline;
   $st=$pdo->prepare('SELECT id,correct_option,points FROM assessment_questions WHERE assessment_id=? ORDER BY sort_order,id');$st->execute([$id]);$qs=$st->fetchAll(PDO::FETCH_ASSOC);
   $ans=isset($_POST['answers'])&&is_array($_POST['answers'])?$_POST['answers']:[];$score=0;
   $saveAnswer=$pdo->prepare('INSERT INTO assessment_attempt_answers(attempt_id,question_id,selected_option,is_correct,awarded_points) VALUES(?,?,?,?,?)');
   foreach($qs as $q){
    $v=(!$expired&&isset($ans[$q['id']])&&is_string($ans[$q['id']]))?strtolower($ans[$q['id']]):'';
    if(!in_array($v,['a','b','c','d'],true))$v='';
    $correct=($v!==''&&$v===$q['correct_option']);$points=$correct?(float)$q['points']:0.0;$score+=$points;
    $saveAnswer->execute([$attemptId,(int)$q['id'],$v!==''?$v:null,$correct?1:0,$points]);
   }
   $st=$pdo->prepare('UPDATE assessment_attempts SET submitted_at=?,score=?,status=? WHERE id=? AND status=?');
   $st->execute([date('Y-m-d H:i:s'),$score,$expired?'timed_out':'submitted',$attemptId,'in_progress']);
   if($st->rowCount()!==1)throw new RuntimeException('وضعیت تلاش آزمون تغییر کرده است.');
   $pdo->commit();header('Location: exam_take.php?id='.$id.'&attempt_id='.$attemptId);exit;
  }catch(Exception $e){if($pdo->inTransaction())$pdo->rollBack();takeFail($e instanceof RuntimeException?$e->getMessage():'ثبت پاسخ ناموفق بود.');}
 }
}
if($attemptId){$st=$pdo->prepare('SELECT * FROM assessment_attempts WHERE id=? AND assessment_id=? AND student_id=?');$st->execute([$attemptId,$id,$stu['id']]);$attempt=$st->fetch(PDO::FETCH_ASSOC);if(!$attempt)takeFail('تلاش آزمون پیدا نشد.');if($attempt['status']==='in_progress'&&time()>takeDeadline($attempt['started_at'],$a['duration_minutes'],$a['closes_at'])){$pdo->prepare('UPDATE assessment_attempts SET submitted_at=?,score=0,status=? WHERE id=? AND status=?')->execute([date('Y-m-d H:i:s'),'timed_out',$attemptId,'in_progress']);$attempt['status']='timed_out';$attempt['score']=0;}}
$qs=[];if($attempt&&$attempt['status']==='in_progress'){$st=$pdo->prepare('SELECT id,question_text,option_a,option_b,option_c,option_d,points FROM assessment_questions WHERE assessment_id=? ORDER BY sort_order,id');$st->execute([$id]);$qs=$st->fetchAll(PDO::FETCH_ASSOC);}
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php echo takeEsc($a['title']);?></title><link rel="stylesheet" href="../assets/css/assessments.css"><link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>
<body class="assessments"><main class="shell"><header><h1><?php echo takeEsc($a['title']);?></h1><a href="exams.php">فهرست آزمون‌ها</a></header><?php if(!$attempt):?><section class="panel"><p>مدت آزمون <?php echo (int)$a['duration_minutes'];?> دقیقه است. پس از شروع، زمان محاسبه می‌شود.</p><form method="post"><input type="hidden" name="csrf_token" value="<?php echo takeEsc($_SESSION['assessment_csrf']);?>"><input type="hidden" name="assessment_id" value="<?php echo $id;?>"><button name="action" value="start">شروع آزمون</button></form></section><?php elseif($attempt['status']==='in_progress'):?><form method="post" class="panel" id="answerForm"><input type="hidden" name="csrf_token" value="<?php echo takeEsc($_SESSION['assessment_csrf']);?>"><input type="hidden" name="assessment_id" value="<?php echo $id;?>"><input type="hidden" name="attempt_id" value="<?php echo $attemptId;?>"><input type="hidden" name="action" value="submit"><div class="timer" data-deadline="<?php echo takeDeadline($attempt['started_at'],$a['duration_minutes'],$a['closes_at']);?>">زمان باقی‌مانده <b id="timer">--:--</b></div><?php foreach($qs as $i=>$q):?><fieldset><legend><?php echo ($i+1).'. '.takeEsc($q['question_text']);?></legend><?php foreach(['a'=>'option_a','b'=>'option_b','c'=>'option_c','d'=>'option_d'] as $k=>$col):?><label class="choice"><input type="radio" name="answers[<?php echo (int)$q['id'];?>]" value="<?php echo $k;?>"> <?php echo takeEsc($q[$col]);?></label><?php endforeach;?></fieldset><?php endforeach;?><button>ثبت نهایی پاسخ‌ها</button></form><script>(function(){var w=document.querySelector('.timer'),t=document.getElementById('timer'),f=document.getElementById('answerForm'),d=Number(w.dataset.deadline)*1000,s=false;function tick(){var n=Math.max(0,Math.ceil((d-Date.now())/1000));t.textContent=Math.floor(n/60)+':'+String(n%60).padStart(2,'0');if(n===0&&!s){s=true;f.submit();}}tick();setInterval(tick,1000);})();</script><?php else:?><section class="panel"><h2>نتیجه آزمون</h2><p>امتیاز شما: <strong><?php echo takeEsc($attempt['score']);?></strong></p><p>تلاش ثبت شده است.</p></section><?php endif;?></main></body></html>