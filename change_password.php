
<?php
require_once __DIR__ . '/includes/session.php';
poodineh_start_session();
date_default_timezone_set('Asia/Tehran');

require_once __DIR__ . '/config/database.php';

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
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$role = $_SESSION['role'];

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

    } elseif (strlen($newPassword) < 8) {
        $errorMessage =
            'رمز جدید باید حداقل ۸ کاراکتر باشد.';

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
                            ");

                            $update->execute([
                                $newPasswordHash,
                                $userId,
                                $role
                            ]);

                            if ($update->rowCount() !== 1) {
                                throw new RuntimeException(
                                    'Password update failed.'
                                );
                            }

                            $pdo->commit();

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

    <style>
        .change-password-page {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 25px;
            box-sizing: border-box;
            background: #11101b;
            color: #f5f3ff;
            font-family: inherit;
        }

        .password-card {
            width: 100%;
            max-width: 470px;
            padding: 32px;
            box-sizing: border-box;
            background: #1c1a2a;
            border: 1px solid rgba(169, 154, 255, .18);
            border-radius: 24px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, .25);
        }

        .password-card h1 {
            margin: 0 0 10px;
            font-size: 25px;
            color: #a99aff;
        }

        .password-card p {
            color: #b8b4ca;
            line-height: 1.9;
        }

        .password-card label {
            display: block;
            margin: 18px 0 8px;
            color: #e6e1ff;
        }

        .password-input-group {
            display: flex;
            align-items: stretch;
            gap: 8px;
        }

        .password-input-group input {
            flex: 1;
            min-width: 0;
            box-sizing: border-box;
            padding: 13px 15px;
            border: 1px solid #39354e;
            border-radius: 12px;
            background: #11101b;
            color: #fff;
            font: inherit;
            outline: none;
        }

        .password-input-group input:focus {
            border-color: #a99aff;
        }

        .password-toggle {
            flex-shrink: 0;
            min-width: 65px;
            padding: 0 12px;
            border: 1px solid #39354e;
            border-radius: 12px;
            background: #29263b;
            color: #c9c0ff;
            font: inherit;
            cursor: pointer;
        }

        .password-toggle:hover {
            background: #35304c;
            border-color: #a99aff;
        }

        .password-submit {
            width: 100%;
            margin-top: 24px;
            padding: 14px;
            border: 0;
            border-radius: 12px;
            background: #a99aff;
            color: #171326;
            font: inherit;
            font-weight: bold;
            cursor: pointer;
        }

        .password-submit:hover {
            background: #b9adff;
        }

        .password-message {
            padding: 12px 15px;
            border-radius: 12px;
            margin: 18px 0;
            line-height: 1.8;
        }

        .password-error {
            background: rgba(255, 100, 120, .12);
            color: #ff9eae;
            border: 1px solid rgba(255, 100, 120, .2);
        }

        .password-success {
            background: rgba(125, 224, 192, .12);
            color: #7de0c0;
            border: 1px solid rgba(125, 224, 192, .2);
        }

        .password-back {
            display: inline-block;
            margin-top: 20px;
            color: #a99aff;
            text-decoration: none;
        }

        @media (max-width: 520px) {
            .password-card {
                padding: 23px;
            }

            .password-toggle {
                min-width: 58px;
                padding: 0 8px;
                font-size: 13px;
            }
        }
    </style>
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
