<?php
$requiredRole = 'student';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];

$student = null;
$grades = [];
$errorMessage = '';

try {
    // پیدا کردن دانش‌آموز متعلق به حساب واردشده
    $stmt = $pdo->prepare("
        SELECT s.id, s.student_number
        FROM students s
        INNER JOIN classes c
            ON c.id = s.class_id
            AND c.is_active = 1
            AND c.grade IN (7, 8, 9)
        WHERE s.user_id = ?
        LIMIT 1
    ");

    $stmt->execute([$userId]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($student) {
        $studentId = (int) $student['id'];

        // دریافت نمرات خود دانش‌آموز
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
            INNER JOIN students s
                ON s.id = sg.student_id
                AND s.user_id = ?
            INNER JOIN users u
                ON u.id = s.user_id
                AND u.role = 'student'
                AND u.is_active = 1
            INNER JOIN classes c
                ON c.id = s.class_id
                AND c.is_active = 1
                AND c.grade IN (7, 8, 9)
            WHERE sg.student_id = ?
            ORDER BY sg.created_at DESC, sg.id DESC
        ");

        $stmt->execute([$userId, $studentId]);
        $grades = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {
    $errorMessage = 'دریافت نمرات با مشکل مواجه شد.';
}

function studentGradeEscape($value)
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

    <title>نمرات من | پودینه</title>

    <link
        rel="stylesheet"
        href="../assets/css/student-grades.css"
    >
<link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>

<body class="student-grades-page">

<div class="grades-container">

    <header class="grades-header">
        <div>
            <span class="grades-label">POODINEH SCHOOL</span>
            <h1>نمرات من</h1>
            <p>اینجا می‌تونی عملکرد درسی خودت رو دنبال کنی.</p>
        </div>

        <a href="dashboard.php" class="back-button">
            بازگشت به پنل
        </a>
    </header>

    <?php if ($errorMessage !== ''): ?>

        <div class="grades-message error-message">
            <?php echo studentGradeEscape($errorMessage); ?>
        </div>

    <?php elseif (!$student): ?>

        <div class="grades-message">
            <h2>حساب دانش‌آموزی پیدا نشد</h2>
            <p>
                حساب کاربری شما هنوز به پرونده دانش‌آموزی متصل نشده است.
            </p>
        </div>

    <?php elseif (empty($grades)): ?>

        <div class="grades-message">
            <h2>هنوز نمره‌ای ثبت نشده است</h2>
            <p>
                وقتی معلم یا مدیر نمره‌ای ثبت کند،
                در این بخش نمایش داده می‌شود.
            </p>
        </div>

    <?php else: ?>

        <section class="grades-section">

            <div class="section-heading">
                <h2>کارنامه نمرات</h2>

                <span>
                    <?php echo count($grades); ?> نمره
                </span>
            </div>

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
                                    echo studentGradeEscape(
                                        $grade['subject_name']
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo studentGradeEscape(
                                        $grade['assessment_title']
                                    );
                                    ?>
                                </td>

                                <td>
                                    <span class="grade-value">
                                        <?php
                                        echo studentGradeEscape(
                                            $grade['grade']
                                        );
                                        ?>
                                    </span>

                                    <span class="grade-max">
                                        از
                                        <?php
                                        echo studentGradeEscape(
                                            $grade['max_grade']
                                        );
                                        ?>
                                    </span>
                                </td>

                                <td>
                                    <?php
                                    echo studentGradeEscape(
                                        $grade['term']
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo !empty($grade['description'])
                                        ? studentGradeEscape(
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

        </section>

    <?php endif; ?>

    <footer class="grades-footer">
        پودینه؛ مدرسه‌ای هوشمندتر
    </footer>

</div>

</body>
</html>
