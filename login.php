
<?php
require_once __DIR__ . '/includes/session.php';
poodineh_start_session();

if (empty($_SESSION['login_csrf']) || !is_string($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/login_rate_limit.php';

$roles = [
    'student'   => 'دانش‌آموز',
    'teacher'   => 'معلم',
    'parent'    => 'والدین',
    'admin'     => 'مدیر مدرسه'
];

$role = isset($_GET['role']) && is_string($_GET['role'])
    ? $_GET['role']
    : 'student';

if (!array_key_exists($role, $roles)) {
    $role = 'student';
}

$roleTitle = $roles[$role];

$errorMessage = '';
$successMessage = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = isset($_POST['username']) && is_string($_POST['username'])
        ? trim($_POST['username'])
        : '';

    $password = isset($_POST['password']) && is_string($_POST['password'])
        ? $_POST['password']
        : '';

    $submittedRole = isset($_POST['role']) && is_string($_POST['role'])
        ? $_POST['role']
        : '';

    $submittedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if ($submittedToken === '' || !hash_equals($_SESSION['login_csrf'], $submittedToken)) {
        $errorMessage = 'درخواست ورود نامعتبر است. صفحه را تازه‌سازی و دوباره تلاش کنید.';
    } elseif (!array_key_exists($submittedRole, $roles)) {

        $errorMessage = 'نقش انتخاب‌شده معتبر نیست.';

    } elseif ($username === '' || $password === '') {

        $errorMessage = 'نام کاربری و رمز عبور را وارد کنید.';

    } elseif (strlen($username) > 50 || strlen($password) > 1024) {

        $errorMessage = 'نام کاربری یا رمز عبور بیش از حد طولانی است.';

    } else {

        $loginAttemptKey = poodinehLoginRateLimitKey($username, isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');

        if (poodinehLoginIsLimited($pdo, $loginAttemptKey, 10, 900)) {
            $errorMessage = 'تلاش‌های ورود بیش از حد بوده است. ۱۵ دقیقه دیگر دوباره تلاش کنید.';
        } else {

        try {

            $stmt = $pdo->prepare("
                SELECT
                    id,
                    username,
                    password_hash,
                    full_name,
                    role,
                    is_active,
                    must_change_password
                FROM users
                WHERE username = ?
                LIMIT 1
            ");

            $stmt->execute([$username]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (
                !$user ||
                !password_verify(
                    $password,
                    $user['password_hash']
                ) ||
                $user['role'] !== $submittedRole
            ) {

                $errorMessage =
                    'نام کاربری، رمز عبور یا نقش اشتباه است.';
                poodinehLoginRecordFailure($pdo, $loginAttemptKey);

            } elseif ((int) $user['is_active'] !== 1) {

                $errorMessage =
                    'حساب کاربری شما غیرفعال است.';
                poodinehLoginRecordFailure($pdo, $loginAttemptKey);

            } else {

                poodinehLoginClearFailures($pdo, $loginAttemptKey);

                /* ایجاد نشست امن جدید */
                session_regenerate_id(true);
                unset($_SESSION['login_csrf']);

                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['auth_password_hash'] = (string) $user['password_hash'];

                $_SESSION['must_change_password'] =
                    (int) $user['must_change_password'];

                /*
                 * تغییر رمز اجباری برای مدیر، معلم و دانش‌آموز
                 * باید قبل از هدایت به داشبورد انجام شود.
                 */
                if (
                    (int) $user['must_change_password'] === 1 &&
                    in_array(
                        $user['role'],
                        ['admin', 'teacher', 'student', 'parent'],
                        true
                    )
                ) {
                    header('Location: change_password.php');
                    exit;
                }

                /* هدایت مدیر */
                if ($user['role'] === 'admin') {
                    header('Location: admin/dashboard.php');
                    exit;
                }

                /* هدایت معلم */
                if ($user['role'] === 'teacher') {
                    header('Location: teacher/dashboard.php');
                    exit;
                }

                /* هدایت والدین */
                if ($user['role'] === 'parent') {
                    header('Location: parent/dashboard.php');
                    exit;
                }

                /* هدایت دانش‌آموز */
                if ($user['role'] === 'student') {
                    header('Location: student/dashboard.php');
                    exit;
                }

            }

        } catch (PDOException $e) {

            $errorMessage =
                'خطا در بررسی حساب کاربری. اتصال دیتابیس را بررسی کنید.';
        }
        }
    }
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
        ورود <?php
        echo htmlspecialchars(
            $roleTitle,
            ENT_QUOTES,
            'UTF-8'
        );
        ?> | پودینه
    </title>

    <link rel="stylesheet" href="assets/css/main.css">
    <link rel="stylesheet" href="assets/css/login.css">
    <link rel="stylesheet" href="assets/css/liquid-glass.css">
</head>

<body class="login-page">

    <div class="login-background">

        <div class="login-orb orb-one"></div>
        <div class="login-orb orb-two"></div>
        <div class="login-orb orb-three"></div>

    </div>

    <main class="login-wrapper">

        <a href="index.php" class="login-back">
            ← بازگشت به صفحه اصلی
        </a>

        <section class="login-card">

            <div class="login-brand">

                <span class="login-brand-icon">
                    🎓
                </span>

                <div>
                    <h1>پودینه</h1>
                    <span>Poodineh</span>
                </div>

            </div>

            <div class="login-heading">

                <span class="login-label">
                    ورود به سامانه
                </span>

                <h2>
                    سلام،
                    <?php
                    echo htmlspecialchars(
                        $roleTitle,
                        ENT_QUOTES,
                        'UTF-8'
                    );
                    ?>!
                </h2>

                <p>
                    برای ورود به فضای آموزشی پودینه،
                    اطلاعات حساب خود را وارد کنید.
                </p>

            </div>

            <?php if ($errorMessage !== ''): ?>

                <div class="login-error">

                    <span>⚠️</span>

                    <p>
                        <?php
                        echo htmlspecialchars(
                            $errorMessage,
                            ENT_QUOTES,
                            'UTF-8'
                        );
                        ?>
                    </p>

                </div>

            <?php endif; ?>

            <?php if ($successMessage !== ''): ?>

                <div class="login-success">

                    <span>✓</span>

                    <p>
                        <?php
                        echo htmlspecialchars(
                            $successMessage,
                            ENT_QUOTES,
                            'UTF-8'
                        );
                        ?>
                    </p>

                </div>

            <?php endif; ?>

            <form
                class="login-form"
                method="post"
                action="login.php?role=<?php
                echo urlencode($role);
                ?>"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION['login_csrf'], ENT_QUOTES, 'UTF-8'); ?>"
                >

                <input
                    type="hidden"
                    name="role"
                    value="<?php
                    echo htmlspecialchars(
                        $role,
                        ENT_QUOTES,
                        'UTF-8'
                    );
                    ?>"
                >

                <label for="username">
                    نام کاربری
                </label>

                <input
                    type="text"
                    id="username"
                    name="username"
                    maxlength="50"
                    value="<?php
                    echo htmlspecialchars(
                        $username,
                        ENT_QUOTES,
                        'UTF-8'
                    );
                    ?>"
                    placeholder="نام کاربری خود را وارد کنید"
                    autocomplete="username"
                    required
                >

                <label for="password">
                    رمز عبور
                </label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    maxlength="1024"
                    placeholder="رمز عبور خود را وارد کنید"
                    autocomplete="current-password"
                    required
                >

                <button
                    type="submit"
                    class="login-submit"
                >
                    ورود به پنل
                    <span>←</span>
                </button>

            </form>

            <div class="login-footer">
                مدرسه، یک قدم هوشمندتر
            </div>

        </section>

    </main>

</body>
</html>
