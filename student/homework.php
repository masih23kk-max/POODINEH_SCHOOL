<?php
$requiredRole = 'student';

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

date_default_timezone_set('Asia/Tehran');

$userId = (int) $_SESSION['user_id'];

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function persianNumber($number)
{
    return str_replace(
        range(0, 9),
        ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'],
        (string) $number
    );
}

function gregorianToJalali($gy, $gm, $gd)
{
    $gDaysInMonth = [
        0, 31, 59, 90, 120, 151,
        181, 212, 243, 273, 304, 334
    ];

    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;

    $days = 355666
        + (365 * $gy)
        + intdiv($gy2 + 3, 4)
        - intdiv($gy2 + 99, 100)
        + intdiv($gy2 + 399, 400)
        + $gd
        + $gDaysInMonth[$gm - 1];

    $jy = -1595 + 33 * intdiv($days, 12053);

    $days %= 12053;

    $jy += 4 * intdiv($days, 1461);

    $days %= 1461;

    if ($days > 365) {
        $jy += intdiv($days - 1, 365);
        $days = ($days - 1) % 365;
    }

    if ($days < 186) {
        $jm = 1 + intdiv($days, 31);
        $jd = 1 + ($days % 31);
    } else {
        $jm = 7 + intdiv($days - 186, 30);
        $jd = 1 + (($days - 186) % 30);
    }

    return [$jy, $jm, $jd];
}

function jalaliDate($date)
{
    if (empty($date)) {
        return 'تعیین نشده';
    }

    $timestamp = strtotime($date);

    if ($timestamp === false) {
        return 'تاریخ نامعتبر';
    }

    $gy = (int) date('Y', $timestamp);
    $gm = (int) date('n', $timestamp);
    $gd = (int) date('j', $timestamp);

    $jalali = gregorianToJalali($gy, $gm, $gd);

    $result = sprintf(
        '%04d/%02d/%02d - %s:%s',
        $jalali[0],
        $jalali[1],
        $jalali[2],
        date('H', $timestamp),
        date('i', $timestamp)
    );

    return persianNumber($result);
}

/* اطلاعات دانش‌آموز و تکالیف */

$student = null;
$homeworks = [];
$errorMessage = '';

