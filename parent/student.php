
<?php
session_start();

/* بررسی ورود والد */
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'parent'
) {
    header('Location: ../login.php?role=parent');
    exit;
}

require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];

/* دریافت شناسه دانش‌آموز از آدرس */
$studentId = isset($_GET['id'])
    ? (int) $_GET['id']
    : 0;

if ($studentId <= 0) {
    die('شناسه دانش‌آموز معتبر نیست.');
}

/* دریافت شناسه والد */
$parentStmt = $pdo->prepare(
    "SELECT id
     FROM parents
     WHERE user_id = ?
     LIMIT 1"
);

$parentStmt->execute([$userId]);

$parent = $parentStmt->fetch(PDO::FETCH_ASSOC);

if (!$parent) {
    die('اطلاعات حساب والد پیدا نشد.');
}

/*
 * دریافت اطلاعات دانش‌آموز
 * فقط در صورتی که به همین والد متصل باشد
 */
$studentStmt = $pdo->prepare(
    "SELECT
        s.id,
        s.student_number,
        s.birth_date,
        s.gender,
        sp.relationship,
        u.full_name,
        c.grade,
        c.class_name
     FROM student_parents sp
     INNER JOIN students s
        ON s.id = sp.student_id
     INNER JOIN users u
        ON u.id = s.user_id
     INNER JOIN classes c
        ON c.id = s.class_id
     WHERE sp.parent_id = ?
     AND s.id = ?
     AND u.role = 'student'
     AND u.is_active = 1
     LIMIT 1"
);

$studentStmt->execute([
    $parent['id'],
    $studentId
]);

$student = $studentStmt->fetch(PDO::FETCH_ASSOC);

/* جلوگیری از مشاهده اطلاعات فرزند دیگران */
if (!$student) {
    die('دانش‌آموز پیدا نشد یا به حساب شما متصل نیست.');
}

/* تبدیل اعداد به فارسی */
function parentStudentPersianNumber($number)
{
    return str_replace(
        ['0','1','2','3','4','5','6','7','8','9'],
        ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'],
        (string) $number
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

    <title>
        اطلاعات دانش‌آموز | پودینه
    </title>

    <link
        rel="stylesheet"
        href="../assets/css/parent-dashboard.css"
    >

</head>

<body class="classes-page">

    <div class="parent-dashboard">

        <header class="classes-header">

            <div>
                <h1>اطلاعات دانش‌آموز</h1>

                <p>
                    مشاهده اطلاعات فرزند در سامانه پودینه
                </p>
            </div>

            <a
                href="dashboard.php"
                class="classes-back"
            >
                بازگشت به پنل والدین
            </a>

        </header>

        <main>

            <section class="classes-panel">

                <h2>
                    <?php
                    echo htmlspecialchars(
                        $student['full_name'],
                        ENT_QUOTES,
                        'UTF-8'
                    );
                    ?>
                </h2>

                <div class="classes-list">

                    <div class="class-item">

                        <div class="student-info">

                            <strong>
                                مشخصات دانش‌آموز
                            </strong>

                            <div class="student-number">
                                شماره دانش‌آموزی:
                                <?php
                                echo htmlspecialchars(
                                    $student['student_number'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                );
                                ?>
                            </div>

                            <div class="student-number">
                                پایه:
                                <?php
                                echo parentStudentPersianNumber(
                                    $student['grade']
                                );
                                ?>
                            </div>

                            <div class="student-number">
                                کلاس:
                                <?php
                                echo htmlspecialchars(
                                    $student['class_name'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                );
                                ?>
                            </div>

                            <?php if (!empty($student['relationship'])): ?>

                                <div class="student-number">
                                    نسبت:
                                    <?php
                                    echo htmlspecialchars(
                                        $student['relationship'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );
                                    ?>
                                </div>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

                <div class="student-academic-placeholder">

                    <span>📚</span>

                    <h3>وضعیت تحصیلی</h3>

                    <p>
                        بخش نمرات، آزمون‌ها و تکالیف
                        در مراحل بعدی به این صفحه اضافه می‌شود.
                    </p>

                </div>

            </section>

        </main>

    </div>

</body>
</html>
