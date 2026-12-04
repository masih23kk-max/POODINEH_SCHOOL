
<?php
date_default_timezone_set('Asia/Tehran');

$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth.php';

/* -------------------- آمار داشبورد -------------------- */

$studentCount = 0;
$teacherCount = 0;
$classCount = 0;
$examCount = 0;

$fullName = isset($_SESSION['full_name']) && is_string($_SESSION['full_name'])
    ? $_SESSION['full_name']
    : 'مدیر مدرسه';

/* آمار کاربران فعال */

try {
    $stmt = $pdo->query(
        "SELECT role, COUNT(*) AS total
         FROM users
         WHERE is_active = 1
         GROUP BY role"
    );

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        if ($row['role'] === 'student') {
            $studentCount = (int) $row['total'];
        } elseif ($row['role'] === 'teacher') {
            $teacherCount = (int) $row['total'];
        }
    }
} catch (PDOException $e) {
    $studentCount = 0;
    $teacherCount = 0;
}

/* آمار کلاس‌های فعال */

try {
    $stmt = $pdo->query(
        "SELECT COUNT(*)
         FROM classes
         WHERE is_active = 1"
    );

    $classCount = (int) $stmt->fetchColumn();
} catch (PDOException $e) {
    $classCount = 0;
}

/* تعداد آزمون‌های ثبت‌شده */
try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM teacher_assessments");
    $examCount = (int) $stmt->fetchColumn();
} catch (PDOException $e) {
    $examCount = 0;
}

/* -------------------- توابع -------------------- */

function persianNumber($number)
{
    return strtr((string) $number, [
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
    ]);
}

function dashboardEscape($value)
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

    <title>داشبورد مدیریت | پودینه</title>

    <link
        rel="stylesheet"
        href="../assets/css/main.css"
    >

    <link
        rel="stylesheet"
        href="../assets/css/admin-dashboard.css"
    >

    <link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>

<body class="admin-dashboard">