try {

    $studentStmt = $pdo->prepare("
        SELECT
            s.id,
            s.class_id,
            s.student_number,
            u.full_name,
            c.grade,
            c.class_name
        FROM students s
        INNER JOIN users u
            ON u.id = s.user_id
        INNER JOIN classes c
            ON c.id = s.class_id
            AND c.is_active = 1
            AND c.grade IN (7, 8, 9)
        WHERE s.user_id = ?
        LIMIT 1
    ");

    $studentStmt->execute([$userId]);

    $student = $studentStmt->fetch(PDO::FETCH_ASSOC);

    if ($student && !empty($student['class_id'])) {

        $homeworkStmt = $pdo->prepare("
            SELECT
                h.id,
                h.subject_name,
                h.title,
                h.description,
                h.due_at,
                h.created_at,
                u.full_name AS teacher_name,

                sub.id AS submission_id,
                sub.answer_text,
                sub.file_name,
                sub.status AS submission_status,
                sub.teacher_feedback,
                sub.grade,
                sub.submitted_at

            FROM teacher_homework h

            INNER JOIN users u
                ON u.id = h.teacher_id

            LEFT JOIN student_homework_submissions sub
                ON sub.homework_id = h.id
                AND sub.student_id = ?

            WHERE h.class_id = ?
              AND h.is_active = 1

            ORDER BY
                h.due_at IS NULL ASC,
                h.due_at ASC,
                h.created_at DESC

            LIMIT 200
        ");

        $homeworkStmt->execute([
            (int) $student['id'],
            (int) $student['class_id']
        ]);

        $homeworks = $homeworkStmt->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $error) {

    $errorMessage = 'خطا در دریافت تکالیف. لطفاً ساختار دیتابیس را بررسی کنید.';
}

/* وضعیت تکلیف */

function homeworkStatus($homework)
{
    if (empty($homework['submission_id'])) {
        return 'not_submitted';
    }

    if ($homework['submission_status'] === 'reviewed') {
        return 'reviewed';
    }

    if ($homework['submission_status'] === 'needs_revision') {
        return 'needs_revision';
    }

    return 'submitted';
}

function homeworkStatusText($status)
{
    $labels = [
        'not_submitted' => 'هنوز ارسال نشده',
        'submitted' => 'ارسال شده؛ در انتظار بررسی معلم',
        'reviewed' => 'تکلیف بررسی شده',
        'needs_revision' => 'نیاز به اصلاح'
    ];

    return isset($labels[$status])
        ? $labels[$status]
        : 'وضعیت نامشخص';
}

function homeworkStatusClass($status)
{
    $classes = [
        'not_submitted' => 'status-not-submitted',
        'submitted' => 'status-submitted',
        'reviewed' => 'status-reviewed',
        'needs_revision' => 'status-revision'
    ];

    return isset($classes[$status])
        ? $classes[$status]
        : 'status-submitted';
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

    <title>تکالیف من | پودینه</title>

    <link
        rel="stylesheet"
        href="../assets/css/main.css"
    >\n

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

        .student-homework-page {
            min-height: 100vh;
            padding: 30px;
            box-sizing: border-box;
            background: #11101b;
        }

        .homework-container {
            max-width: 1000px;
            margin: 0 auto;
        }

        .homework-back {
            display: inline-block;
            margin-bottom: 25px;
            color: #a99aff;
            text-decoration: none;
        }

        .homework-back:hover {
            color: #c9c0ff;
        }

        .homework-header {
            padding: 25px;
            margin-bottom: 25px;
            border-radius: 22px;
            background: #1c1a2a;
            border: 1px solid rgba(169,154,255,.16);
        }

        .homework-header h1 {
            margin: 0 0 15px;
            font-size: 24px;
            color: #c9c0ff;
        }

        .student-info {
            color: #aaa6c5;
            font-size: 14px;
            line-height: 2;
        }

        .homework-list {
            display: grid;
            gap: 18px;
        }

        .homework-card {
            padding: 22px;
            border-radius: 18px;
            background: #1c1a2a;
            border: 1px solid rgba(169,154,255,.14);
            transition: transform .2s, border-color .2s;
        }

        .homework-card:hover {
            transform: translateY(-3px);
            border-color: rgba(169,154,255,.4);
        }

        .homework-card h2 {
            margin: 0 0 15px;
            color: #c9c0ff;
            font-size: 19px;
        }

        .homework-subject {
            display: inline-block;
            padding: 7px 12px;
            margin-bottom: 12px;
            border-radius: 9px;
            color: #7de0c0;
            background: rgba(125,224,192,.10);
            font-size: 13px;
        }

        .homework-description {
            color: #c0bdd4;
            line-height: 2;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .homework-meta {
            margin-top: 15px;
            padding-top: 13px;
            border-top: 1px solid #302c40;
            color: #aaa6c5;
            font-size: 13px;
            line-height: 2;
        }

        .homework-deadline {
            color: #ffb17d;
        }

        .submission-status {
            margin-top: 12px;
            font-weight: bold;
        }

        .status-not-submitted {
            color: #ffb17d;
        }

        .status-submitted {
            color: #82c9ff;
        }

        .status-reviewed {
            color: #7de0c0;
        }

        .status-revision {
            color: #ffb17d;
        }

        .homework-feedback {
            margin-top: 12px;
            padding: 12px;
            border-radius: 12px;
            background: rgba(169,154,255,.08);
            color: #c9c0ff;
            overflow-wrap: anywhere;
            white-space: pre-wrap;
        }

        .homework-grade {
            margin-top: 10px;
            color: #7de0c0;
            font-weight: bold;
        }

        .homework-submit-button {
            display: inline-block;
            margin-top: 18px;
            margin-left: 8px;
            padding: 11px 20px;
            border-radius: 12px;
            background: #a99aff;
            color: #171326;
            text-decoration: none;
            font-weight: bold;
            transition: .2s;
        }

        .homework-submit-button:hover {
            background: #c1b6ff;
            transform: translateY(-2px);
        }

        .homework-image-button {
            background: rgba(130,201,255,.12);
            color: #82c9ff;
            border: 1px solid rgba(130,201,255,.2);
        }

        .homework-image-button:hover {
            background: rgba(130,201,255,.2);
        }

        .homework-readonly-button {
            background: rgba(125,224,192,.10);
            color: #7de0c0;
            border: 1px solid rgba(125,224,192,.2);
        }

        .homework-success {
            padding: 15px 20px;
            margin-bottom: 20px;
            border-radius: 14px;
            background: rgba(125,224,192,.10);
            border: 1px solid rgba(125,224,192,.2);
            color: #7de0c0;
            line-height: 2;
        }

        .homework-empty {
            padding: 35px 20px;
            text-align: center;
            color: #aaa6c5;
            background: #1c1a2a;
            border-radius: 18px;
            line-height: 2;
        }

        .homework-empty h2 {
            color: #c9c0ff;
        }

        .homework-error {
            padding: 20px;
            color: #ffb17d;
            background: rgba(255,177,125,.1);
            border-radius: 15px;
            line-height: 2;
        }

        @media (max-width: 650px) {
            .student-homework-page {
                padding: 15px;
            }

            .homework-header,
            .homework-card {
                padding: 18px;
            }

            .homework-header h1 {
                font-size: 21px;
            }
        }
    </style>
    <link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>

<body>

<main class="student-homework-page">

    <div class="homework-container">

        <a
            href="dashboard.php"
            class="homework-back"
        >
            ← بازگشت به داشبورد دانش‌آموز
        </a>

        <?php if (isset($_GET['submitted']) && $_GET['submitted'] == '1'): ?>

            <div class="homework-success">
                ✓ تکلیف شما با موفقیت ارسال شد.
            </div>

        <?php endif; ?>

        <?php if ($errorMessage !== ''): ?>

            <div class="homework-error">
                <?php echo e($errorMessage); ?>
            </div>

        <?php elseif (!$student): ?>

            <div class="homework-error">
                اطلاعات دانش‌آموز پیدا نشد.
                لطفاً با مدیر مدرسه تماس بگیرید.
            </div>

        <?php elseif (empty($student['class_id'])): ?>

            <div class="homework-error">
                هنوز کلاسی برای حساب شما تعیین نشده است.
            </div>

        <?php else: ?>

            <section class="homework-header">

                <h1>تکالیف من</h1>

                <div class="student-info">

                    دانش‌آموز:
                    <?php echo e($student['full_name']); ?>

                    <br>

                    پایه:
                    <?php echo e(persianNumber($student['grade'])); ?>

                    |

                    کلاس:
                    <?php echo e($student['class_name']); ?>

                </div>

            </section>

            <?php if (!empty($homeworks)): ?>

                <div class="homework-list">

                    <?php foreach ($homeworks as $homework): ?>

                        <?php
                        $status = homeworkStatus($homework);
                        $statusClass = homeworkStatusClass($status);
                        ?>

                        <article class="homework-card">

                            <span class="homework-subject">
                                <?php echo e($homework['subject_name']); ?>
                            </span>

                            <h2>
                                <?php echo e($homework['title']); ?>
                            </h2>

                            <div class="homework-description">
                                <?php
                                echo !empty($homework['description'])
                                    ? e($homework['description'])
                                    : 'توضیحی برای این تکلیف ثبت نشده است.';
                                ?>
                            </div>

                            <div class="homework-meta">

                                <div>
                                    معلم:
                                    <?php echo e($homework['teacher_name']); ?>
                                </div>

                                <div class="homework-deadline">
                                    مهلت تحویل:
                                    <?php echo e(jalaliDate($homework['due_at'])); ?>
                                </div>

                                <div class="submission-status">
                                    <span class="<?php echo e($statusClass); ?>">
                                        <?php echo e(homeworkStatusText($status)); ?>
                                    </span>
                                </div>

                                <?php if (!empty($homework['submitted_at'])): ?>

                                    <div>
                                        زمان ارسال:
                                        <?php echo e(jalaliDate($homework['submitted_at'])); ?>
                                    </div>

                                <?php endif; ?>

                                <?php if (!empty($homework['teacher_feedback'])): ?>

                                    <div class="homework-feedback">
                                        <strong>بازخورد معلم:</strong>
                                        <br>
                                        <?php echo e($homework['teacher_feedback']); ?>
                                    </div>

                                <?php endif; ?>

                                <?php if ($homework['grade'] !== null): ?>

                                    <div class="homework-grade">
                                        نمره:
                                        <?php echo e(persianNumber($homework['grade'])); ?>
                                        از ۲۰
                                    </div>

                                <?php endif; ?>

                                <?php if (
                                    !empty($homework['submission_id']) &&
                                    !empty($homework['file_name'])
                                ): ?>

                                    <a
                                        href="homework_file.php?submission_id=<?php echo (int) $homework['submission_id']; ?>"
                                        class="homework-submit-button homework-image-button"
                                        target="_blank"
                                        rel="noopener"
                                    >
                                        مشاهده تصویر ارسال‌شده
                                    </a>

                                <?php endif; ?>

                                <?php if ($status === 'not_submitted'): ?>

                                    <a
                                        href="submit_homework.php?homework_id=<?php echo (int) $homework['id']; ?>"
                                        class="homework-submit-button"
                                    >
                                        ارسال تکلیف
                                    </a>

                                <?php elseif ($status === 'needs_revision'): ?>

                                    <a
                                        href="submit_homework.php?homework_id=<?php echo (int) $homework['id']; ?>"
                                        class="homework-submit-button"
                                    >
                                        اصلاح و ارسال مجدد
                                    </a>

                                <?php else: ?>

                                    <a
                                    href="submit_homework.php?homework_id=<?php echo (int) $homework['id']; ?>"
                                        class="homework-submit-button homework-readonly-button"
                                    >
                                        مشاهده پاسخ
                                    </a>

                                <?php endif; ?>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="homework-empty">

                    <h2>فعلاً تکلیفی نداری</h2>

                    <p>
                        وقتی معلمت تکلیف جدیدی ثبت کند،
                        از همین بخش می‌توانی آن را ببینی.
                    </p>

                </div>

            <?php endif; ?>

        <?php endif; ?>

    </div>

</main>

</body>
</html>