
<?php
$requiredRole = 'student';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

date_default_timezone_set('Asia/Tehran');

function studentScheduleEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$days = [
    0 => 'شنبه',
    1 => 'یکشنبه',
    2 => 'دوشنبه',
    3 => 'سه‌شنبه',
    4 => 'چهارشنبه',
    5 => 'پنجشنبه',
    6 => 'جمعه'
];

$student = null;
$classInfo = null;
$schedules = [];
$weeklySchedule = [];

$className = '';
$errorMessage = '';

foreach ($days as $dayNumber => $dayName) {
    $weeklySchedule[$dayNumber] = [];
}

try {

    /*
     * دریافت پرونده دانش‌آموز
     */
    $studentQuery = $pdo->prepare(
        "SELECT id, class_id
         FROM students
         WHERE user_id = ?
         LIMIT 1"
    );

    $studentQuery->execute([
        (int) $_SESSION['user_id']
    ]);

    $student = $studentQuery->fetch(PDO::FETCH_ASSOC);

    /*
     * دریافت کلاس دانش‌آموز
     */
    if ($student && !empty($student['class_id'])) {

        $classQuery = $pdo->prepare(
            "SELECT id, grade, class_name
             FROM classes
             WHERE id = ?
                AND is_active = 1
                AND grade IN (7, 8, 9)
              LIMIT 1"
        );

        $classQuery->execute([
            (int) $student['class_id']
        ]);

        $classInfo = $classQuery->fetch(PDO::FETCH_ASSOC);

        if ($classInfo) {

            $className = 'پایه ' . $classInfo['grade']
                . ' - ' . $classInfo['class_name'];

            /*
             * دریافت برنامه هفتگی و نام معلم
             *
             * اول نام معلم ذخیره‌شده در برنامه بررسی می‌شود.
             * اگر خالی باشد، از تخصیص معلم به کلاس و درس
             * استفاده می‌کنیم؛ البته فقط وقتی یک معلم مشخص باشد.
             */
           

            $scheduleQuery = $pdo->prepare(
                "SELECT
                    cs.id,
                    cs.class_id,
                    cs.weekday,
                    cs.start_time,
                    cs.end_time,
                    cs.subject_name,
                    cs.teacher_id,
                    cs.room,
                    u.full_name AS teacher_name
                 FROM class_schedules cs
                 INNER JOIN classes active_class
                    ON active_class.id = cs.class_id
                    AND active_class.is_active = 1
                    AND active_class.grade IN (7, 8, 9)
                 LEFT JOIN users u
                    ON u.id = cs.teacher_id
                 WHERE cs.class_id = ?
                 ORDER BY cs.weekday ASC, cs.start_time ASC"
            );
            
            $scheduleQuery->execute([
                (int) $student['class_id']
            ]);
            
            $schedules = $scheduleQuery->fetchAll(PDO::FETCH_ASSOC);
            
            /*
             * پیدا کردن معلم از تخصیص‌های کلاس و درس
             * برای برنامه‌هایی که teacher_id ندارند
             */
            $teacherAssignmentQuery = $pdo->prepare(
                "SELECT DISTINCT
                    u.id,
                    u.full_name
                 FROM teacher_assignments ta
                 INNER JOIN classes active_class
                    ON active_class.id = ta.class_id
                    AND active_class.is_active = 1
                    AND active_class.grade IN (7, 8, 9)
                 INNER JOIN users u
                    ON u.id = ta.teacher_id
                 WHERE ta.class_id = ?
                   AND ta.subject_name = ?
                   AND u.role = 'teacher'
                   AND u.is_active = 1"
            );
            
            foreach ($schedules as $index => $item) {
            
                if (!empty($item['teacher_name'])) {
                    continue;
                }
            
                $teacherAssignmentQuery->execute([
                    (int) $item['class_id'],
                    $item['subject_name']
                ]);
            
                $assignedTeachers = $teacherAssignmentQuery->fetchAll(
                    PDO::FETCH_ASSOC
                );
            
                /*
                 * فقط در صورتی نام را خودکار نمایش می‌دهیم
                 * که دقیقاً یک معلم برای این درس وجود داشته باشد.
                 */
                if (count($assignedTeachers) === 1) {
            
                    $schedules[$index]['teacher_name'] =
                        $assignedTeachers[0]['full_name'];
            
                } else {
            
                    $schedules[$index]['teacher_name'] = '';
                }
            }
            

            /*
             * دسته‌بندی برنامه بر اساس روز هفته
             */
            foreach ($schedules as $item) {

                $dayNumber = (int) $item['weekday'];

                if (isset($weeklySchedule[$dayNumber])) {
                    $weeklySchedule[$dayNumber][] = $item;
                }
            }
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

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>برنامه هفتگی | پودینه</title>

    <link
        rel="stylesheet"
        href="../assets/css/student-schedule.css?v=3"
    >
<link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>

<body>

<div class="student-schedule-page">

    <header class="student-schedule-header">

        <div>

            <span class="schedule-label">
                برنامه آموزشی من
            </span>

            <h1>برنامه هفتگی</h1>

            <p>
                <?php
                echo $className !== ''
                    ? studentScheduleEscape($className)
                    : 'برنامه درسی کلاس شما';
                ?>
            </p>

        </div>

        <a href="dashboard.php" class="back-link">
            بازگشت به داشبورد
        </a>

    </header>

    <?php if ($errorMessage !== ''): ?>

        <section class="schedule-message">

            <h2>خطا در دریافت اطلاعات</h2>

            <p>
                <?php
                echo studentScheduleEscape($errorMessage);
                ?>
            </p>

        </section>

    <?php elseif (!$student): ?>

        <section class="schedule-message">

            <h2>حساب دانش‌آموزی متصل نیست</h2>

            <p>
                حساب کاربری شما هنوز به پرونده دانش‌آموزی متصل نشده است.
                لطفاً با مدیر مدرسه تماس بگیرید.
            </p>

        </section>

    <?php elseif (empty($student['class_id'])): ?>

        <section class="schedule-message">

            <h2>کلاسی برای شما تعیین نشده است</h2>

            <p>
                هنوز کلاسی به پرونده دانش‌آموزی شما اختصاص داده نشده است.
                لطفاً با مدیر مدرسه تماس بگیرید.
            </p>

        </section>

    <?php elseif (!$classInfo): ?>

        <section class="schedule-message">

            <h2>اطلاعات کلاس پیدا نشد</h2>

            <p>
                کلاس متصل به پرونده شما در سامانه پیدا نشد.
                لطفاً موضوع را به مدیر مدرسه اطلاع دهید.
            </p>

        </section>

    <?php elseif (count($schedules) === 0): ?>

        <section class="schedule-message">

            <h2>برنامه‌ای ثبت نشده است</h2>

            <p>
                هنوز برنامه هفتگی برای کلاس شما ثبت نشده است.
            </p>

        </section>

    <?php else: ?>

        <div class="weekly-grid">

            <?php foreach ($days as $dayNumber => $dayName): ?>

                <section class="day-card">

                    <div class="day-card-header">

                        <h2>
                            <?php
                            echo studentScheduleEscape($dayName);
                            ?>
                        </h2>

                        <span>
                            <?php
                            echo count(
                                $weeklySchedule[$dayNumber]
                            );
                            ?>
                            درس
                        </span>

                    </div>

                    <?php if (
                        count($weeklySchedule[$dayNumber]) === 0
                    ): ?>

                        <p class="no-class">
                            کلاسی ثبت نشده
                        </p>

                    <?php else: ?>

                        <div class="lesson-list">

                            <?php foreach (
                                $weeklySchedule[$dayNumber] as $lesson
                            ): ?>

                                <article class="lesson-card">

                                    <div class="lesson-time">

                                        <span>
                                            <?php
                                            echo studentScheduleEscape(
                                                substr(
                                                    $lesson['start_time'],
                                                    0,
                                                    5
                                                )
                                            );
                                            ?>
                                        </span>

                                        <span class="time-divider">
                                            تا
                                        </span>

                                        <span>
                                            <?php
                                            echo studentScheduleEscape(
                                                substr(
                                                    $lesson['end_time'],
                                                    0,
                                                    5
                                                )
                                            );
                                            ?>
                                        </span>

                                    </div>

                                    <h3>
                                        <?php
                                        echo studentScheduleEscape(
                                            $lesson['subject_name']
                                        );
                                        ?>
                                    </h3>

                                    <p>
                                        معلم:

                                        <?php
                                        echo studentScheduleEscape(
                                            !empty($lesson['teacher_name'])
                                                ? $lesson['teacher_name']
                                                : 'تعیین نشده'
                                        );
                                        ?>
                                    </p>

                                    <?php if (!empty($lesson['room'])): ?>

                                        <span class="lesson-room">

                                            اتاق

                                            <?php
                                            echo studentScheduleEscape(
                                                $lesson['room']
                                            );
                                            ?>

                                        </span>

                                    <?php endif; ?>

                                </article>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </section>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>

</body>
</html>
