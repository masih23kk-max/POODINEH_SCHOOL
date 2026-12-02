<?php
require_once __DIR__ . '/includes/session.php';
poodineh_start_session();

/* پاک کردن اطلاعات نشست */
$_SESSION = array();

/* حذف کوکی نشست */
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

/* پایان نشست */
session_destroy();

/* بازگشت به صفحه ورود */
header('Location: login.php');
exit;