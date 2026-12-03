<?php
$requiredRole = 'teacher';
require_once __DIR__ . '/../includes/auth.php';
date_default_timezone_set('Asia/Tehran');
require_once __DIR__ . '/../config/database.php';
if (empty($_SESSION['homework_csrf_token'])) {
    $_SESSION['homework_csrf_token'] = bin2hex(random_bytes(32));
}

$homeworkCsrfToken = $_SESSION['homework_csrf_token'];

$teacherId = (int) $_SESSION['user_id'];

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function persianNumber($number)
{
    return str_replace(
        range(0, 9),
        array('۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'),
        (string) $number
    );
}

/* تبدیل میلادی به شمسی */

function gregorianToJalali($gy, $gm, $gd)
{
    $gDaysInMonth = array(
        0, 31, 59, 90, 120, 151,
        181, 212, 243, 273, 304, 334
    );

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

    return array($jy, $jm, $jd);
}

/* نمایش تاریخ شمسی */

function jalaliDate($date)
{
    if (empty($date)) {
        return 'تعیین نشده';
    }

    $timestamp = strtotime($date);

    if ($timestamp === false) {
        return 'تاریخ نامعتبر';
    }

    $jalali = gregorianToJalali(
        (int) date('Y', $timestamp),
        (int) date('n', $timestamp),
        (int) date('j', $timestamp)
    );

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

$message = '';
$messageType = '';

$assignments = array();
$homeworks = array();

try {

    /* کلاس‌ها و درس‌های اختصاص‌یافته به معلم */

    $assignmentsStmt = $pdo->prepare("
        SELECT DISTINCT
            ta.class_id,
            ta.subject_name,
            c.grade,
            c.class_name
        FROM teacher_assignments ta
        INNER JOIN users teacher_user
            ON teacher_user.id = ta.teacher_id
           AND teacher_user.role = 'teacher'
           AND teacher_user.is_active = 1
        INNER JOIN classes c
            ON c.id = ta.class_id
           AND c.is_active = 1
            AND c.grade IN (7, 8, 9)
        WHERE ta.teacher_id = ?
        ORDER BY
            c.grade,
            c.class_name,
            ta.subject_name
    ");

    $assignmentsStmt->execute(array($teacherId));

    $assignments = $assignmentsStmt->fetchAll(PDO::FETCH_ASSOC);

    /* ثبت تکلیف */

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $assignmentValue = isset($_POST['assignment']) && is_string($_POST['assignment'])
            ? $_POST['assignment']
            : '';
            $submittedToken = isset($_POST['csrf_token'])
            && is_string($_POST['csrf_token'])
            ? $_POST['csrf_token']
            : '';
        
        if (!hash_equals($homeworkCsrfToken, $submittedToken)) {
            die('درخواست نامعتبر است. صفحه را تازه‌سازی کنید.');
        }
        $title = isset($_POST['title']) && is_string($_POST['title'])
            ? trim($_POST['title'])
            : '';

        $description = isset($_POST['description']) && is_string($_POST['description'])
            ? trim($_POST['description'])
            : '';

        $dueAt = isset($_POST['due_at']) && is_string($_POST['due_at'])
            ? trim($_POST['due_at'])
            : '';

        $selectedAssignment = explode('|', $assignmentValue, 2);

        if (
            count($selectedAssignment) !== 2 ||
            (int) $selectedAssignment[0] <= 0
        ) {

            $message = 'لطفاً کلاس و درس را انتخاب کنید.';
            $messageType = 'error';

        } elseif ($title === '') {

            $message = 'عنوان تکلیف را وارد کنید.';
            $messageType = 'error';

        } elseif (mb_strlen($title, 'UTF-8') > 200) {

            $message = 'عنوان تکلیف نباید بیشتر از ۲۰۰ کاراکتر باشد.';
            $messageType = 'error';

        } else {

            $classId = (int) $selectedAssignment[0];
            $subjectName = $selectedAssignment[1];

            /* بررسی دسترسی معلم به کلاس و درس */

            $checkStmt = $pdo->prepare("
                SELECT ta.id
                FROM teacher_assignments ta
                INNER JOIN users teacher_user
                    ON teacher_user.id = ta.teacher_id
                   AND teacher_user.role = 'teacher'
                   AND teacher_user.is_active = 1
                INNER JOIN classes assigned_class
                    ON assigned_class.id = ta.class_id
                   AND assigned_class.is_active = 1
            AND assigned_class.grade IN (7, 8, 9)
                WHERE ta.teacher_id = ?
                  AND ta.class_id = ?
                  AND ta.subject_name = ?
                LIMIT 1
            ");

            $checkStmt->execute(array(
                $teacherId,
                $classId,
                $subjectName
            ));

            if (!$checkStmt->fetch()) {

                $message = 'این کلاس یا درس به شما اختصاص داده نشده است.';
                $messageType = 'error';

            } else {

                $databaseDueAt = null;

                if ($dueAt !== '') {

                    $dateObject = DateTime::createFromFormat(
                        'Y-m-d\TH:i',
                        $dueAt
                    );

                    if (
                        !$dateObject ||
                        $dateObject->format('Y-m-d\TH:i') !== $dueAt
                    ) {

                        $message = 'تاریخ مهلت تحویل معتبر نیست.';
                        $messageType = 'error';

                    } else {

                        $databaseDueAt = $dateObject->format(
                            'Y-m-d H:i:s'
                        );
                    }
                }

                if ($message === '') {

                    $insertStmt = $pdo->prepare("
                        INSERT INTO teacher_homework (
                            teacher_id,
                            class_id,
                            subject_name,
                            title,
                            description,
                            due_at
                        ) VALUES (?, ?, ?, ?, ?, ?)
                    ");

                    $insertStmt->execute(array(
                        $teacherId,
                        $classId,
                        $subjectName,
                        $title,
                        $description,
                        $databaseDueAt
                    ));

                    header('Location: homework.php?success=1');
                    exit;
                }
            }
        }
    }

    /*
     * دریافت تکالیف معلم و شمارش پاسخ‌ها
     *
     * total_submissions:
     * تعداد کل پاسخ‌های ارسال‌شده
     *
     * pending_submissions:
     * پاسخ‌هایی که هنوز بررسی نشده‌اند
     */

    $homeworkStmt = $pdo->prepare("
        SELECT
            h.id,
            h.class_id,
            h.subject_name,
            h.title,
            h.description,
            h.due_at,
            h.created_at,
            c.grade,
            c.class_name,

            COUNT(s.id) AS total_submissions,

            SUM(
                CASE
                    WHEN s.status = 'submitted' THEN 1
                    ELSE 0
                END
            ) AS pending_submissions,
            
            SUM(
                CASE
                    WHEN s.status = 'reviewed' THEN 1
                    ELSE 0
                END
            ) AS reviewed_submissions,
            
            SUM(
                CASE
                    WHEN s.status = 'needs_revision' THEN 1
                    ELSE 0
                END
            ) AS revision_submissions

        FROM teacher_homework h

        INNER JOIN classes c
            ON c.id = h.class_id
           AND c.is_active = 1
            AND c.grade IN (7, 8, 9)

        LEFT JOIN student_homework_submissions s
            ON s.homework_id = h.id

        WHERE h.teacher_id = ?

        GROUP BY
            h.id,
            h.class_id,
            h.subject_name,
            h.title,
            h.description,
            h.due_at,
            h.created_at,
            c.grade,
            c.class_name

        ORDER BY h.created_at DESC

        LIMIT 100
    ");

    $homeworkStmt->execute(array($teacherId));

    $homeworks = $homeworkStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    die('خطا در دریافت یا ثبت تکالیف. ساختار دیتابیس را بررسی کنید.');
}

if (isset($_GET['success']) && $_GET['success'] == '1') {
    $message = 'تکلیف با موفقیت ثبت شد.';
    $messageType = 'success';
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

    <title>تکالیف معلم | پودینه</title>

    <link rel="stylesheet" href="../assets/css/main.css">\n
    <link rel="stylesheet" href="../assets/css/teacher-dashboard.css">

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/persian-datepicker@1.2.0/dist/css/persian-datepicker.min.css"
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
        }

        .homework-page {
            min-height: 100vh;
            padding: 30px;
            box-sizing: border-box;
            background: #11101b;
        }

        .homework-back {
            display: inline-block;
            margin-bottom: 25px;
            color: #a99aff;
            text-decoration: none;
        }

        .homework-panel {
            max-width: 1000px;
            margin: 0 auto 25px;
            padding: 25px;
            background: #1c1a2a;
            border: 1px solid rgba(169, 154, 255, .16);
            border-radius: 22px;
        }

        .homework-panel h1,
        .homework-panel h2 {
            margin-top: 0;
        }

        .homework-form {
            display: grid;
            gap: 16px;
        }

        .homework-form label {
            display: block;
            margin-bottom: 8px;
            color: #aaa6c5;
            font-size: 14px;
        }

        .homework-form input,
        .homework-form select,
        .homework-form textarea {
            width: 100%;
            box-sizing: border-box;
            padding: 13px 15px;
            border-radius: 12px;
            border: 1px solid #37334c;
            background: #11101b;
            color: #f5f3ff;
            font-family: inherit;
            font-size: 14px;
        }

        .homework-form textarea {
            min-height: 130px;
            resize: vertical;
        }

        .homework-submit {
            padding: 13px 20px;
            border: 0;
            border-radius: 12px;
            background: #a99aff;
            color: #171326;
            font-family: inherit;
            font-weight: bold;
            cursor: pointer;
        }

        .homework-message {
            padding: 13px 16px;
            margin-bottom: 20px;
            border-radius: 12px;
        }

        .homework-message.success {
            color: #7de0c0;
            background: rgba(125, 224, 192, .12);
        }

        .homework-message.error {
            color: #ffb17d;
            background: rgba(255, 177, 125, .12);
        }

        .homework-list {
            display: grid;
            gap: 16px;
        }

        .homework-item {
            padding: 20px;
            border-radius: 16px;
            background: #11101b;
            border: 1px solid #302c40;
        }

        .homework-item h3 {
            margin: 0 0 12px;
            color: #c9c0ff;
            font-size: 18px;
        }

        .homework-item p {
            color: #aaa6c5;
            line-height: 1.9;
            overflow-wrap: anywhere;
        }

        .homework-meta {
            color: #7de0c0;
            font-size: 13px;
            line-height: 2;
        }

        .homework-empty {
            color: #aaa6c5;
            text-align: center;
            padding: 25px;
        }

        .jalali-date-input {
            cursor: pointer;
            direction: ltr;
            text-align: right;
        }

        .jalali-date-hint {
            display: block;
            margin-top: 8px;
            color: #77728f;
            font-size: 12px;
        }

        .datepicker-plot-area {
            font-family: Tahoma, Arial, sans-serif !important;
            z-index: 99999 !important;
        }

        /* بخش شمارش پاسخ‌ها */

        .homework-submission-stats {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 16px;
        }

        .submission-stat {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 12px;
            border-radius: 10px;
            background: rgba(169, 154, 255, .10);
            color: #c9c0ff;
            font-size: 13px;
        }

        .submission-stat.pending {
            background: rgba(255, 177, 125, .10);
            color: #ffb17d;
        }

        .submission-stat.done {
            background: rgba(125, 224, 192, .10);
            color: #7de0c0;
        }

        .homework-review-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-top: 18px;
            padding: 11px 16px;
            border-radius: 11px;
            background: #a99aff;
            color: #171326;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
            transition: .2s ease;
        }

        .homework-review-link:hover {
            background: #bcb1ff;
            transform: translateY(-2px);
        }

        .homework-review-link:focus {
            outline: 2px solid #a99aff;
            outline-offset: 3px;
        }

        @media (max-width: 650px) {
            .homework-page {
                padding: 15px;
            }

            .homework-panel {
                padding: 18px;
            }

            .homework-review-link {
                width: 100%;
                box-sizing: border-box;
            }
        }
    </style>
    <link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>

<body>

<main class="homework-page">

    <a href="dashboard.php" class="homework-back">
        ← بازگشت به داشبورد معلم
    </a>

    <!-- فرم ثبت تکلیف -->

    <section class="homework-panel">

        <h1>ثبت تکلیف جدید</h1>

        <?php if ($message !== ''): ?>

            <div class="homework-message <?php echo e($messageType); ?>">
                <?php echo e($message); ?>
            </div>

        <?php endif; ?>

        <?php if (!empty($assignments)): ?>

            <form
                method="post"
                class="homework-form"
                id="homeworkForm"
            >

                <div>
                    <label for="assignment">
                        انتخاب کلاس و درس
                    </label>

                    <select
                        name="assignment"
                        id="assignment"
                        required
                    >

                        <option value="">
                            انتخاب کنید
                        </option>

                        <?php foreach ($assignments as $assignment): ?>

                            <option
                                value="<?php
                                    echo (int) $assignment['class_id'];
                                    echo '|';
                                    echo e($assignment['subject_name']);
                                ?>"
                            >
                                پایه
                                <?php echo e(persianNumber($assignment['grade'])); ?>

                                -
                                کلاس
                                <?php echo e($assignment['class_name']); ?>

                                -
                                <?php echo e($assignment['subject_name']); ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

                <div>
                    <label for="title">
                        عنوان تکلیف
                    </label>

                    <input
                        type="text"
                        name="title"
                        id="title"
                        maxlength="200"
                        required
                        placeholder="مثلاً حل تمرین صفحه ۳۰"
                    >
                </div>

                <div>
                    <label for="description">
                        توضیحات تکلیف
                    </label>

                    <textarea
                        name="description"
                        id="description"
                        placeholder="توضیحات تکلیف را بنویسید..."
                    ></textarea>
                </div>

                <div>
                    <label for="due_at_jalali">
                        مهلت تحویل (تاریخ شمسی)
                    </label>

                    <input
                        type="text"
                        id="due_at_jalali"
                        class="jalali-date-input"
                        placeholder="انتخاب تاریخ و ساعت شمسی"
                        autocomplete="off"
                        readonly
                    >

                    <input
                        type="hidden"
                        name="due_at"
                        id="due_at"
                    >

                    <span class="jalali-date-hint">
                        روی کادر کلیک کن و تاریخ و ساعت را انتخاب کن.
                    </span>
                </div>

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo e($homeworkCsrfToken); ?>"
                >

                <button
                    type="submit"
                    class="homework-submit"
                >
                    ثبت تکلیف
                </button>

            </form>

        <?php else: ?>

            <p class="homework-empty">
                هنوز کلاس و درسی به شما اختصاص داده نشده است.
            </p>

        <?php endif; ?>

    </section>

    <!-- فهرست تکالیف و آمار پاسخ‌ها -->

    <section class="homework-panel">

        <h2>تکالیف ثبت‌شده</h2>

        <?php if (!empty($homeworks)): ?>

            <div class="homework-list">

                <?php foreach ($homeworks as $homework): ?>

                    <?php
                    $totalSubmissions = (int) $homework['total_submissions'];

                    $pendingSubmissions = (int) $homework['pending_submissions'];

                    $reviewedSubmissions = (int) $homework['reviewed_submissions'];

                    $revisionSubmissions = (int) $homework['revision_submissions'];
                    ?>

                    <article class="homework-item">

                        <h3>
                            <?php echo e($homework['title']); ?>
                        </h3>

                        <div class="homework-meta">
                            پایه
                            <?php echo e(persianNumber($homework['grade'])); ?>

                            -
                            کلاس
                            <?php echo e($homework['class_name']); ?>

                            |
                            درس:
                            <?php echo e($homework['subject_name']); ?>
                        </div>

                        <?php if (!empty($homework['description'])): ?>

                            <p>
                                <?php
                                echo nl2br(
                                    e($homework['description'])
                                );
                                ?>
                            </p>

                        <?php endif; ?>

                        <div class="homework-meta">
                            مهلت تحویل:
                            <?php echo e(jalaliDate($homework['due_at'])); ?>
                        </div>

                        <!-- آمار پاسخ‌ها -->

                        <div class="homework-submission-stats">

                            <span class="submission-stat">
                                📥 پاسخ‌های ارسال‌شده:
                                <?php echo e(persianNumber($totalSubmissions)); ?>
                            </span>

                            <span class="submission-stat pending">
                                ⏳ بررسی‌نشده:
                                <?php echo e(persianNumber($pendingSubmissions)); ?>
                            </span>

                            <span class="submission-stat done">
                                ✅ بررسی‌شده:
                                <?php echo e(persianNumber($reviewedSubmissions)); ?>
                            </span>

                            <span class="submission-stat pending">
                                🔄 نیازمند اصلاح:
                                <?php echo e(persianNumber($revisionSubmissions)); ?>
                            </span>
                        </div>

                        <!-- ورود به صفحه بررسی پاسخ‌ها -->

                        <a
                            href="homework_submissions.php?homework_id=<?php echo (int) $homework['id']; ?>"
                            class="homework-review-link"
                        >
                            بررسی پاسخ‌های این تکلیف
                            ←
                        </a>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <p class="homework-empty">
                هنوز تکلیفی ثبت نکرده‌اید.
            </p>

        <?php endif; ?>

    </section>

</main>

<!-- کتابخانه‌های تقویم شمسی -->

<script src="https://cdn.jsdelivr.net/npm/jquery@3.6.4/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/persian-date@1.1.0/dist/persian-date.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/persian-datepicker@1.2.0/dist/js/persian-datepicker.min.js"></script>

<script>
(function () {
    var jalaliInput = document.getElementById('due_at_jalali');
    var gregorianInput = document.getElementById('due_at');
    var homeworkForm = document.getElementById('homeworkForm');

    if (!jalaliInput || !gregorianInput || !homeworkForm) {
        return;
    }

    if (
        typeof jQuery === 'undefined' ||
        typeof jQuery.fn.persianDatepicker === 'undefined'
    ) {
        jalaliInput.placeholder =
            'تقویم بارگذاری نشد؛ اتصال اینترنت را بررسی کنید.';
        return;
    }

    function convertToGregorian(unixTime) {
        var timestamp = Number(unixTime);

        if (timestamp < 1000000000000) {
            timestamp = timestamp * 1000;
        }

        var date = new Date(timestamp);

        if (isNaN(date.getTime())) {
            return '';
        }

        function pad(value) {
            return value < 10 ? '0' + value : String(value);
        }

        return date.getFullYear() + '-' +
            pad(date.getMonth() + 1) + '-' +
            pad(date.getDate()) + 'T' +
            pad(date.getHours()) + ':' +
            pad(date.getMinutes());
    }

    jQuery(function ($) {

        $('#due_at_jalali').persianDatepicker({
            format: 'YYYY/MM/DD HH:mm',
            initialValue: false,
            autoClose: true,

            timePicker: {
                enabled: true,
                meridiem: {
                    enabled: false
                }
            },

            toolbox: {
                enabled: true,
                todayButton: {
                    enabled: true,
                    text: {
                        fa: 'امروز'
                    }
                },
                calendarSwitch: {
                    enabled: false
                }
            },

            navigator: {
                enabled: true,
                scroll: {
                    enabled: false
                }
            },

            onSelect: function (unixTime) {
                var gregorianDate = convertToGregorian(unixTime);

                if (gregorianDate !== '') {
                    gregorianInput.value = gregorianDate;
                }
            }
        });

    });

    homeworkForm.addEventListener('submit', function (event) {
        if (
            jalaliInput.value !== '' &&
            gregorianInput.value === ''
        ) {
            event.preventDefault();

            alert(
                'لطفاً تاریخ و ساعت مهلت را از تقویم انتخاب کنید.'
            );
        }
    });

})();
</script>

</body>
</html>
