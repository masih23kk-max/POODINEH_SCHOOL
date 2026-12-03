
<?php
$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

date_default_timezone_set('Asia/Tehran');

function scheduleEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function scheduleRedirect()
{
    header('Location: schedule.php');
    exit;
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

if (empty($_SESSION['schedule_csrf'])) {
    $_SESSION['schedule_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['schedule_csrf'];

$message = '';
$error = '';

if (isset($_SESSION['schedule_flash'])) {
    $flash = $_SESSION['schedule_flash'];

    if (isset($flash['type'], $flash['message'])) {
        if ($flash['type'] === 'success') {
            $message = $flash['message'];
        } else {
            $error = $flash['message'];
        }
    }

    unset($_SESSION['schedule_flash']);
}

/* -------------------- پردازش فرم‌ها -------------------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (!hash_equals($csrfToken, $token)) {

        $error = 'درخواست نامعتبر است. صفحه را تازه‌سازی کنید.';

    } else {

        $action = isset($_POST['action'])
            ? (string) $_POST['action']
            : '';

        try {

            /* ---------- ثبت یا ویرایش برنامه ---------- */

            if ($action === 'save') {

                $scheduleId = isset($_POST['schedule_id'])
                    ? (int) $_POST['schedule_id']
                    : 0;

                $classId = isset($_POST['class_id'])
                    ? (int) $_POST['class_id']
                    : 0;

                $weekday = isset($_POST['weekday'])
                    ? (int) $_POST['weekday']
                    : -1;

                $subject = isset($_POST['subject_name'])
                    ? trim((string) $_POST['subject_name'])
                    : '';

                $startTime = isset($_POST['start_time'])
                    ? trim((string) $_POST['start_time'])
                    : '';

                $endTime = isset($_POST['end_time'])
                    ? trim((string) $_POST['end_time'])
                    : '';

                $teacherId = isset($_POST['teacher_id'])
                    ? (int) $_POST['teacher_id']
                    : 0;

                $room = isset($_POST['room'])
                    ? trim((string) $_POST['room'])
                    : '';

                $validStart = preg_match(
                    '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/',
                    $startTime
                );

                $validEnd = preg_match(
                    '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/',
                    $endTime
                );

                if (
                    $classId <= 0 ||
                    !isset($days[$weekday]) ||
                    $subject === '' ||
                    mb_strlen($subject, 'UTF-8') > 100 ||
                    !$validStart ||
                    !$validEnd ||
                    $startTime >= $endTime ||
                    $teacherId < 0 ||
                    mb_strlen($room, 'UTF-8') > 50
                ) {
                    throw new Exception(
                        'اطلاعات واردشده معتبر نیست. ساعت پایان باید بعد از ساعت شروع باشد.'
                    );
                }

                /* بررسی کلاس فعال و مجاز */

                $classCheck = $pdo->prepare(
                    "SELECT id
                     FROM classes
                     WHERE id = ?
                       AND is_active = 1
                       AND grade IN (7, 8, 9)
                     LIMIT 1"
                );

                $classCheck->execute([$classId]);

                if (!$classCheck->fetch(PDO::FETCH_ASSOC)) {
                    throw new Exception(
                        'کلاس انتخاب‌شده معتبر یا فعال نیست.'
                    );
                }

                /* بررسی معلم و تخصیص درس */

                if ($teacherId > 0) {

                    $teacherCheck = $pdo->prepare(
                        "SELECT id
                         FROM users
                         WHERE id = ?
                           AND role = 'teacher'
                           AND is_active = 1
                         LIMIT 1"
                    );

                    $teacherCheck->execute([$teacherId]);

                    if (!$teacherCheck->fetch(PDO::FETCH_ASSOC)) {
                        throw new Exception(
                            'معلم انتخاب‌شده معتبر یا فعال نیست.'
                        );
                    }

                    $assignmentCheck = $pdo->prepare(
                        "SELECT id
                         FROM teacher_assignments
                         WHERE teacher_id = ?
                           AND class_id = ?
                           AND subject_name = ?
                         LIMIT 1"
                    );

                    $assignmentCheck->execute([
                        $teacherId,
                        $classId,
                        $subject
                    ]);

                    if (!$assignmentCheck->fetch(PDO::FETCH_ASSOC)) {
                        throw new Exception(
                            'این معلم برای درس انتخاب‌شده در این کلاس تخصیص ندارد.'
                        );
                    }
                }

                /* بررسی وجود برنامه در حالت ویرایش */

                if ($scheduleId > 0) {

                    $existingCheck = $pdo->prepare(
                        "SELECT id
                         FROM class_schedules
                         WHERE id = ?
                         LIMIT 1"
                    );

                    $existingCheck->execute([$scheduleId]);

                    if (!$existingCheck->fetch(PDO::FETCH_ASSOC)) {
                        throw new Exception(
                            'برنامه موردنظر برای ویرایش پیدا نشد.'
                        );
                    }
                }

                /* بررسی تداخل کلاس */

                $classOverlapSql =
                    "SELECT id
                     FROM class_schedules
                     WHERE class_id = ?
                       AND weekday = ?
                       AND start_time < ?
                       AND end_time > ?";

                $classOverlapParams = [
                    $classId,
                    $weekday,
                    $endTime,
                    $startTime
                ];

                if ($scheduleId > 0) {
                    $classOverlapSql .= " AND id <> ?";
                    $classOverlapParams[] = $scheduleId;
                }

                $classOverlapSql .= " LIMIT 1";

                $classOverlap = $pdo->prepare($classOverlapSql);
                $classOverlap->execute($classOverlapParams);

                if ($classOverlap->fetch(PDO::FETCH_ASSOC)) {
                    throw new Exception(
                        'در این ساعت، کلاس برنامه دیگری دارد.'
                    );
                }

                /* بررسی تداخل معلم */

                if ($teacherId > 0) {

                    $teacherOverlapSql =
                        "SELECT id
                         FROM class_schedules
                         WHERE teacher_id = ?
                           AND weekday = ?
                           AND start_time < ?
                           AND end_time > ?";

                    $teacherOverlapParams = [
                        $teacherId,
                        $weekday,
                        $endTime,
                        $startTime
                    ];

                    if ($scheduleId > 0) {
                        $teacherOverlapSql .= " AND id <> ?";
                        $teacherOverlapParams[] = $scheduleId;
                    }

                    $teacherOverlapSql .= " LIMIT 1";

                    $teacherOverlap = $pdo->prepare(
                        $teacherOverlapSql
                    );

                    $teacherOverlap->execute(
                        $teacherOverlapParams
                    );

                    if ($teacherOverlap->fetch(PDO::FETCH_ASSOC)) {
                        throw new Exception(
                            'این معلم در ساعت انتخاب‌شده برنامه دیگری دارد.'
                        );
                    }
                }

                /* ذخیره نهایی */

                if ($scheduleId > 0) {

                    $saveStmt = $pdo->prepare(
                        "UPDATE class_schedules
                         SET
                            class_id = ?,
                            weekday = ?,
                            start_time = ?,
                            end_time = ?,
                            subject_name = ?,
                            teacher_id = ?,
                            room = ?
                         WHERE id = ?"
                    );

                    $saveStmt->execute([
                        $classId,
                        $weekday,
                        $startTime,
                        $endTime,
                        $subject,
                        $teacherId > 0 ? $teacherId : null,
                        $room !== '' ? $room : null,
                        $scheduleId
                    ]);

                    $_SESSION['schedule_flash'] = [
                        'type' => 'success',
                        'message' => 'برنامه کلاسی با موفقیت ویرایش شد.'
                    ];

                } else {

                    $saveStmt = $pdo->prepare(
                        "INSERT INTO class_schedules
                        (
                            class_id,
                            weekday,
                            start_time,
                            end_time,
                            subject_name,
                            teacher_id,
                            room
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?)"
                    );

                    $saveStmt->execute([
                        $classId,
                        $weekday,
                        $startTime,
                        $endTime,
                        $subject,
                        $teacherId > 0 ? $teacherId : null,
                        $room !== '' ? $room : null
                    ]);

                    $_SESSION['schedule_flash'] = [
                        'type' => 'success',
                        'message' => 'برنامه کلاسی با موفقیت ثبت شد.'
                    ];
                }

                scheduleRedirect();

            /* ---------- حذف برنامه ---------- */

            } elseif ($action === 'delete') {

                $scheduleId = isset($_POST['schedule_id'])
                    ? (int) $_POST['schedule_id']
                    : 0;

                if ($scheduleId <= 0) {
                    throw new Exception(
                        'شناسه برنامه معتبر نیست.'
                    );
                }

                $deleteStmt = $pdo->prepare(
                    "DELETE FROM class_schedules
                     WHERE id = ?
                     LIMIT 1"
                );

                $deleteStmt->execute([$scheduleId]);

                if ($deleteStmt->rowCount() > 0) {

                    $_SESSION['schedule_flash'] = [
                        'type' => 'success',
                        'message' => 'برنامه با موفقیت حذف شد.'
                    ];

                } else {

                    $_SESSION['schedule_flash'] = [
                        'type' => 'error',
                        'message' => 'برنامه موردنظر پیدا نشد.'
                    ];
                }

                scheduleRedirect();

            } else {

                throw new Exception(
                    'عملیات درخواستی معتبر نیست.'
                );
            }

        } catch (PDOException $e) {

            $error = 'خطای دیتابیس رخ داد. اطلاعات واردشده را بررسی کنید.';

        } catch (Exception $e) {

            $error = $e->getMessage();
        }
    }
}

