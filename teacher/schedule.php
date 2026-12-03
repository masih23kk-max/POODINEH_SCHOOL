<?php
$requiredRole = 'teacher';
require_once __DIR__ . '/../includes/auth.php';
date_default_timezone_set('Asia/Tehran');

$teacherId = (int) $_SESSION['user_id'];
$todayWeekday = (int) ((date('w') + 1) % 7);
$currentSchoolClock = date('H:i:s');
$days = array(
    0 => 'شنبه',
    1 => 'یکشنبه',
    2 => 'دوشنبه',
    3 => 'سه‌شنبه',
    4 => 'چهارشنبه',
    5 => 'پنجشنبه',
    6 => 'جمعه'
);
$weeklySchedule = array();
foreach ($days as $dayNumber => $dayName) {
    $weeklySchedule[$dayNumber] = array();
}
$totalLessons = 0;
$errorMessage = '';

function teacherScheduleEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function teacherSchedulePersianNumber($number)
{
    return strtr((string) $number, array(
        '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳',
        '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷',
        '8' => '۸', '9' => '۹'
    ));
}

try {
    $stmt = $pdo->prepare("
        SELECT
            cs.id,
            cs.weekday,
            cs.start_time,
            cs.end_time,
            cs.subject_name,
            cs.room,
            c.grade,
            c.class_name
        FROM class_schedules cs
        INNER JOIN classes c ON c.id = cs.class_id
        WHERE cs.teacher_id = ?
            AND c.is_active = 1
            AND c.grade IN (7, 8, 9)
        ORDER BY cs.weekday ASC, cs.start_time ASC, c.grade ASC, c.class_name ASC
    ");
    $stmt->execute(array($teacherId));
    $schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($schedules as $lesson) {
        $dayNumber = (int) $lesson['weekday'];
        if (isset($weeklySchedule[$dayNumber])) {
            $weeklySchedule[$dayNumber][] = $lesson;
            $totalLessons++;
        }
    }
} catch (PDOException $e) {
    $errorMessage = 'دریافت برنامه هفتگی با مشکل مواجه شد. لطفاً دوباره تلاش کنید.';
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>برنامه هفتگی من | پودینه</title>
    <link rel="stylesheet" href="../assets/css/teacher-schedule.css">
<link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>
<body>
<main class="teacher-schedule-page">
    <header class="schedule-header">
        <div>
            <span class="schedule-eyebrow">POODINEH · TEACHER</span>
            <h1>برنامه هفتگی من</h1>
            <p>کلاس‌ها و ساعت‌های تدریس شما در طول هفته</p>
        </div>
        <a class="schedule-back" href="dashboard.php">بازگشت به داشبورد</a>
    </header>

    <?php if ($errorMessage !== ''): ?>
        <section class="schedule-state error">
            <h2>برنامه قابل دریافت نیست</h2>
            <p><?php echo teacherScheduleEscape($errorMessage); ?></p>
        </section>
    <?php else: ?>
        <section class="schedule-summary">
            <div class="summary-icon">🗓️</div>
            <div>
                <span>جلسه‌های ثبت‌شده در هفته</span>
                <strong><?php echo teacherSchedulePersianNumber($totalLessons); ?></strong>
            </div>
        </section>

        <?php if ($totalLessons === 0): ?>
            <section class="schedule-state">
                <div class="state-icon">📚</div>
                <h2>هنوز برنامه‌ای ثبت نشده</h2>
                <p>وقتی مدیر مدرسه برنامه تدریس شما را ثبت کند، روزها و ساعت‌ها اینجا نمایش داده می‌شوند.</p>
            </section>
        <?php else: ?>
            <div class="weekly-grid">
                <?php foreach ($days as $dayNumber => $dayName): ?>
                    <section class="day-card<?php echo $dayNumber === $todayWeekday ? ' today' : ''; ?>">
                        <header class="day-header">
                            <h2><?php echo teacherScheduleEscape($dayName); ?><?php if ($dayNumber === $todayWeekday): ?><span class="today-label">امروز</span><?php endif; ?></h2>
                            <span><?php echo teacherSchedulePersianNumber(count($weeklySchedule[$dayNumber])); ?> جلسه</span>
                        </header>

                        <?php if (empty($weeklySchedule[$dayNumber])): ?>
                            <p class="day-empty">جلسه‌ای ثبت نشده</p>
                        <?php else: ?>
                            <?php
                            $currentTodayLessonIndex = null;
                            $nextTodayLessonIndex = null;
                            if ($dayNumber === $todayWeekday) {
                                foreach ($weeklySchedule[$dayNumber] as $todayLessonIndex => $todayLessonCandidate) {
                                    if (
                                        $todayLessonCandidate['start_time'] <= $currentSchoolClock
                                        && $todayLessonCandidate['end_time'] > $currentSchoolClock
                                    ) {
                                        $currentTodayLessonIndex = $todayLessonIndex;
                                        break;
                                    }
                                    if (
                                        $nextTodayLessonIndex === null
                                        && $todayLessonCandidate['start_time'] > $currentSchoolClock
                                    ) {
                                        $nextTodayLessonIndex = $todayLessonIndex;
                                    }
                                }
                            }
                            ?>
                            <div class="lesson-list">
                                <?php foreach ($weeklySchedule[$dayNumber] as $lessonIndex => $lesson): ?>
                                    <?php
                                    $lessonIsCurrent = $lessonIndex === $currentTodayLessonIndex;
                                    $lessonIsNext = $currentTodayLessonIndex === null
                                        && $lessonIndex === $nextTodayLessonIndex;
                                    ?>
                                    <article class="lesson-card<?php echo $lessonIsCurrent ? ' current' : ($lessonIsNext ? ' next' : ''); ?>">
                                        <div class="lesson-time">
                                            <span><?php echo teacherScheduleEscape(substr($lesson['start_time'], 0, 5)); ?></span>
                                            <span class="time-separator">تا</span>
                                            <span><?php echo teacherScheduleEscape(substr($lesson['end_time'], 0, 5)); ?></span>
                                        </div>
                                        <?php if ($lessonIsCurrent): ?><span class="lesson-current-label">در حال برگزاری</span><?php elseif ($lessonIsNext): ?><span class="lesson-next-label">جلسه بعدی</span><?php endif; ?>
                                        <h3><?php echo teacherScheduleEscape($lesson['subject_name']); ?></h3>
                                        <p>پایه <?php echo teacherSchedulePersianNumber($lesson['grade']); ?> · <?php echo teacherScheduleEscape($lesson['class_name']); ?></p>
                                        <?php if (!empty($lesson['room'])): ?>
                                            <span class="lesson-room">اتاق <?php echo teacherScheduleEscape($lesson['room']); ?></span>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <footer>پودینه؛ مدرسه‌ای هوشمندتر</footer>
</main>
</body>
</html>
