
<?php
require_once __DIR__ . '/includes/session.php';
poodineh_start_session();
date_default_timezone_set('Asia/Tehran');

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/password_policy.php';

/* بررسی ورود و نقش کاربر */
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    !in_array(
        $_SESSION['role'],
        ['admin', 'teacher', 'student', 'parent'],
        true
    )
) {
    $loginRole = isset($_SESSION['role']) &&
        is_string($_SESSION['role']) &&
        in_array($_SESSION['role'], ['admin', 'teacher', 'student', 'parent'], true)
        ? $_SESSION['role']
        : 'student';
    header('Location: login.php?role=' . urlencode($loginRole));
    exit;
}

$userId = (int) $_SESSION['user_id'];
$role = $_SESSION['role'];

/*
 * A password reset changes the stored hash. Reject any older session,
 * including direct visits to this page, before rendering or processing forms.
 */
try {
    $sessionAuthStmt = $pdo->prepare(
        'SELECT password_hash, role, is_active FROM users WHERE id = ? LIMIT 1'
    );
    $sessionAuthStmt->execute([$userId]);
    $sessionAuthUser = $sessionAuthStmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $error) {
    http_response_code(500);
    exit('خطا در بررسی حساب کاربری');
}

if (
    !$sessionAuthUser ||
    (int) $sessionAuthUser['is_active'] !== 1 ||
    $sessionAuthUser['role'] !== $role ||
    !isset($_SESSION['auth_password_hash']) ||
    !is_string($_SESSION['auth_password_hash']) ||
    !is_string($sessionAuthUser['password_hash']) ||
    !hash_equals($_SESSION['auth_password_hash'], $sessionAuthUser['password_hash'])
) {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
    header('Location: login.php?role=' . urlencode($role));
    exit;
}

$roleTitles = [
    'admin'   => 'مدیر',
    'teacher' => 'معلم',
    'student' => 'دانش‌آموز',
    'parent'  => 'والد'
];

$roleTitle = $roleTitles[$role];

$errorMessage = '';
$successMessage = '';

