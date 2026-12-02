
<?php
$requiredRole = 'student';

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];

$student = null;
$gradeCount = 0;
$errorMessage = '';

function studentDashboardEscape($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function studentDashboardFirstChar($value)
{
    $value = (string) $value;

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, 1, 'UTF-8');
    }

    if (preg_match('/^./us', $value, $matches)) {
        return $matches[0];
    }

    return '👤';
}

try {

    /*
     * دریافت اطلاعات دانش‌آموز و کلاس او
     */
    $stmt = $pdo->prepare(
        "SELECT
            s.id,
            s.student_number,
            u.full_name,
            c.grade,
            c.class_name
         FROM students s
         INNER JOIN users u
            ON u.id = s.user_id
         LEFT JOIN classes c
            ON c.id = s.class_id
         WHERE s.user_id = ?
         LIMIT 1"
    );

    $stmt->execute([$userId]);

    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    /*
     * تعداد نمرات ثبت‌شده برای دانش‌آموز
     */
    if ($student) {

        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM student_grades
             WHERE student_id = ?"
        );

        $stmt->execute([
            (int) $student['id']
        ]);

        $gradeCount = (int) $stmt->fetchColumn();
    }

} catch (PDOException $e) {

    $errorMessage = 'دریافت اطلاعات داشبورد با مشکل مواجه شد.';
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

    <title>داشبورد دانش‌آموز | پودینه</title>

    <link
        rel="stylesheet"
        href="../assets/css/student-dashboard.css?v=2"
    >
</head>

<body class="student-dashboard-page">

<div class="student-layout">

    <aside class="student-sidebar">

        <div class="student-brand">

            <div class="brand-icon">
                پ
            </div>

            <div>
                <h2>پودینه</h2>
                <span>POODINEH SCHOOL</span>
            </div>

        </div>

        <nav class="student-navigation">

            <a href="dashboard.php" class="nav-link active">
                <span>🏠</span>
                <span>داشبورد</span>
            </a>

            <a href="grades.php" class="nav-link">
                <span>📝</span>
                <span>نمرات من</span>
            </a>

            <a href="schedule.php" class="nav-link">
                <span>🗓️</span>
                <span>برنامه هفتگی</span>
            </a>

            <div class="nav-link disabled">
                <span>📚</span>
                <span>درس‌های من</span>
                <small>به‌زودی</small>
            </div>

            <a href="homework.php" class="nav-link">
                <span>✏️</span>
                <span>تکالیف</span>
            </a>

            <div class="nav-link disabled">
                <span>🧠</span>
                <span>آزمون‌ها</span>
                <small>به‌زودی</small>
            </div>

            <a href="../change_password.php" class="nav-link">
                <span>🔐</span>
                <span>تغییر رمز ورود</span>
            </a>

            <div class="nav-link disabled">
                <span>💬</span>
                <span>پیام‌ها</span>
                <small>به‌زودی</small>
            </div>

        </nav>

        <div class="sidebar-bottom">

            <a href="../logout.php" class="logout-link">
                <span>🚪</span>
                خروج از حساب
            </a>

        </div>

    </aside>

    <main class="student-main">

        <header class="student-topbar">

            <div>
                <span class="topbar-caption">
                    پنل دانش‌آموز
                </span>

                <h1>داشبورد من</h1>
            </div>

            <div class="student-avatar">

                <?php
                echo $student
                    ? studentDashboardEscape(
                        studentDashboardFirstChar(
                            $student['full_name']
                        )
                    )
                    : '👤';
                ?>

            </div>

        </header>

        <?php if ($errorMessage !== ''): ?>

            <div class="dashboard-message error-message">
                <?php
                echo studentDashboardEscape($errorMessage);
                ?>
            </div>

        <?php elseif (!$student): ?>

            <div class="dashboard-message">

                <h2>پرونده دانش‌آموزی پیدا نشد</h2>

                <p>
                    حساب کاربری شما هنوز به پرونده دانش‌آموزی متصل نشده است.
                    لطفاً با مدیر مدرسه تماس بگیرید.
                </p>

            </div>

        <?php else: ?>

            <section class="welcome-section">

                <div class="welcome-text">

                    <span class="welcome-label">
                        خوش اومدی به پودینه
                    </span>

                    <h2>
                        سلام،
                        <?php
                        echo studentDashboardEscape(
                            $student['full_name']
                        );
                        ?>
                        👋
                    </h2>

                    <p>
                        آماده‌ای امروز یک قدم به موفقیت نزدیک‌تر بشی؟
                    </p>

                </div>

                <div class="welcome-decoration">
                    <span>✦</span>
                    <span>✦</span>
                    <span>✦</span>
                </div>

            </section>

            <section class="student-stats">

                <div class="stat-card purple-stat">

                    <div class="stat-icon">
                        📝
                    </div>

                    <div>
                        <span>نمرات ثبت‌شده</span>

                        <strong>
                            <?php echo $gradeCount; ?>
                        </strong>
                    </div>

                </div>

                <div class="stat-card mint-stat">

                    <div class="stat-icon">
                        🏫
                    </div>

                    <div>
                        <span>پایه تحصیلی</span>

                        <strong>
                            <?php
                            echo !empty($student['grade'])
                                ? studentDashboardEscape(
                                    $student['grade']
                                )
                                : '—';
                            ?>
                        </strong>
                    </div>

                </div>

                <div class="stat-card orange-stat">

                    <div class="stat-icon">
                        👥
                    </div>

                    <div>
                        <span>کلاس</span>

                        <strong>
                            <?php
                            echo !empty($student['class_name'])
                                ? studentDashboardEscape(
                                    $student['class_name']
                                )
                                : '—';
                            ?>
                        </strong>
                    </div>

                </div>

            </section>

            <section class="student-content-section">

                <div class="content-heading">

                    <div>
                        <span>دسترسی سریع</span>
                        <h2>بخش‌های آموزشی</h2>
                    </div>

                </div>

                <div class="student-feature-grid">

                    <a href="grades.php" class="feature-card">

                        <div class="feature-icon purple-icon">
                            📝
                        </div>

                        <h3>نمرات من</h3>

                        <p>
                            مشاهده نمرات و پیگیری عملکرد درسی
                        </p>

                        <span class="feature-arrow">
                            ←
                        </span>

                    </a>

                    <div class="feature-card feature-disabled">

                        <div class="feature-icon blue-icon">
                            📚
                        </div>

                        <h3>درس‌های من</h3>

                        <p>
                            دسترسی به محتوای آموزشی کلاس
                        </p>

                        <span class="coming-soon">
                            به‌زودی
                        </span>

                    </div>

                    <a href="schedule.php" class="feature-card">

                        <div class="feature-icon mint-icon">
                            📅
                        </div>

                        <h3>برنامه هفتگی</h3>

                        <p>
                            مشاهده برنامه هفتگی کلاس
                        </p>

                        <span class="feature-arrow">
                            ←
                        </span>

                    </a>

                    <a href="homework.php" class="feature-card">

                        <div class="feature-icon orange-icon">
                            ✏️
                        </div>

                        <h3>تکالیف من</h3>

                        <p>
                            مشاهده تکالیف و مهلت تحویل آن‌ها
                        </p>

                        <span class="feature-arrow">
                            ←
                        </span>

                    </a>

                    <div class="feature-card feature-disabled">

                        <div class="feature-icon blue-icon">
                            🧠
                        </div>

                        <h3>آزمون‌ها</h3>

                        <p>
                            شرکت در آزمون‌های مدرسه
                        </p>

                        <span class="coming-soon">
                            به‌زودی
                        </span>

                    </div>

                    <div class="feature-card feature-disabled">

                        <div class="feature-icon purple-icon">
                            💬
                        </div>

                        <h3>گفت‌وگو</h3>

                        <p>
                            ارتباط با معلم و هم‌کلاسی‌ها
                        </p>

                        <span class="coming-soon">
                            به‌زودی
                        </span>

                    </div>

                </div>

            </section>

        <?php endif; ?>

        <footer class="student-footer">
            پودینه؛ مدرسه‌ای هوشمندتر
        </footer>

    </main>

</div>

</body>
</html>
