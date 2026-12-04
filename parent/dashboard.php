
<?php
$requiredRole = 'parent';
require_once __DIR__ . '/../includes/auth.php';


$userId = (int) $_SESSION['user_id'];

/* دریافت اطلاعات حساب والد */
$parentStmt = $pdo->prepare(
    "SELECT
        p.id,
        p.phone,
        u.full_name
     FROM parents p
     INNER JOIN users u ON u.id = p.user_id
     WHERE p.user_id = :user_id
     AND u.role = 'parent'
     AND u.is_active = 1
     LIMIT 1"
);

$parentStmt->execute([
    ':user_id' => $userId
]);

$parent = $parentStmt->fetch(PDO::FETCH_ASSOC);

if (!$parent) {
    die('اطلاعات حساب والد پیدا نشد.');
}

/* دریافت فرزندان متصل به این والد */
$childrenStmt = $pdo->prepare(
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
     INNER JOIN students s ON s.id = sp.student_id
     INNER JOIN users u ON u.id = s.user_id
     INNER JOIN classes c ON c.id = s.class_id
    AND c.is_active = 1
    AND c.grade IN (7, 8, 9)
     WHERE sp.parent_id = :parent_id
     AND u.role = 'student'
     AND u.is_active = 1
     ORDER BY c.grade, c.class_name, u.full_name"
);

$childrenStmt->execute([
    ':parent_id' => $parent['id']
]);

$children = $childrenStmt->fetchAll(PDO::FETCH_ASSOC);

/* تبدیل اعداد به فارسی */
function parentDashboardPersianNumber($number)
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

    <title>پنل والدین | پودینه</title>

    <link
        rel="stylesheet"
        href="../assets/css/parent-dashboard.css"
    >

    <link rel="stylesheet" href="../assets/css/liquid-glass.css">

</head>

<body class="classes-page parent-dashboard-page">

    <div class="parent-dashboard">

        <header class="classes-header">

            <div>
                <h1>پنل والدین</h1>

                <p>
                    خوش آمدید،
                    <?php
                    echo htmlspecialchars(
                        $parent['full_name'],
                        ENT_QUOTES,
                        'UTF-8'
                    );
                    ?>
                </p>
            </div>

            <nav class="parent-dashboard-nav" aria-label="ناوبری والدین">
                <a href="announcements.php" class="classes-back">اطلاعیه‌های مدرسه</a>
                <a href="messages.php" class="classes-back">پیام‌رسان مدرسه</a>
                <a href="notifications.php" class="classes-back">اعلان‌های مدرسه</a>
                <a href="../logout.php" class="classes-back">خروج از حساب</a>
            </nav>

        </header>

        <main>

            <section class="classes-panel">

                <h2>فرزندان من</h2>

                <div class="classes-count">

                    تعداد فرزندان متصل:

                    <?php
                    echo parentDashboardPersianNumber(
                        count($children)
                    );
                    ?>

                </div>

                <?php if (count($children) > 0): ?>

                    <div class="classes-list">

                        <?php foreach ($children as $child): ?>

                            <article class="class-item">

                                <div class="student-info">

                                    <strong>
                                        <?php
                                        echo htmlspecialchars(
                                            $child['full_name'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );
                                        ?>
                                    </strong>

                                    <div class="student-number">

                                        پایه
                                        <?php
                                        echo parentDashboardPersianNumber(
                                            $child['grade']
                                        );
                                        ?>

                                        - کلاس

                                        <?php
                                        echo htmlspecialchars(
                                            $child['class_name'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );
                                        ?>

                                    </div>

                                    <div class="student-number">

                                        شماره دانش‌آموزی:

                                        <?php
                                        echo htmlspecialchars(
                                            $child['student_number'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );
                                        ?>

                                    </div>

                                    <?php if (!empty($child['relationship'])): ?>

                                        <div class="student-number">

                                            نسبت:

                                            <?php
                                            echo htmlspecialchars(
                                                $child['relationship'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            );
                                            ?>

                                        </div>

                                    <?php endif; ?>

                                </div>
                                
<a
    href="student.php?id=<?php echo (int) $child['id']; ?>"
    class="student-detail-link"
>
    مشاهده اطلاعات فرزند
    <span>←</span>
</a>

<a
    href="grades.php?student_id=<?php echo (int) $child['id']; ?>"
    class="student-detail-link"
>
    مشاهده نمرات
    <span>←</span>
</a>

<a
    href="discipline.php?student_id=<?php echo (int) $child['id']; ?>"
    class="student-detail-link"
>
    مشاهده سوابق انضباطی
    <span>←</span>
</a>

                            </article>

                        <?php endforeach; ?>

                    </div>

                <?php else: ?>

                    <div class="classes-empty">

                        هنوز دانش‌آموزی به حساب شما متصل نشده است.

                        <br>

                        لطفاً با مدیر مدرسه تماس بگیرید.

                    </div>

                <?php endif; ?>

            </section>

        </main>

    </div>

</body>
</html>