/* توکن امنیتی فرم */
if (empty($_SESSION['change_password_csrf'])) {
    $_SESSION['change_password_csrf'] =
        bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['change_password_csrf'];

/* پردازش فرم */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = isset($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    $currentPassword = isset($_POST['current_password'])
        ? $_POST['current_password']
        : '';

    $newPassword = isset($_POST['new_password'])
        ? $_POST['new_password']
        : '';

    $confirmPassword = isset($_POST['confirm_password'])
        ? $_POST['confirm_password']
        : '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        $errorMessage =
            'درخواست نامعتبر است. صفحه را دوباره بارگذاری کنید.';

    } elseif (
        !is_string($currentPassword) ||
        !is_string($newPassword) ||
        !is_string($confirmPassword) ||
        $currentPassword === '' ||
        $newPassword === '' ||
        $confirmPassword === ''
    ) {
        $errorMessage = 'تمام فیلدها را تکمیل کنید.';

    } elseif (!poodinehPasswordMeetsMinimumLength($newPassword)) {
        $errorMessage =
            'رمز جدید باید حداقل ۸ کاراکتر باشد.';

    } elseif (!poodinehPasswordWithinHashLimit($newPassword)) {
        $errorMessage =
            'رمز جدید نباید بیشتر از ۷۲ بایت باشد؛ این محدودیت برای جلوگیری از کوتاه‌شدن رمز هنگام هش‌سازی است.';

    } elseif ($newPassword !== $confirmPassword) {
        $errorMessage =
            'رمز جدید و تکرار آن یکسان نیستند.';

    } else {

        try {

            /* دریافت رمز فعلی کاربر */
            $stmt = $pdo->prepare("
                SELECT password_hash
                FROM users
                WHERE id = ?
                  AND role = ?
                  AND is_active = 1
                LIMIT 1
            ");

            $stmt->execute([$userId, $role]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (
                !$user ||
                !password_verify(
                    $currentPassword,
                    $user['password_hash']
                )
            ) {
                $errorMessage = 'رمز فعلی اشتباه است.';

            } else {

                $currentHash = $user['password_hash'];

                /* جلوگیری از استفاده مجدد از رمز فعلی */
                if (
                    password_verify(
                        $newPassword,
                        $currentHash
                    )
                ) {
                    $errorMessage =
                        'رمز جدید نمی‌تواند با رمز فعلی یکسان باشد.';

                } else {

                    /* بررسی رمزهای قبلی */
                    $historyStmt = $pdo->prepare("
                        SELECT password_hash
                        FROM password_history
                        WHERE user_id = ?
                    ");

                    $historyStmt->execute([$userId]);

                    $oldPasswords = $historyStmt->fetchAll(
                        PDO::FETCH_COLUMN
                    );

                    $passwordWasUsed = false;

                    foreach ($oldPasswords as $oldHash) {

                        if (
                            password_verify(
                                $newPassword,
                                $oldHash
                            )
                        ) {
                            $passwordWasUsed = true;
                            break;
                        }
                    }

                    if ($passwordWasUsed) {

                        $errorMessage =
                            'این رمز را قبلاً استفاده کرده‌اید. رمز دیگری انتخاب کنید.';

                    } else {

                        /* ساخت هش رمز جدید */
                        $newPasswordHash = password_hash(
                            $newPassword,
                            PASSWORD_DEFAULT
                        );

                        if ($newPasswordHash === false) {
                            throw new RuntimeException(
                                'Password hashing failed.'
                            );
                        }

                        /* ذخیره رمز قبلی و تغییر رمز در تراکنش */
                        $pdo->beginTransaction();

                        try {

                            $insertHistory = $pdo->prepare("
                                INSERT INTO password_history
                                    (user_id, password_hash)
                                VALUES (?, ?)
                            ");

                            $insertHistory->execute([
                                $userId,
                                $currentHash
                            ]);

                            $update = $pdo->prepare("
                                UPDATE users
                                SET
                                    password_hash = ?,
                                    must_change_password = 0
                                WHERE id = ?
                                  AND role = ?
                                  AND is_active = 1
                                  AND password_hash = ?
                            ");

                            $update->execute([
                                $newPasswordHash,
                                $userId,
                                $role,
                                $currentHash
                            ]);

                            if ($update->rowCount() !== 1) {
                                throw new RuntimeException(
                                    'Password update failed.'
                                );
                            }

                            $pdo->commit();

                            // Keep this session current; all other sessions retain the old hash.
                            $_SESSION['auth_password_hash'] = $newPasswordHash;

                            /*
                             * Rotate the session identifier after a credential
                             * change to reduce the risk of session fixation.
                             */
                            if (!session_regenerate_id(true)) {
                                $_SESSION = array();
                                session_destroy();
                                header('Location: login.php');
                                exit;
                            }

                            $successMessage =
                                'رمز ورود شما با موفقیت تغییر کرد.';

                            /* Rotate form and logout CSRF tokens after password change. */
                            $_SESSION['change_password_csrf'] =
                                bin2hex(random_bytes(32));
                            $_SESSION['logout_csrf'] =
                                bin2hex(random_bytes(32));

                            $csrfToken =
                                $_SESSION['change_password_csrf'];

                        } catch (Exception $e) {

                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }

                            throw $e;
                        }
                    }
                }
            }

        } catch (PDOException $e) {

            $errorMessage =
                'خطا در ذخیره رمز جدید. جدول تاریخچه رمزها و دیتابیس را بررسی کنید.';

        } catch (RuntimeException $e) {

            $errorMessage =
                'خطا در پردازش تغییر رمز. دوباره تلاش کنید.';
        }
    }
}

/* مسیر داشبورد هر نقش */
$dashboardUrls = [
    'admin'   => 'admin/dashboard.php',
    'teacher' => 'teacher/dashboard.php',
    'student' => 'student/dashboard.php',
    'parent'  => 'parent/dashboard.php'
];

$dashboardUrl = $dashboardUrls[$role];

/* امن‌سازی خروجی */
function e($value)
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

    <title>تغییر رمز ورود | پودینه</title>

    <link rel="stylesheet" href="assets/css/main.css">

    <link rel="stylesheet" href="assets/css/change-password.css">

    <link rel="stylesheet" href="assets/css/liquid-glass.css">
</head>

<body>

<main class="change-password-page">

    <section class="password-card">

        <h1>تغییر رمز ورود</h1>

        <p>
            <?php echo e($roleTitle); ?> عزیز،
            برای امنیت حساب خود رمز جدیدی انتخاب کنید.
        </p>

        <?php if ($errorMessage !== ''): ?>
            <div class="password-message password-error">
                <?php echo e($errorMessage); ?>
            </div>
        <?php endif; ?>

        <?php if ($successMessage !== ''): ?>
            <div class="password-message password-success">
                <?php echo e($successMessage); ?>
            </div>
        <?php endif; ?>

        <form method="post" action="change_password.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo e($csrfToken); ?>"
            >

            <label for="current_password">
                رمز فعلی
            </label>

            <div class="password-input-group">
                <input
                    type="password"
                    id="current_password"
                    name="current_password"
                    autocomplete="current-password"
                    required
                >

                <button
                    type="button"
                    class="password-toggle"
                    data-target="current_password"
                >
                    نمایش
                </button>
            </div>

            <label for="new_password">
                رمز جدید
            </label>

            <div class="password-input-group">
                <input
                    type="password"
                    id="new_password"
                    name="new_password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

                <button
                    type="button"
                    class="password-toggle"
                    data-target="new_password"
                >
                    نمایش
                </button>
            </div>

            <label for="confirm_password">
                تکرار رمز جدید
            </label>

            <div class="password-input-group">
                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

                <button
                    type="button"
                    class="password-toggle"
                    data-target="confirm_password"
                >
                    نمایش
                </button>
            </div>

            <button type="submit" class="password-submit">
                ذخیره رمز جدید
            </button>

        </form>

        <a
            href="<?php echo e($dashboardUrl); ?>"
            class="password-back"
        >
            ← بازگشت به داشبورد
        </a>

    </section>

</main>

<script>
(function () {

    var toggleButtons = document.querySelectorAll(
        '.password-toggle'
    );

    for (var i = 0; i < toggleButtons.length; i++) {

        toggleButtons[i].addEventListener('click', function () {

            var targetId = this.getAttribute('data-target');
            var input = document.getElementById(targetId);

            if (!input) {
                return;
            }

            if (input.type === 'password') {
                input.type = 'text';
                this.textContent = 'مخفی';
            } else {
                input.type = 'password';
                this.textContent = 'نمایش';
            }
        });
    }

})();
</script>

</body>
</html>
