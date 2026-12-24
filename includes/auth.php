<?php
/*
|--------------------------------------------------------------------------
| احراز هویت و بررسی دسترسی پودینه
|--------------------------------------------------------------------------
| این فایل در داشبورد مدیر، معلم، دانش‌آموز و والدین استفاده می‌شود.
| قبل از نمایش داشبورد، ورود، نقش، فعال بودن حساب و رمز اجباری بررسی می‌شود.
*/

require_once __DIR__ . '/session.php';
poodineh_start_session();

/* نقش مورد نیاز صفحه باید قبل از include تعیین شود */
if (
    !isset($requiredRole) ||
    !in_array(
        $requiredRole,
        ['admin', 'teacher', 'student', 'parent'],
        true
    )
) {
    http_response_code(403);
    exit('دسترسی غیرمجاز');
}

/* پایان نشست به دلیل انقضای زمان یا غیرفعال شدن حساب */
$sessionEnded = !empty($_SESSION[POODINEH_SESSION_EXPIRED_KEY]);

$sessionEndQuery = $sessionEnded ? '&timeout=1' : '';

/* بررسی وجود نشست */
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role'])
) {
    header(
        'Location: ../login.php?role=' .
        urlencode($requiredRole) .
        $sessionEndQuery
    );
    exit;
}

/* بررسی تطابق نقش با داشبورد */
if ($_SESSION['role'] !== $requiredRole) {
    header(
        'Location: ../login.php?role=' .
        urlencode($requiredRole)
    );
    exit;
}

/* اتصال دیتابیس */
require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];

/* بررسی وضعیت واقعی حساب در دیتابیس */
try {

    $authStmt = $pdo->prepare("
        SELECT
            id,
            role,
            is_active,
            must_change_password
        FROM users
        WHERE id = ?
        LIMIT 1
    ");

    $authStmt->execute([$userId]);

    $authUser = $authStmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    http_response_code(500);
    exit('خطا در بررسی حساب کاربری');
}

/* حساب حذف‌شده، غیرفعال یا با نقش تغییرکرده */
if (
    !$authUser ||
    (int) $authUser['is_active'] !== 1 ||
    $authUser['role'] !== $requiredRole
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

    header(
        'Location: ../login.php?role=' .
        urlencode($requiredRole) .
        '&timeout=1'
    );
    exit;
}

/* به‌روزرسانی وضعیت رمز از دیتابیس */
$_SESSION['must_change_password'] =
    (int) $authUser['must_change_password'];

/* جلوگیری از دور زدن تغییر رمز اجباری */
if (
    (int) $authUser['must_change_password'] === 1
) {
    header('Location: ../change_password.php');
    exit;
}