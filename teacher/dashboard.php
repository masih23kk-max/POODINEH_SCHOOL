<?php
date_default_timezone_set('Asia/Tehran');
$requiredRole = 'teacher';
require_once __DIR__ . '/../includes/auth.php';

$userId = (int) $_SESSION['user_id'];

$fullName = isset($_SESSION['full_name'])
    ? $_SESSION['full_name']
    : 'معلم';

$scheduleCount = 0;
$classCount = 0;
$homeworkCount = 0;
$pendingReviewCount = 0;
$activeAssessmentCount = 0;
$currentSchoolTime = date('Y-m-d H:i:s');

$errorMessage = '';
$assignmentError = '';

$teacherAssignments = array();

/* آمار واقعی فعالیت‌های آموزشی معلم */
try {
    $stmt = $pdo->prepare("SELECT COUNT(*)
         FROM teacher_homework h
         INNER JOIN classes c ON c.id = h.class_id
             AND c.is_active = 1
             AND c.grade IN (7, 8, 9)
         WHERE h.teacher_id = ? AND h.is_active = 1 AND (h.due_at IS NULL OR h.due_at >= ?)");
    $stmt->execute(array($userId, $currentSchoolTime));
    $homeworkCount = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM teacher_assessments a
        INNER JOIN classes c ON c.id = a.class_id
            AND c.is_active = 1
            AND c.grade IN (7, 8, 9)
        WHERE a.teacher_id = ?
            AND a.status = 'published'
            AND (a.opens_at IS NULL OR a.opens_at <= ?)
            AND (a.closes_at IS NULL OR a.closes_at >= ?)
    ");
    $stmt->execute(array($userId, $currentSchoolTime, $currentSchoolTime));
    $activeAssessmentCount = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM student_homework_submissions s
        INNER JOIN teacher_homework h ON h.id = s.homework_id
        INNER JOIN classes c ON c.id = h.class_id
            AND c.is_active = 1
            AND c.grade IN (7, 8, 9)
        WHERE h.teacher_id = ? AND s.status = 'submitted'
    ");
    $stmt->execute(array($userId));
    $pendingReviewCount = (int) $stmt->fetchColumn();
} catch (PDOException $e) {
    $errorMessage = 'دریافت آمار فعالیت‌های آموزشی با مشکل مواجه شد.';
}

/* دریافت برنامه هفتگی */

try {
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM class_schedules cs
        INNER JOIN classes c ON c.id = cs.class_id
        WHERE cs.teacher_id = ?
            AND c.is_active = 1
            AND c.grade IN (7, 8, 9)
    ");

    $stmt->execute(array($userId));

    $scheduleCount = (int) $stmt->fetchColumn();

} catch (PDOException $e) {
    $errorMessage = 'دریافت برنامه هفتگی با مشکل مواجه شد.';
}

/* برنامه امروز و نزدیک‌ترین جلسه */
$todayLessons = array();
$todayScheduleDay = (int) ((date('w') + 1) % 7);
$currentSchoolClock = date('H:i:s');
try {
    $todayStmt = $pdo->prepare("
        SELECT cs.start_time, cs.end_time, cs.subject_name, cs.room,
               c.grade, c.class_name
        FROM class_schedules cs
        INNER JOIN classes c ON c.id = cs.class_id
        WHERE cs.teacher_id = ?
            AND cs.weekday = ?
            AND c.is_active = 1
            AND c.grade IN (7, 8, 9)
        ORDER BY cs.start_time ASC
    ");
    $todayStmt->execute(array($userId, $todayScheduleDay));
    $todayLessons = $todayStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $todayLessons = array();
}

/* دریافت کلاس‌ها و درس‌های تخصیص‌یافته */

try {
    $stmt = $pdo->prepare("
        SELECT
            ta.id AS assignment_id,
            ta.class_id,
            ta.subject_name,
            c.grade,
            c.class_name
        FROM teacher_assignments ta
        INNER JOIN classes c
            ON c.id = ta.class_id
        WHERE
            ta.teacher_id = ?
            AND c.is_active = 1
            AND c.grade IN (7, 8, 9)
        ORDER BY
            c.grade ASC,
            c.class_name ASC,
            ta.subject_name ASC
    ");

    $stmt->execute(array($userId));

    $teacherAssignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* شمارش کلاس‌های یکتا */

    $uniqueClasses = array();

    foreach ($teacherAssignments as $assignment) {
        $uniqueClasses[(int) $assignment['class_id']] = true;
    }

    $classCount = count($uniqueClasses);

} catch (PDOException $e) {
    $assignmentError = 'دریافت کلاس‌های تخصیص‌یافته با مشکل مواجه شد.';
}

/* تبدیل اعداد انگلیسی به فارسی */

function teacherPersianNumber($number)
{
    return strtr((string) $number, array(
        '0' => '۰',
        '1' => '۱',
        '2' => '۲',
        '3' => '۳',
        '4' => '۴',
        '5' => '۵',
        '6' => '۶',
        '7' => '۷',
        '8' => '۸',
        '9' => '۹'
    ));
}

/* امن‌سازی متن */

function teacherDashboardEscape($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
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

    <title>داشبورد معلم | پودینه</title>

    <link
        rel="stylesheet"
        href="../assets/css/main.css"
    >

    <link
        rel="stylesheet"
        href="../assets/css/teacher-dashboard.css"
    >

    <link rel="stylesheet" href="../assets/css/liquid-glass.css">

    <style>
        .teacher-stat-link { text-decoration: none; color: inherit; transition: transform 160ms ease-out, border-color 160ms ease-out; }
        .teacher-stat-link:focus-visible { outline: 2px solid #a99aff; outline-offset: 3px; }
        @media (hover: hover) and (pointer: fine) { .teacher-stat-link:hover { transform: translateY(-3px); } }
        /* کارت‌های کلاس و درس معلم */

        .teacher-assignment-grid {
            display: grid;
            grid-template-columns: repeat(
                auto-fit,
                minmax(230px, 1fr)
            );
            gap: 18px;
        }

        .teacher-assignment-card {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 22px;
            background: #1c1a2a;
            border: 1px solid rgba(169, 154, 255, 0.18);
            border-radius: 20px;
            transition: 0.25s ease;
            text-decoration: none;
            color: inherit;
            cursor: pointer;
        }

        .teacher-assignment-card:hover {
            transform: translateY(-4px);
            border-color: #a99aff;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.18);
            color: inherit;
        }

        .teacher-assignment-card:focus {
            outline: 2px solid #a99aff;
            outline-offset: 3px;
        }

        .teacher-assignment-icon {
            width: 52px;
            height: 52px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 16px;
            background: rgba(169, 154, 255, 0.13);
            font-size: 25px;
        }

        .teacher-assignment-info h3 {
            margin: 0 0 8px;
            color: #f4f1ff;
            font-size: 17px;
        }

        .teacher-assignment-info p {
            margin: 0 0 8px;
            color: #a99aff;
            font-size: 14px;
        }

        .teacher-assignment-info strong {
            color: #7de0c0;
            font-size: 14px;
        }

        .teacher-empty-assignments {
            padding: 24px;
            background: #1c1a2a;
            border: 1px dashed rgba(169, 154, 255, 0.35);
            border-radius: 18px;
            color: #c9c3e6;
            text-align: center;
            line-height: 2;
        }

        .teacher-dashboard-error {
            margin: 16px 0;
            padding: 16px 20px;
            background: rgba(255, 100, 120, 0.10);
            border: 1px solid rgba(255, 100, 120, 0.25);
            border-radius: 14px;
            color: #ffb6c1;
            line-height: 1.8;
        }

        /* لینک‌های کارت‌های آموزشی */

        .teacher-feature-card {
            text-decoration: none;
            color: inherit;
        }

        .teacher-feature-card.active {
            cursor: pointer;
            transition: 0.25s ease;
        }

        .teacher-feature-card.active:hover {
            transform: translateY(-4px);
            border-color: rgba(169, 154, 255, 0.6);
        }

        .teacher-feature-card.active:focus {
            outline: 2px solid #a99aff;
            outline-offset: 3px;
        }

        .teacher-feature-card .teacher-feature-action {
            display: inline-block;
            margin-top: 12px;
            color: #a99aff;
            font-size: 13px;
            font-weight: bold;
        }


        .teacher-today-lesson.current {
            border-color: rgba(125,224,192,0.58);
            background: rgba(125,224,192,0.08);
            box-shadow: inset -3px 0 0 #7de0c0;
        }
        .teacher-today-lesson.current .teacher-today-time strong {
            color: #b7ffe8;
        }
        @media (max-width: 600px) {
            .teacher-assignment-grid {
                grid-template-columns: 1fr;
            }

            .teacher-assignment-card {
                padding: 18px;
            }
        }
    </style>
</head>

<body class="teacher-dashboard-page">

<div class="teacher-layout">

    <!-- نوار کناری -->

    <aside class="teacher-sidebar">

        <div class="teacher-brand">

            <div class="teacher-brand-icon">
                پ
            </div>

            <div>
                <h2>پودینه</h2>
                <span>POODINEH SCHOOL</span>
            </div>

        </div>

        <div class="teacher-menu-title">
            پنل معلم
        </div>

        <nav class="teacher-navigation">

            <a href="dashboard.php" class="teacher-nav-link active">
                <span>🏠</span>
                <span>داشبورد</span>
            </a>

            <a href="#my-classes" class="teacher-nav-link">
                <span>🏫</span>
                <span>کلاس‌های من</span>
            </a>

            <a href="schedule.php" class="teacher-nav-link">
                <span>🗓️</span>
                <span>برنامه هفتگی</span>
            </a>

            <div class="teacher-nav-link disabled">
                <span>📝</span>
                <span>ثبت نمرات</span>
                <small>به‌زودی</small>
            </div>

            <!-- لینک فعال تکالیف -->

            <a href="homework.php" class="teacher-nav-link">
                <span>✏️</span>
                <span>تکالیف</span>
            </a>

            <a href="attendance.php" class="teacher-nav-link">
                <span>📋</span>
                <span>حضور و غیاب</span>
            </a>
            <a href="discipline.php" class="teacher-nav-link">
                <span>⚖️</span>
                <span>گزارش انضباطی</span>
            </a>

            <a href="announcements.php" class="teacher-nav-link">
                <span>📢</span>
                <span>اطلاعیه‌های مدرسه</span>
            </a>

            <a href="exams.php" class="teacher-nav-link">
                <span>🧠</span>
                <span>آزمون‌ها و کوییزها</span>
            </a>

            <a href="../change_password.php" class="teacher-nav-link">
                <span>🔐</span>
                <span>تغییر رمز ورود</span>
            </a>

            <a href="messages.php" class="teacher-nav-link">
                <span>💬</span>
                <span>پیام‌رسان مدرسه</span>
            </a>
            <a href="notifications.php" class="teacher-nav-link">
                <span>🔔</span>
                <span>اعلان‌های مدرسه</span>
            </a>

        </nav>

        <!-- اطلاعات معلم و خروج -->

        <div class="teacher-sidebar-bottom">

            <div class="teacher-user">

                <div class="teacher-avatar">
                    <?php
                    echo teacherDashboardEscape(
                        mb_substr($fullName, 0, 1, 'UTF-8')
                    );
                    ?>
                </div>

                <div>
                    <strong>
                        <?php echo teacherDashboardEscape($fullName); ?>
                    </strong>

                    <span>معلم</span>
                </div>

            </div>

            <a
                href="../logout.php"
                class="teacher-logout"
            >
                🚪 خروج از حساب
            </a>

        </div>

    </aside>

    <!-- محتوای اصلی -->

    <main class="teacher-main">

        <header class="teacher-topbar">

            <div>
                <span class="teacher-caption">
                    پنل آموزشی پودینه
                </span>

                <h1>
                    سلام،
                    <?php echo teacherDashboardEscape($fullName); ?>
                    👋
                </h1>

                <p>
                    به فضای آموزشی معلمان خوش آمدید.
                </p>
            </div>

            <div class="teacher-system-status">
                <span></span>
                سامانه فعال است
            </div>

        </header>

        <!-- خوش‌آمدگویی -->

        <section class="teacher-welcome">

            <div>
                <span class="teacher-welcome-label">
                    همراه شما در مسیر آموزش
                </span>

                <h2>
                    آموزش بهتر، آینده روشن‌تر
                </h2>

                <p>
                    از این پنل می‌توانید فعالیت‌های آموزشی خود را مدیریت کنید.
                </p>
            </div>

            <div class="teacher-welcome-icon">
                📚
            </div>

        </section>

        <!-- خطاهای احتمالی -->

        <?php if ($errorMessage !== ''): ?>

            <div class="teacher-dashboard-error">
                <?php echo teacherDashboardEscape($errorMessage); ?>
            </div>

        <?php endif; ?>

        <?php if ($assignmentError !== ''): ?>

            <div class="teacher-dashboard-error">
                <?php echo teacherDashboardEscape($assignmentError); ?>
            </div>

        <?php endif; ?>

        <!-- آمار فعالیت‌های آموزشی -->

        <section class="teacher-stat-grid">

            <div class="teacher-stat-card purple">
                <div class="teacher-stat-icon">🏫</div>
                <div>
                    <span>کلاس‌های من</span>
                    <strong><?php echo teacherPersianNumber($classCount); ?></strong>
                </div>
            </div>

            <a href="homework.php" class="teacher-stat-card mint teacher-stat-link">
                <div class="teacher-stat-icon">✏️</div>
                <div>
                    <span>تکالیف فعال</span>
                    <strong><?php echo teacherPersianNumber($homeworkCount); ?></strong>
                </div>
            </a>

            <a href="homework_submissions.php" class="teacher-stat-card orange teacher-stat-link">
                <div class="teacher-stat-icon">📥</div>
                <div>
                    <span>پاسخ‌های بررسی‌نشده</span>
                    <strong><?php echo teacherPersianNumber($pendingReviewCount); ?></strong>
                </div>
            </a>

            <a href="exams.php" class="teacher-stat-card blue teacher-stat-link">
                <div class="teacher-stat-icon">🧠</div>
                <div>
                    <span>آزمون‌های در حال برگزاری</span>
                    <strong><?php echo teacherPersianNumber($activeAssessmentCount); ?></strong>
                </div>
            </a>

        </section>

        <!-- برنامه امروز معلم -->
        <section class="teacher-content-section teacher-today-section">
            <div class="teacher-section-heading">
                <div>
                    <span>برنامه روزانه</span>
                    <h2>جلسه‌های امروز</h2>
                </div>
                <a class="teacher-today-all" href="schedule.php">مشاهده برنامه هفتگی ←</a>
            </div>
            <?php if (count($todayLessons) === 0): ?>
                <div class="teacher-empty-assignments">برای امروز جلسه‌ای در برنامه شما ثبت نشده است.</div>
            <?php else: ?>
                <div class="teacher-today-list">
                    <?php
                    $nextLessonIndex = null;
                    $currentLessonIndex = null;
                    foreach ($todayLessons as $lessonIndex => $lessonCandidate) {
                        if (
                            $lessonCandidate['start_time'] <= $currentSchoolClock
                            && $lessonCandidate['end_time'] > $currentSchoolClock
                        ) {
                            $currentLessonIndex = $lessonIndex;
                            break;
                        }
                        if (
                            $nextLessonIndex === null
                            && $lessonCandidate['start_time'] > $currentSchoolClock
                        ) {
                            $nextLessonIndex = $lessonIndex;
                        }
                    }
                    $highlightedLessonIndex = $currentLessonIndex !== null
                        ? $currentLessonIndex
                        : $nextLessonIndex;
                    ?>
                    <?php foreach ($todayLessons as $lessonIndex => $todayLesson): ?>
                        <?php
                        $lessonIsCurrent = $lessonIndex === $currentLessonIndex;
                        $lessonIsNext = $lessonIndex === $highlightedLessonIndex;
                        ?>
                        <article class="teacher-today-lesson<?php echo $lessonIsCurrent ? ' current' : ($lessonIsNext ? ' next' : ''); ?>">
                            <div class="teacher-today-time">
                                <strong><?php echo teacherDashboardEscape(substr($todayLesson['start_time'], 0, 5)); ?></strong>
                                <span>تا <?php echo teacherDashboardEscape(substr($todayLesson['end_time'], 0, 5)); ?></span>
                            </div>
                            <div class="teacher-today-info">
                                <h3><?php echo teacherDashboardEscape($todayLesson['subject_name']); ?></h3>
                                <p>پایه <?php echo teacherPersianNumber($todayLesson['grade']); ?> · کلاس <?php echo teacherDashboardEscape($todayLesson['class_name']); ?></p>
                                <?php if (!empty($todayLesson['room'])): ?><span>اتاق <?php echo teacherDashboardEscape($todayLesson['room']); ?></span><?php endif; ?>
                            </div>
                            <?php if ($lessonIsCurrent): ?><span class="teacher-next-label">در حال برگزاری</span><?php elseif ($lessonIsNext): ?><span class="teacher-next-label">جلسه پیشِ‌رو</span><?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- کلاس‌ها و درس‌های تخصیص‌یافته -->

        <section
            class="teacher-content-section"
            id="my-classes"
        >

            <div class="teacher-section-heading">

                <div>
                    <span>کلاس‌ها و درس‌های تخصیص‌یافته</span>
                    <h2>کلاس‌های من</h2>
                </div>

            </div>

            <?php if (count($teacherAssignments) > 0): ?>

                <div class="teacher-assignment-grid">

                    <?php foreach ($teacherAssignments as $assignment): ?>

                        <a
                            href="class.php?class_id=<?php echo (int) $assignment['class_id']; ?>"
                            class="teacher-assignment-card"
                        >

                            <div class="teacher-assignment-icon">
                                🏫
                            </div>

                            <div class="teacher-assignment-info">

                                <h3>
                                    <?php
                                    echo teacherDashboardEscape(
                                        $assignment['subject_name']
                                    );
                                    ?>
                                </h3>

                                <p>
                                    پایه
                                    <?php
                                    echo teacherPersianNumber(
                                        $assignment['grade']
                                    );
                                    ?>
                                </p>

                                <strong>
                                    کلاس
                                    <?php
                                    echo teacherDashboardEscape(
                                        $assignment['class_name']
                                    );
                                    ?>
                                </strong>

                            </div>

                        </a>

                    <?php endforeach; ?>

                </div>

            <?php elseif ($assignmentError === ''): ?>

                <div class="teacher-empty-assignments">
                    هنوز هیچ کلاس و درسی به حساب شما تخصیص داده نشده است.
                    <br>
                    لطفاً با مدیر مدرسه هماهنگ کنید.
                </div>

            <?php endif; ?>

        </section>

        <!-- بخش‌های آموزشی -->

        <section class="teacher-content-section">

            <div class="teacher-section-heading">

                <div>
                    <span>دسترسی سریع</span>
                    <h2>بخش‌های آموزشی</h2>
                </div>

            </div>

            <div class="teacher-feature-grid">

                <!-- کلاس‌های من -->

                <a
                    href="#my-classes"
                    class="teacher-feature-card active"
                >

                    <div class="teacher-feature-icon purple">
                        🏫
                    </div>

                    <h3>کلاس‌های من</h3>

                    <p>
                        مشاهده کلاس‌ها و دانش‌آموزان
                    </p>

                    <span class="teacher-feature-action">
                        مشاهده کلاس‌ها ←
                    </span>

                </a>

                <!-- برنامه هفتگی -->

                <a href="schedule.php" class="teacher-feature-card active">

                    <div class="teacher-feature-icon blue">
                        🗓️
                    </div>

                    <h3>برنامه هفتگی</h3>

                    <p>
                        مشاهده روزها، ساعت‌های تدریس، کلاس‌ها و اتاق هر جلسه
                    </p>

                    <span class="teacher-feature-action">
                        مشاهده برنامه ←
                    </span>

                </a>

                <!-- ثبت نمرات -->

                <a href="exams.php" class="teacher-feature-card active">

                    <div class="teacher-feature-icon mint">
                        📝
                    </div>

                    <h3>آزمون‌ها و کوییزها</h3>

                    <p>
                        ساخت آزمون زمان‌دار، کوییز چندتلاشی و مشاهده نتیجه‌ها
                    </p>

                    <span class="teacher-feature-action">
                        مدیریت آزمون‌ها ←
                    </span>

                </a>

                <!-- مدیریت تکالیف -->

                <a
                    href="homework.php"
                    class="teacher-feature-card active"
                >

                    <div class="teacher-feature-icon orange">
                        ✏️
                    </div>

                    <h3>تکالیف</h3>

                    <p>
                        ساخت تکلیف، تعیین مهلت و مدیریت تکالیف کلاس‌ها
                    </p>

                    <span class="teacher-feature-action">
                        مدیریت تکالیف ←
                    </span>

                </a>

                <!-- بررسی پاسخ‌های دانش‌آموزان -->

                <a
                    href="homework_submissions.php"
                    class="teacher-feature-card active"
                >

                    <div class="teacher-feature-icon blue">
                        📥
                    </div>

                    <h3>بررسی پاسخ‌ها</h3>

                    <p>
                        مشاهده پاسخ دانش‌آموزان، ثبت نمره و ارسال بازخورد
                    </p>

                    <span class="teacher-feature-action">
                        بررسی تکالیف ارسال‌شده ←
                    </span>

                </a>

                <!-- آزمون‌ها -->

                <a href="exams.php" class="teacher-feature-card active">

                    <div class="teacher-feature-icon blue">
                        🧠
                    </div>

                    <h3>آزمون‌ها</h3>

                    <p>
                        آزمون رسمی یک‌بارمصرف یا کوییز با تعداد تلاش مشخص
                    </p>

                    <span class="teacher-feature-action">
                        ساخت آزمون ←
                    </span>

                </a>

            </div>

        </section>

        <footer class="teacher-footer">
            پودینه؛ مدرسه‌ای هوشمندتر
        </footer>

    </main>

</div>

</body>
</html>
