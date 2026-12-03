<?php
$requiredRole = 'teacher';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

$teacherId = (int) $_SESSION['user_id'];

$studentId = isset($_GET['student_id'])
    ? (int) $_GET['student_id']
    : 0;

$classId = isset($_GET['class_id'])
    ? (int) $_GET['class_id']
    : 0;

if ($studentId <= 0 || $classId <= 0) {
    die('اطلاعات دانش‌آموز معتبر نیست.');
}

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

try {

    // بررسی دسترسی معلم به کلاس
    $accessStmt = $pdo->prepare(
        "SELECT ta.id
         FROM teacher_assignments ta
         INNER JOIN classes active_class
             ON active_class.id = ta.class_id
             AND active_class.is_active = 1
             AND active_class.grade IN (7, 8, 9)
         WHERE ta.teacher_id = ?
           AND ta.class_id = ?
         LIMIT 1"
    );

    $accessStmt->execute([
        $teacherId,
        $classId
    ]);

    if (!$accessStmt->fetch()) {
        die('شما به این کلاس دسترسی ندارید.');
    }

    // دریافت اطلاعات دانش‌آموز از همین کلاس
    $studentStmt = $pdo->prepare(
        "SELECT
            s.id,
            s.student_number,
            s.birth_date,
            s.gender,
            s.class_id,
            u.full_name,
            u.username,
            u.is_active,
            c.grade,
            c.class_name
         FROM students s
         INNER JOIN users u
            ON u.id = s.user_id
         INNER JOIN classes c
            ON c.id = s.class_id
         WHERE s.id = ?
           AND s.class_id = ?
           AND u.role = 'student'
            AND c.is_active = 1
            AND c.grade IN (7, 8, 9)
          LIMIT 1"
    );

    $studentStmt->execute([
        $studentId,
        $classId
    ]);

    $student = $studentStmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        die('دانش‌آموز موردنظر در این کلاس پیدا نشد.');
    }

} catch (PDOException $e) {

    die('خطا در دریافت اطلاعات دانش‌آموز.');
}

$pageTitle = 'مشخصات دانش‌آموز | پودینه';
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title><?php echo e($pageTitle); ?></title>

    <link rel="stylesheet" href="../assets/css/main.css">
    <link rel="stylesheet" href="../assets/css/teacher-dashboard.css">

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
            font-family: inherit;
        }

        .student-profile-page {
            min-height: 100vh;
            box-sizing: border-box;
            padding: 30px;
            background: #11101b;
        }

        .profile-back {
            display: inline-block;
            margin-bottom: 25px;
            color: #a99aff;
            text-decoration: none;
        }

        .profile-card {
            max-width: 850px;
            margin: 0 auto;
            padding: 30px;
            background: #1c1a2a;
            border: 1px solid rgba(169, 154, 255, .18);
            border-radius: 24px;
        }

        .profile-heading {
            display: flex;
            align-items: center;
            gap: 18px;
            margin-bottom: 30px;
        }

        .profile-avatar {
            width: 65px;
            height: 65px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 20px;
            background: rgba(169, 154, 255, .15);
            color: #c9c0ff;
            font-size: 28px;
            font-weight: bold;
        }

        .profile-heading h1 {
            margin: 0 0 10px;
            font-size: 23px;
        }

        .profile-heading p {
            margin: 0;
            color: #aaa6c5;
        }

        .profile-info {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 15px;
        }

        .profile-item {
            padding: 18px;
            border-radius: 15px;
            background: #11101b;
            border: 1px solid #302c40;
        }

        .profile-label {
            display: block;
            margin-bottom: 10px;
            color: #aaa6c5;
            font-size: 13px;
        }

        .profile-value {
            color: #f5f3ff;
            font-size: 16px;
            overflow-wrap: anywhere;
        }

        .profile-status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 9px;
            font-size: 13px;
        }

        .profile-status.active {
            color: #7de0c0;
            background: rgba(125, 224, 192, .12);
        }

        .profile-status.inactive {
            color: #ffb17d;
            background: rgba(255, 177, 125, .12);
        }

        @media (max-width: 600px) {
            .student-profile-page {
                padding: 15px;
            }

            .profile-card {
                padding: 20px;
            }

            .profile-info {
                grid-template-columns: 1fr;
            }

            .profile-heading h1 {
                font-size: 19px;
            }
        }
    </style>
<link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>

<body>

<main class="student-profile-page">

    <a
        href="class.php?class_id=<?php echo $classId; ?>"
        class="profile-back"
    >
        ← بازگشت به فهرست کلاس
    </a>

    <section class="profile-card">

        <div class="profile-heading">

            <div class="profile-avatar">
                <?php
                echo e(
                    mb_substr(
                        $student['full_name'],
                        0,
                        1,
                        'UTF-8'
                    )
                );
                ?>
            </div>

            <div>
                <h1>
                    <?php echo e($student['full_name']); ?>
                </h1>

                <p>
                    دانش‌آموز پایه
                    <?php echo e(persianNumber($student['grade'])); ?>
                    -
                    کلاس
                    <?php echo e($student['class_name']); ?>
                </p>
            </div>

        </div>

        <div class="profile-info">

            <div class="profile-item">
                <span class="profile-label">
                    نام و نام خانوادگی
                </span>

                <span class="profile-value">
                    <?php echo e($student['full_name']); ?>
                </span>
            </div>

            <div class="profile-item">
                <span class="profile-label">
                    نام کاربری
                </span>

                <span class="profile-value">
                    <?php echo e($student['username']); ?>
                </span>
            </div>

            <div class="profile-item">
                <span class="profile-label">
                    شماره دانش‌آموزی
                </span>

                <span class="profile-value">
                    <?php
                    echo e(
                        $student['student_number'] !== null
                            ? $student['student_number']
                            : 'ثبت نشده'
                    );
                    ?>
                </span>
            </div>

            <div class="profile-item">
                <span class="profile-label">
                    پایه تحصیلی
                </span>

                <span class="profile-value">
                    <?php echo e(persianNumber($student['grade'])); ?>
                </span>
            </div>

            <div class="profile-item">
                <span class="profile-label">
                    کلاس
                </span>

                <span class="profile-value">
                    <?php echo e($student['class_name']); ?>
                </span>
            </div>

            <div class="profile-item">
                <span class="profile-label">
                    وضعیت حساب
                </span>

                <span class="profile-value">

                    <?php if ((int) $student['is_active'] === 1): ?>

                        <span class="profile-status active">
                            فعال
                        </span>

                    <?php else: ?>

                        <span class="profile-status inactive">
                            غیرفعال
                        </span>

                    <?php endif; ?>

                </span>
            </div>

        </div>

    </section>

</main>

</body>
</html>
