
<?php
$requiredRole = 'parent';
require_once __DIR__ . '/../includes/auth.php';


$userId = (int) $_SESSION['user_id'];
$parentId = 0;
$children = [];
$grades = [];
$selectedStudentId = 0;
$selectedChild = null;
$errorMessage = '';

try {
    // پیدا کردن حساب والد
    $stmt = $pdo->prepare(
        "SELECT id FROM parents WHERE user_id = ? LIMIT 1"
    );
    $stmt->execute([$userId]);
    $parent = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($parent) {
        $parentId = (int) $parent['id'];
    }

    // دریافت فرزندان متصل به این والد
    if ($parentId > 0) {
        $stmt = $pdo->prepare("
            SELECT
                s.id,
                s.student_number,
                u.full_name
            FROM student_parents sp
            INNER JOIN students s ON s.id = sp.student_id
            INNER JOIN users u ON u.id = s.user_id
            INNER JOIN classes c
                ON c.id = s.class_id
                AND c.is_active = 1
                AND c.grade IN (7, 8, 9)
            WHERE sp.parent_id = ?
              AND u.role = 'student'
              AND u.is_active = 1
            ORDER BY u.full_name ASC
        ");

        $stmt->execute([$parentId]);
        $children = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // انتخاب دانش‌آموز
    if (!empty($children)) {
        $requestedStudentId = isset($_GET['student_id'])
            ? (int) $_GET['student_id']
            : 0;

        foreach ($children as $child) {
            if ((int) $child['id'] === $requestedStudentId) {
                $selectedChild = $child;
                break;
            }
        }

        // اگر شناسه معتبر نبود، اولین فرزند انتخاب شود
        if (!$selectedChild) {
            $selectedChild = $children[0];
        }

        $selectedStudentId = (int) $selectedChild['id'];

        // دریافت نمرات فقط برای دانش‌آموز متعلق به این والد
        $stmt = $pdo->prepare("
            SELECT
                sg.subject_name,
                sg.assessment_title,
                sg.grade,
                sg.max_grade,
                sg.term,
                sg.description,
                sg.created_at
            FROM student_grades sg
            INNER JOIN student_parents sp
                ON sp.student_id = sg.student_id
            INNER JOIN students s
                ON s.id = sg.student_id
            INNER JOIN users u
                ON u.id = s.user_id
                AND u.role = 'student'
                AND u.is_active = 1
            INNER JOIN classes c
                ON c.id = s.class_id
                AND c.is_active = 1
                AND c.grade IN (7, 8, 9)
            WHERE
                sp.parent_id = ?
                AND sg.student_id = ?
            ORDER BY sg.created_at DESC, sg.id DESC
        ");

        $stmt->execute([
            $parentId,
            $selectedStudentId
        ]);

        $grades = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {
    $errorMessage = 'دریافت اطلاعات با مشکل مواجه شد.';
}

function gradeEscape($value)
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

    <title>نمرات فرزند | پودینه</title>

    <link
        rel="stylesheet"
        href="../assets/css/parent-grades.css"
    >
<link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>

<body class="parent-grades-page">

<div class="grades-container">

    <header class="grades-header">

        <div>
            <span class="grades-label">POODINEH SCHOOL</span>

            <h1>نمرات فرزندم</h1>

            <p>
                مشاهده و پیگیری عملکرد تحصیلی دانش‌آموز
            </p>
        </div>

        <a href="dashboard.php" class="back-button">
            بازگشت به پنل
        </a>

    </header>

    <?php if ($errorMessage !== ''): ?>

        <div class="grades-message error-message">
            <?php echo gradeEscape($errorMessage); ?>
        </div>

    <?php elseif (empty($children)): ?>

        <div class="grades-message">
            <h2>دانش‌آموزی متصل نشده است</h2>

            <p>
                هنوز دانش‌آموزی به حساب والدین شما متصل نشده است.
            </p>
        </div>

    <?php else: ?>

        <section class="student-selector">

            <div class="student-info">
                <span>دانش‌آموز انتخاب‌شده</span>

                <h2>
                    <?php
                    echo gradeEscape($selectedChild['full_name']);
                    ?>
                </h2>

                <?php if (!empty($selectedChild['student_number'])): ?>
                    <p>
                        شماره دانش‌آموزی:
                        <?php
                        echo gradeEscape(
                            $selectedChild['student_number']
                        );
                        ?>
                    </p>
                <?php endif; ?>
            </div>

            <?php if (count($children) > 1): ?>

                <form method="get" class="child-select-form">

                    <label for="student_id">
                        انتخاب فرزند
                    </label>

                    <select
                        name="student_id"
                        id="student_id"
                        onchange="this.form.submit()"
                    >
                        <?php foreach ($children as $child): ?>

                            <option
                                value="<?php echo (int) $child['id']; ?>"
                                <?php
                                echo (
                                    (int) $child['id'] ===
                                    $selectedStudentId
                                ) ? 'selected' : '';
                                ?>
                            >
                                <?php
                                echo gradeEscape($child['full_name']);
                                ?>
                            </option>

                        <?php endforeach; ?>
                    </select>

                </form>

            <?php endif; ?>

        </section>

        <section class="grades-section">

            <div class="section-heading">
                <h2>کارنامه نمرات</h2>

                <span>
                    <?php echo count($grades); ?> نمره ثبت‌شده
                </span>
            </div>

            <?php if (empty($grades)): ?>

                <div class="grades-message">
                    <h3>هنوز نمره‌ای ثبت نشده است</h3>

                    <p>
                        پس از ثبت نمرات توسط مدرسه،
                        اطلاعات در این بخش نمایش داده می‌شود.
                    </p>
                </div>

            <?php else: ?>

                <div class="grades-table-wrapper">

                    <table class="grades-table">

                        <thead>
                            <tr>
                                <th>درس</th>
                                <th>عنوان ارزیابی</th>
                                <th>نمره</th>
                                <th>نوبت</th>
                                <th>توضیحات</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($grades as $grade): ?>

                                <tr>
                                    <td>
                                        <?php
                                        echo gradeEscape(
                                            $grade['subject_name']
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo gradeEscape(
                                            $grade['assessment_title']
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <span class="grade-value">
                                            <?php
                                            echo gradeEscape(
                                                $grade['grade']
                                            );
                                            ?>
                                        </span>

                                        <span class="grade-max">
                                            از
                                            <?php
                                            echo gradeEscape(
                                                $grade['max_grade']
                                            );
                                            ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?php
                                        echo gradeEscape(
                                            $grade['term']
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo !empty($grade['description'])
                                            ? gradeEscape(
                                                $grade['description']
                                            )
                                            : '—';
                                        ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

    <?php endif; ?>

    <footer class="grades-footer">
        پودینه؛ مدرسه‌ای هوشمندتر
    </footer>

</div>

</body>
</html>
