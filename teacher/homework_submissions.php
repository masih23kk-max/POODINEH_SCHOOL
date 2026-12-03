<?php
$requiredRole = 'teacher';
require_once __DIR__ . '/../includes/auth.php';
date_default_timezone_set('Asia/Tehran');
require_once __DIR__ . '/../config/database.php';

$teacherId = (int) $_SESSION['user_id'];

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function persianNumber($number)
{
    return str_replace(
        range(0, 9),
        ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'],
        (string) $number
    );
}

/* توکن امنیتی فرم */

if (empty($_SESSION['homework_review_token'])) {
    $_SESSION['homework_review_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['homework_review_token'];

$message = '';
$messageType = '';
$loadError = '';

$selectedHomeworkId = isset($_GET['homework_id'])
    ? (int) $_GET['homework_id']
    : 0;

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

/* حفظ شناسه تکلیف هنگام ارسال فرم */

if ($isPost) {
    $selectedHomeworkId = isset($_POST['homework_id'])
        ? (int) $_POST['homework_id']
        : 0;

    if ($selectedHomeworkId < 0) {
        $selectedHomeworkId = 0;
        $loadError = 'شناسه تکلیف معتبر نیست.';
    }
}

/* بررسی مالکیت تکلیف انتخاب‌شده */

if ($selectedHomeworkId > 0 && $loadError === '') {
    try {
        $homeworkCheck = $pdo->prepare(
            "SELECT h.id
             FROM teacher_homework h
             INNER JOIN classes active_homework_class
                ON active_homework_class.id = h.class_id
               AND active_homework_class.is_active = 1
             WHERE h.id = ?
               AND h.teacher_id = ?
             LIMIT 1"
        );

        $homeworkCheck->execute([
            $selectedHomeworkId,
            $teacherId
        ]);

        if (!$homeworkCheck->fetch(PDO::FETCH_ASSOC)) {
            $loadError = 'تکلیف موردنظر پیدا نشد یا به شما تعلق ندارد.';
        }

    } catch (PDOException $error) {
        $loadError = 'خطا در بررسی تکلیف انتخاب‌شده.';
    }
}

/* ثبت بررسی معلم */

if ($isPost && $loadError === '') {

    $postedToken = isset($_POST['csrf_token']) &&
                   is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (!hash_equals($csrfToken, $postedToken)) {

        $message = 'درخواست معتبر نیست. صفحه را تازه کنید.';
        $messageType = 'error';

    } else {

        $submissionId = isset($_POST['submission_id'])
            ? (int) $_POST['submission_id']
            : 0;

        $status = isset($_POST['status']) &&
                  is_string($_POST['status'])
            ? $_POST['status']
            : '';

        $feedback = isset($_POST['teacher_feedback']) &&
                    is_string($_POST['teacher_feedback'])
            ? trim($_POST['teacher_feedback'])
            : '';

        $gradeInput = isset($_POST['grade']) &&
                      is_string($_POST['grade'])
            ? trim($_POST['grade'])
            : '';

        $allowedStatuses = [
            'reviewed',
            'needs_revision'
        ];

        if (
            $submissionId <= 0 ||
            !in_array($status, $allowedStatuses, true)
        ) {

            $message = 'اطلاعات بررسی معتبر نیست.';
            $messageType = 'error';

        } elseif (strlen($feedback) > 8000) {

            $message = 'طول بازخورد بیش از حد مجاز است.';
            $messageType = 'error';

        } else {

            $grade = null;
            $gradeValid = true;

            if ($gradeInput !== '') {

                if (
                    !is_numeric($gradeInput) ||
                    !is_finite((float) $gradeInput) ||
                    (float) $gradeInput < 0 ||
                    (float) $gradeInput > 20
                ) {
                    $gradeValid = false;
                } else {
                    $grade = (float) $gradeInput;
                }
            }

            if (!$gradeValid) {

                $message = 'نمره باید بین ۰ تا ۲۰ باشد.';
                $messageType = 'error';

            } else {

                try {

                    /*
                     * بررسی مالکیت ارسال و ذخیره تغییرات
                     * در یک تراکنش انجام می‌شود.
                     */

                    $pdo->beginTransaction();

                    $checkStmt = $pdo->prepare(
                        "SELECT sub.id
                         FROM student_homework_submissions sub
                         INNER JOIN teacher_homework h
                            ON h.id = sub.homework_id
                         INNER JOIN classes c
                            ON c.id = h.class_id
                           AND c.is_active = 1
                         WHERE sub.id = ?
                           AND h.teacher_id = ?
                           AND (? = 0 OR h.id = ?)
                         LIMIT 1"
                    );

                    $checkStmt->execute([
                        $submissionId,
                        $teacherId,
                        $selectedHomeworkId,
                        $selectedHomeworkId
                    ]);

                    $ownedSubmission = $checkStmt->fetch(
                        PDO::FETCH_ASSOC
                    );

                    if (!$ownedSubmission) {

                        $pdo->rollBack();

                        $message = 'این ارسال برای شما قابل دسترسی نیست.';
                        $messageType = 'error';

                    } else {

                        $updateStmt = $pdo->prepare(
                            "UPDATE student_homework_submissions
                             SET status = ?,
                                 teacher_feedback = ?,
                                 grade = ?
                             WHERE id = ?"
                        );

                        $updateStmt->execute([
                            $status,
                            $feedback !== '' ? $feedback : null,
                            $grade,
                            $submissionId
                        ]);

                        $pdo->commit();

                        $message = 'بررسی تکلیف با موفقیت ثبت شد.';
                        $messageType = 'success';
                    }

                } catch (PDOException $error) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    $message = 'خطا در ذخیره بررسی تکلیف.';
                    $messageType = 'error';
                }
            }
        }
    }
}

/* دریافت ارسال‌های دانش‌آموزان */

$submissions = [];

if ($loadError === '') {
    try {

        $stmt = $pdo->prepare(
            "SELECT
                sub.id AS submission_id,
                sub.answer_text,
                sub.file_name,
                sub.status,
                sub.teacher_feedback,
                sub.grade,
                sub.submitted_at,

                h.id AS homework_id,
                h.title AS homework_title,
                h.subject_name,
                h.due_at,

                stu.id AS student_id,
                stu.student_number,

                studentUser.full_name AS student_name,

                homework_class.grade AS class_grade,
                homework_class.class_name

             FROM student_homework_submissions sub

             INNER JOIN teacher_homework h
                ON h.id = sub.homework_id

             INNER JOIN students stu
                ON stu.id = sub.student_id

             INNER JOIN users studentUser
                ON studentUser.id = stu.user_id

             INNER JOIN classes homework_class
                ON homework_class.id = h.class_id
               AND homework_class.is_active = 1

             WHERE h.teacher_id = ?
               AND (? = 0 OR h.id = ?)

             ORDER BY
                sub.submitted_at DESC,
                sub.id DESC

             LIMIT 300"
        );

        $stmt->execute([
            $teacherId,
            $selectedHomeworkId,
            $selectedHomeworkId
        ]);

        $submissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $error) {
        $loadError = 'خطا در دریافت ارسال‌های دانش‌آموزان.';
    }
}
?>


<!DOCTYPE html>


<html lang="fa" dir="rtl">


<head>
    <meta charset="UTF-8">


<meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

<title>بررسی تکالیف | پودینه</title>

<link
        rel="stylesheet"
        href="../assets/css/main.css"
    >

<style>
html {
min-height: 100%;
background: #11101b;
}

body {
margin: 0;
min-height: 100vh;
background: #11101b !important;
color: #f5f3ff;
font-family: Tahoma, Arial, sans-serif;
}

.review-page {
min-height: 100vh;
padding: 30px;
box-sizing: border-box;
background: #11101b;
}

.review-container {
max-width: 1100px;
margin: 0 auto;
}

.review-back {
display: inline-block;
margin-bottom: 25px;
color: #a99aff;
text-decoration: none;
}

.review-header {
padding: 25px;
margin-bottom: 25px;
border-radius: 22px;
background: #1c1a2a;
border: 1px solid rgba(169,154,255,.16);
}

.review-header h1 {
margin: 0 0 12px;
color: #c9c0ff;
font-size: 24px;
}

.review-header p {
margin: 0;
color: #aaa6c5;
line-height: 2;
}

.review-message {
padding: 15px 20px;
margin-bottom: 20px;
border-radius: 14px;
line-height: 2;
}

.review-message.success {
color: #7de0c0;
background: rgba(125,224,192,.1);
border: 1px solid rgba(125,224,192,.2);
}

.review-message.error {
color: #ffb17d;
background: rgba(255,177,125,.1);
border: 1px solid rgba(255,177,125,.2);
}

.submission-list {
display: grid;
gap: 20px;
}

.submission-card {
padding: 24px;
border-radius: 20px;
background: #1c1a2a;
border: 1px solid rgba(169,154,255,.15);
}

.submission-card h2 {
margin: 0 0 12px;
color: #c9c0ff;
font-size: 20px;
}

.submission-subject {
display: inline-block;
padding: 7px 12px;
margin-bottom: 12px;
border-radius: 9px;
color: #7de0c0;
background: rgba(125,224,192,.1);
font-size: 13px;
}

.student-details {
color: #aaa6c5;
font-size: 13px;
line-height: 2.2;
}

.answer-box {
margin-top: 18px;
padding: 18px;
border-radius: 14px;
background: #11101b;
border: 1px solid #302c40;
}

.answer-title {
margin-bottom: 12px;
color: #a99aff;
font-weight: bold;
}

.answer-text {
color: #e4e0f5;
line-height: 2;
white-space: pre-wrap;
overflow-wrap: anywhere;
}

.submission-image {
display: inline-block;
margin-top: 15px;
padding: 10px 16px;
border-radius: 10px;
background: rgba(130,201,255,.1);
color: #82c9ff;
text-decoration: none;
}

.submission-image:hover {
background: rgba(130,201,255,.18);
}

.review-form {
margin-top: 20px;
padding-top: 20px;
border-top: 1px solid #302c40;
}

.review-form label {
display: block;
margin: 15px 0 8px;
color: #c9c0ff;
}

.review-form textarea,
.review-form input,
.review-form select {
width: 100%;
box-sizing: border-box;
padding: 12px;
border-radius: 11px;
border: 1px solid #39344f;
background: #11101b;
color: #f5f3ff;
font: inherit;
}

.review-form textarea {
min-height: 100px;
resize: vertical;
line-height: 1.8;
}

.review-form select {
cursor: pointer;
}

.review-button {
margin-top: 18px;
padding: 12px 22px;
border: none;
border-radius: 11px;
background: #a99aff;
color: #171326;
font: inherit;
font-weight: bold;
cursor: pointer;
}

.review-button:hover {
background: #c1b6ff;
}

.current-status {
margin-top: 12px;
font-size: 13px;
line-height: 2;
}

.status-reviewed {
color: #7de0c0;
}

.status-revision {
color: #ffb17d;
}

.status-submitted {
color: #82c9ff;
}

.review-empty {
padding: 35px 20px;
text-align: center;
color: #aaa6c5;
background: #1c1a2a;
border-radius: 18px;
line-height: 2;
}

.review-empty h2 {
color: #c9c0ff;
}

@media (max-width: 650px) {
.review-page {
padding: 15px;
}

.review-header,
.submission-card {
padding: 18px;
}

.review-header h1 {
font-size: 21px;
}
}
</style>

<link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>


<body>


<main class="review-page">


<div class="review-container">

<?php if ($selectedHomeworkId > 0): ?>

<a
                href="homework.php"
                class="review-back"
            >
← بازگشت به فهرست تکالیف
</a>

<?php else: ?>

<a
                href="dashboard.php"
                class="review-back"
            >
← بازگشت به داشبورد معلم
</a>

<?php endif; ?>

<section class="review-header">

<h1>
<?php if ($selectedHomeworkId > 0): ?>
بررسی پاسخ‌های این تکلیف
<?php else: ?>
بررسی تکالیف دانش‌آموزان
<?php endif; ?>
</h1>

<p>
پاسخ‌ها و تصاویر ارسال‌شده را بررسی کنید،
بازخورد بنویسید و وضعیت تکلیف را مشخص کنید.
</p>

</section>

<?php if ($message !== ''): ?>

<div class="review-message <?php echo e($messageType); ?>">
<?php echo e($message); ?>
</div>

<?php endif; ?>

<?php if ($loadError !== ''): ?>

<div class="review-message error">
<?php echo e($loadError); ?>
</div>

<?php elseif (!empty($submissions)): ?>

<div class="submission-list">

<?php foreach ($submissions as $submission): ?>

<article class="submission-card">

<span class="submission-subject">
<?php echo e($submission['subject_name']); ?>
</span>

<h2>
<?php echo e($submission['homework_title']); ?>
</h2>

<div class="student-details">

دانش‌آموز:
<?php echo e($submission['student_name']); ?>

<br>

پایه:
<?php echo e(persianNumber($submission['class_grade'])); ?>

|

کلاس:
<?php echo e($submission['class_name']); ?>

<br>

شماره دانش‌آموزی:
<?php echo e(persianNumber($submission['student_number'])); ?>

<br>

زمان ارسال:
<?php echo e($submission['submitted_at']); ?>

</div>

<div class="current-status">

<?php if ($submission['status'] === 'reviewed'): ?>

<span class="status-reviewed">
✓ بررسی شده
</span>

<?php elseif ($submission['status'] === 'needs_revision'): ?>

<span class="status-revision">
نیاز به اصلاح
</span>

<?php else: ?>

<span class="status-submitted">
ارسال شده و منتظر بررسی
</span>

<?php endif; ?>

</div>

<div class="answer-box">

<div class="answer-title">
پاسخ دانش‌آموز
</div>

<?php if (!empty($submission['answer_text'])): ?>

<div class="answer-text">
<?php echo e($submission['answer_text']); ?>
</div>

<?php else: ?>

<div class="answer-text">
پاسخ متنی ارسال نشده است.
</div>

<?php endif; ?>

<?php if (!empty($submission['file_name'])): ?>

<a
                                    class="submission-image"
                                    href="homework_file.php?submission_id=<?php echo (int) $submission['submission_id']; ?>"
                                    target="_blank"
                                    rel="noopener"
                                >
مشاهده تصویر تکلیف
</a>

<?php endif; ?>

</div>

<form
                            method="POST"
                            class="review-form"
                        >

<input
                                type="hidden"
                                name="csrf_token"
                                value="<?php echo e($csrfToken); ?>"
                            >

<input
                                type="hidden"
                                name="submission_id"
                                value="<?php echo (int) $submission['submission_id']; ?>"
                            >

<input
                                type="hidden"
                                name="homework_id"
                                value="<?php echo (int) $selectedHomeworkId; ?>"
                            >

<label>
وضعیت تکلیف
</label>

<select name="status" required>

    <option
        value=""
        disabled
        <?php
        echo !in_array(
            $submission['status'],
            ['reviewed', 'needs_revision'],
            true
        ) ? 'selected' : '';
        ?>
    >
        انتخاب وضعیت
    </option>

    <option
        value="reviewed"
        <?php
        echo $submission['status'] === 'reviewed'
            ? 'selected'
            : '';
        ?>
    >
        تأیید و بررسی شد
    </option>

    <option
        value="needs_revision"
        <?php
        echo $submission['status'] === 'needs_revision'
            ? 'selected'
            : '';
        ?>
    >
        نیاز به اصلاح دارد
    </option>

</select>

<label>
نمره از ۲۰ (اختیاری)
</label>

<input
                                type="number"
                                name="grade"
                                min="0"
                                max="20"
                                step="0.25"
                                value="<?php
                                    echo $submission['grade'] !== null
                                        ? e($submission['grade'])
                                        : '';
                                ?>"
                                placeholder="مثلاً ۱۸"
                            >

<label>
بازخورد معلم
</label>

<textarea
                                name="teacher_feedback"
                                maxlength="2000"
                                placeholder="توضیحات یا نکات اصلاحی برای دانش‌آموز..."
                            ><?php echo e($submission['teacher_feedback']); ?></textarea>

<button
                                type="submit"
                                class="review-button"
                            >
ذخیره بررسی
</button>

</form>

</article>

<?php endforeach; ?>

</div>

<?php else: ?>

<div class="review-empty">

<h2>هنوز ارسالی وجود ندارد</h2>

<p>
<?php if ($selectedHomeworkId > 0): ?>
هنوز دانش‌آموزی پاسخ این تکلیف را ارسال نکرده است.
<?php else: ?>
وقتی دانش‌آموزان تکالیفشان را ارسال کنند،
در این بخش نمایش داده می‌شوند.
<?php endif; ?>
</p>

</div>

<?php endif; ?>

</div>

</main>


</body>
</html>