/* -------------------- دریافت کلاس‌ها و معلم‌ها -------------------- */

$classes = [];
$teachers = [];
$schedules = [];
$editSchedule = null;

try {

    $classQuery = $pdo->query(
        "SELECT id, grade, class_name
         FROM classes
         WHERE is_active = 1
           AND grade IN (7, 8, 9)
         ORDER BY grade, class_name"
    );

    $classes = $classQuery->fetchAll(PDO::FETCH_ASSOC);

    $teacherQuery = $pdo->query(
        "SELECT id, full_name
         FROM users
         WHERE role = 'teacher'
           AND is_active = 1
         ORDER BY full_name"
    );

    $teachers = $teacherQuery->fetchAll(PDO::FETCH_ASSOC);

    /* دریافت برنامه برای ویرایش */

    if (isset($_GET['edit'])) {

        $editId = (int) $_GET['edit'];

        if ($editId > 0) {

            $editQuery = $pdo->prepare(
                "SELECT cs.*
                 FROM class_schedules cs
                 INNER JOIN classes c
                    ON c.id = cs.class_id
                   AND c.is_active = 1
                   AND c.grade IN (7, 8, 9)
                 WHERE cs.id = ?
                 LIMIT 1"
            );

            $editQuery->execute([$editId]);

            $editSchedule = $editQuery->fetch(
                PDO::FETCH_ASSOC
            );
        }
    }

    /* دریافت برنامه‌ها */

    
$scheduleQuery = $pdo->query(
    "SELECT
        cs.id,
        cs.class_id,
        cs.weekday,
        cs.start_time,
        cs.end_time,
        cs.subject_name,
        cs.teacher_id,
        cs.room,
        c.grade,
        c.class_name,
        COALESCE(
            u.full_name,
            assigned_teacher.full_name
        ) AS teacher_name
     FROM class_schedules cs
     INNER JOIN classes c
        ON c.id = cs.class_id
     LEFT JOIN users u
        ON u.id = cs.teacher_id
     LEFT JOIN (
        SELECT
            ta.class_id,
            ta.subject_name,
            MIN(ta.teacher_id) AS teacher_id
        FROM teacher_assignments ta
        INNER JOIN users active_teacher
            ON active_teacher.id = ta.teacher_id
           AND active_teacher.role = 'teacher'
           AND active_teacher.is_active = 1
        GROUP BY
            ta.class_id,
            ta.subject_name
        HAVING COUNT(DISTINCT ta.teacher_id) = 1
     ) unique_assignment
        ON unique_assignment.class_id = cs.class_id
       AND unique_assignment.subject_name = cs.subject_name
     LEFT JOIN users assigned_teacher
        ON assigned_teacher.id = unique_assignment.teacher_id
     WHERE c.is_active = 1
        AND c.grade IN (7, 8, 9)
      ORDER BY
        cs.weekday,
        cs.start_time,
        c.grade,
        c.class_name"
);

$schedules = $scheduleQuery->fetchAll(PDO::FETCH_ASSOC);


    $schedules = $scheduleQuery->fetchAll(
        PDO::FETCH_ASSOC
    );

} catch (PDOException $e) {

    $error = 'خطا در دریافت اطلاعات برنامه کلاسی.';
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

    <title>برنامه کلاسی | پودینه</title>

    <link
        rel="stylesheet"
        href="../assets/css/admin-schedule.css"
    >
    <link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>

<body>

<div class="schedule-page">

    <header class="schedule-header">

        <div>
            <span class="schedule-label">
                مدیریت آموزشی
            </span>

            <h1>برنامه کلاسی</h1>

            <p>
                برنامه هفتگی کلاس‌های مدرسه را ثبت و مدیریت کنید.
            </p>
        </div>

        <a href="dashboard.php" class="back-link">
            بازگشت به داشبورد
        </a>

    </header>

    <?php if ($message !== ''): ?>
        <div class="notice success">
            <?php echo scheduleEscape($message); ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="notice error">
            <?php echo scheduleEscape($error); ?>
        </div>
    <?php endif; ?>

    <section class="schedule-panel">

        <h2>
            <?php
            echo $editSchedule
                ? 'ویرایش برنامه کلاسی'
                : 'ثبت برنامه جدید';
            ?>
        </h2>

        <?php if (count($classes) === 0): ?>

            <p>
                هنوز کلاس فعالی برای پایه‌های ۷، ۸ و ۹ ثبت نشده است.
            </p>

        <?php else: ?>

            <form method="post" class="schedule-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo scheduleEscape($csrfToken); ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="save"
                >

                <input
                    type="hidden"
                    name="schedule_id"
                    value="<?php
                    echo $editSchedule
                        ? (int) $editSchedule['id']
                        : 0;
                    ?>"
                >

                <div class="form-grid">

                    <div class="form-group">
                        <label for="class_id">کلاس</label>

                        <select
                            name="class_id"
                            id="class_id"
                            required
                        >
                            <option value="">
                                انتخاب کلاس
                            </option>

                            <?php foreach ($classes as $class): ?>

                                <option
                                    value="<?php echo (int) $class['id']; ?>"
                                    <?php
                                    echo $editSchedule &&
                                        (int) $editSchedule['class_id'] ===
                                        (int) $class['id']
                                        ? 'selected'
                                        : '';
                                    ?>
                                >
                                    پایه <?php echo scheduleEscape($class['grade']); ?>
                                    -
                                    <?php echo scheduleEscape($class['class_name']); ?>
                                </option>

                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="weekday">روز هفته</label>

                        <select
                            name="weekday"
                            id="weekday"
                            required
                        >

                            <?php foreach ($days as $number => $day): ?>

                                <option
                                    value="<?php echo (int) $number; ?>"
                                    <?php
                                    echo $editSchedule &&
                                        (int) $editSchedule['weekday'] ===
                                        (int) $number
                                        ? 'selected'
                                        : '';
                                    ?>
                                >
                                    <?php echo scheduleEscape($day); ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="form-group">
                        <label for="subject_name">نام درس</label>

                        <input
                            type="text"
                            name="subject_name"
                            id="subject_name"
                            maxlength="100"
                            required
                            value="<?php
                            echo $editSchedule
                                ? scheduleEscape($editSchedule['subject_name'])
                                : '';
                            ?>"
                            placeholder="مثلاً ریاضی"
                        >
                    </div>

                    <div class="form-group">
                        <label for="teacher_id">معلم</label>

                        <select
                            name="teacher_id"
                            id="teacher_id"
                        >
                            <option value="0">
                                بدون انتخاب معلم
                            </option>

                            <?php foreach ($teachers as $teacher): ?>

                                <option
                                    value="<?php echo (int) $teacher['id']; ?>"
                                    <?php
                                    echo $editSchedule &&
                                        (int) $editSchedule['teacher_id'] ===
                                        (int) $teacher['id']
                                        ? 'selected'
                                        : '';
                                    ?>
                                >
                                    <?php echo scheduleEscape($teacher['full_name']); ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="form-group">
                        <label for="start_time">ساعت شروع</label>

                        <input
                            type="time"
                            name="start_time"
                            id="start_time"
                            required
                            value="<?php
                            echo $editSchedule
                                ? scheduleEscape(substr($editSchedule['start_time'], 0, 5))
                                : '';
                            ?>"
                        >
                    </div>

                    <div class="form-group">
                        <label for="end_time">ساعت پایان</label>

                        <input
                            type="time"
                            name="end_time"
                            id="end_time"
                            required
                            value="<?php
                            echo $editSchedule
                                ? scheduleEscape(substr($editSchedule['end_time'], 0, 5))
                                : '';
                            ?>"
                        >
                    </div>

                    <div class="form-group">
                        <label for="room">کلاس یا اتاق</label>

                        <input
                            type="text"
                            name="room"
                            id="room"
                            maxlength="50"
                            value="<?php
                            echo $editSchedule
                                ? scheduleEscape($editSchedule['room'])
                                : '';
                            ?>"
                            placeholder="اختیاری"
                        >
                    </div>

                </div>

                <button type="submit" class="submit-button">
                    <?php
                    echo $editSchedule
                        ? 'ذخیره تغییرات'
                        : 'ثبت برنامه';
                    ?>
                </button>

                <?php if ($editSchedule): ?>

                    <a href="schedule.php" class="back-link">
                        انصراف از ویرایش
                    </a>

                <?php endif; ?>

            </form>

        <?php endif; ?>

    </section>

    <section class="schedule-panel">

        <h2>برنامه‌های ثبت‌شده</h2>

        <?php if (count($schedules) === 0): ?>

            <p class="empty-message">
                هنوز برنامه‌ای ثبت نشده است.
            </p>

        <?php else: ?>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>روز</th>
                            <th>کلاس</th>
                            <th>درس</th>
                            <th>ساعت</th>
                            <th>معلم</th>
                            <th>اتاق</th>
                            <th>عملیات</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($schedules as $item): ?>

                            <tr>

                                <td>
                                    <?php
                                    $weekday = (int) $item['weekday'];

                                    echo isset($days[$weekday])
                                        ? scheduleEscape($days[$weekday])
                                        : 'نامشخص';
                                    ?>
                                </td>

                                <td>
                                    پایه <?php echo scheduleEscape($item['grade']); ?>
                                    -
                                    <?php echo scheduleEscape($item['class_name']); ?>
                                </td>

                                <td>
                                    <?php echo scheduleEscape($item['subject_name']); ?>
                                </td>

                                <td>
                                    <?php echo scheduleEscape(substr($item['start_time'], 0, 5)); ?>
                                    تا
                                    <?php echo scheduleEscape(substr($item['end_time'], 0, 5)); ?>
                                </td>

                                <td>
                                    <?php
                                    echo $item['teacher_name']
                                        ? scheduleEscape($item['teacher_name'])
                                        : 'تعیین نشده';
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo $item['room']
                                        ? scheduleEscape($item['room'])
                                        : '—';
                                    ?>
                                </td>

                                <td>

                                    <a
                                        href="schedule.php?edit=<?php
                                        echo (int) $item['id'];
                                        ?>"
                                        class="back-link"
                                    >
                                        ویرایش
                                    </a>

                                    <form
                                        method="post"
                                        style="display:inline;"
                                        onsubmit="return confirm('آیا از حذف این برنامه مطمئن هستید؟');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo scheduleEscape($csrfToken); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="delete"
                                        >

                                        <input
                                            type="hidden"
                                            name="schedule_id"
                                            value="<?php echo (int) $item['id']; ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="delete-button"
                                        >
                                            حذف
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </section>

</div>

</body>
</html>