<div class="admin-layout">

    <!-- نوار کناری -->

    <aside class="admin-sidebar">

        <div class="admin-brand">

            <span class="admin-brand-icon">
                🎓
            </span>

            <div>
                <h2>پودینه</h2>
                <span>Poodineh School</span>
            </div>

        </div>

        <div class="admin-menu-title">
            مدیریت مدرسه
        </div>

        <nav class="admin-menu">

            <a href="dashboard.php" class="active">
                <span>▦</span>
                <span>داشبورد</span>
            </a>

            <a href="students.php">
                <span>👨‍🎓</span>
                <span>مدیریت دانش‌آموزان</span>
            </a>

            <a href="teachers.php">
                <span>👨‍🏫</span>
                <span>مدیریت معلم‌ها</span>
            </a>

            <a href="classes.php">
                <span>🏫</span>
                <span>مدیریت کلاس‌ها</span>
            </a>

            <a href="grades.php">
                <span>📝</span>
                <span>ثبت نمرات</span>
            </a>

            <a href="parents.php">
                <span>👨‍👩‍👧</span>
                <span>مدیریت والدین</span>
            </a>

            <a href="schedule.php">
                <span>🗓️</span>
                <span>برنامه هفتگی</span>
            </a>

            <a href="attendance.php">
                <span>📋</span>
                <span>گزارش حضور و غیاب</span>
            </a>

            <a href="discipline.php">
                <span>⚖️</span>
                <span>مدیریت انضباطی</span>
            </a>

            <a href="announcements.php">
                <span>📢</span>
                <span>اطلاعیه‌های مدرسه</span>
            </a>

            <a href="messages.php">
                <span>💬</span>
                <span>پیام‌رسان مدرسه</span>
            </a>

            <a href="notifications.php">
                <span>🔔</span>
                <span>اعلان‌های مدرسه</span>
            </a>

            <div class="admin-menu-title">
                امکانات آموزشی
            </div>

            <a href="assessments.php">
                <span>📝</span>
                <span>نظارت بر آزمون‌ها</span>
            </a>

            <a href="#" class="menu-disabled" aria-disabled="true">
                <span>📚</span>
                <span>تکالیف</span>
                <small>به‌زودی</small>
            </a>

            <a href="#" class="menu-disabled" aria-disabled="true">
                <span>💬</span>
                <span>پیام‌ها</span>
                <small>به‌زودی</small>
            </a>

            <div class="admin-menu-title">
                حساب کاربری
            </div>

            <a href="../change_password.php">
                <span>🔐</span>
                <span>تغییر رمز ورود</span>
            </a>

            <a href="#" class="menu-disabled" aria-disabled="true">
                <span>⚙️</span>
                <span>تنظیمات</span>
                <small>به‌زودی</small>
            </a>

        </nav>

        <!-- اطلاعات مدیر و خروج -->

        <div class="admin-sidebar-bottom">

            <div class="admin-user">

                <div class="admin-avatar">
                    <?php
                    echo dashboardEscape(
                        function_exists('mb_substr')
                            ? mb_substr($fullName, 0, 1, 'UTF-8')
                            : substr($fullName, 0, 1)
                    );
                    ?>
                </div>

                <div>

                    <strong>
                        <?php echo dashboardEscape($fullName); ?>
                    </strong>

                    <span>مدیر مدرسه</span>

                </div>

            </div>

            <a
                href="../logout.php"
                class="admin-logout"
            >
                خروج از حساب ←
            </a>

        </div>

    </aside>

    <!-- محتوای اصلی -->

    <main class="admin-main">

        <!-- سربرگ -->

        <header class="admin-topbar">

            <div>

                <span class="admin-welcome-label">
                    پنل مدیریت پودینه
                </span>

                <h1>
                    سلام،
                    <?php echo dashboardEscape($fullName); ?>
                </h1>

                <p>
                    به فضای مدیریت مدرسه خوش آمدید.
                </p>

            </div>

            <div class="admin-topbar-date">

                <span>●</span>

                سامانه فعال است

            </div>

        </header>

        <!-- کارت خوش‌آمدگویی -->

        <section class="admin-welcome-card">

            <div>

                <span class="admin-card-label">
                    مدیریت هوشمند مدرسه
                </span>

                <h2>
                    مدرسه، یک قدم هوشمندتر
                </h2>

                <p>
                    از این بخش می‌توانید بخش‌های مختلف
                    مدرسه را مدیریت کنید.
                </p>

            </div>

            <div class="admin-welcome-icon">
                🎓
            </div>

        </section>

        <!-- آمار دیتابیس -->

        <section class="admin-stat-grid">

            <div class="admin-stat-card purple">

                <span>👨‍🎓</span>

                <p>دانش‌آموزان</p>

                <strong>
                    <?php echo persianNumber($studentCount); ?>
                </strong>

                <small>
                    دانش‌آموز فعال
                </small>

            </div>

            <div class="admin-stat-card mint">

                <span>👨‍🏫</span>

                <p>معلمان</p>

                <strong>
                    <?php echo persianNumber($teacherCount); ?>
                </strong>

                <small>
                    معلم فعال
                </small>

            </div>

            <div class="admin-stat-card blue">

                <span>🏫</span>

                <p>کلاس‌ها</p>

                <strong>
                    <?php echo persianNumber($classCount); ?>
                </strong>

                <small>
                    کلاس فعال
                </small>

            </div>

            <div class="admin-stat-card orange">

                <span>📝</span>

                <p>آزمون‌ها</p>

                <strong>
                    <?php echo persianNumber($examCount); ?>
                </strong>

                <small>
                    آزمون ایجادشده
                </small>

            </div>

        </section>

        <!-- دسترسی سریع -->

        <section class="admin-content-grid">

            <div class="admin-panel">

                <div class="admin-panel-heading">

                    <h3>دسترسی سریع</h3>

                    <span>Quick access</span>

                </div>

                <div class="admin-quick-actions">

                    <a href="students.php">
                        <span>＋</span>
                        مدیریت دانش‌آموزان
                    </a>

                    <a href="teachers.php">
                        <span>＋</span>
                        مدیریت معلم‌ها
                    </a>

                    <a href="classes.php">
                        <span>＋</span>
                        مدیریت کلاس‌ها
                    </a>

                    <a href="schedule.php">
                        <span>🗓️</span>
                        برنامه هفتگی
                    </a>

                    <a href="grades.php">
                        <span>📝</span>
                        ثبت نمرات
                    </a>

                    <a href="assessments.php">
                        <span>📋</span>
                        نظارت بر آزمون‌ها
                    </a>

                    <a href="attendance.php">
                        <span>📋</span>
                        گزارش حضور و غیاب
                    </a>

                </div>

            </div>

            <!-- وضعیت سامانه -->

            <div class="admin-panel admin-notice-panel">

                <div class="admin-panel-heading">

                    <h3>وضعیت سامانه</h3>

                    <span>System</span>

                </div>

                <div class="admin-system-status">

                    <span class="status-dot"></span>

                    <div>

                        <strong>
                            ورود مدیر موفق بود
                        </strong>

                        <p>
                            حساب شما به سامانه متصل است.
                        </p>

                    </div>

                </div>

                <div class="admin-system-status">

                    <span class="status-dot"></span>

                    <div>

                        <strong>
                            اتصال به پایگاه داده
                        </strong>

                        <p>
                            اطلاعات داشبورد از دیتابیس خوانده می‌شود.
                        </p>

                    </div>

                </div>

            </div>

        </section>

        <!-- پایین صفحه -->

        <footer class="admin-footer">

            پودینه © سامانه مدیریت مدرسه

        </footer>

    </main>

</div>

</body>
</html>
