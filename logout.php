<?php
require_once __DIR__ . '/includes/session.php';
poodineh_start_session();

if (!isset($_SESSION['user_id'], $_SESSION['role'])) {
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['logout_csrf']) || !is_string($_SESSION['logout_csrf'])) {
    $_SESSION['logout_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if ($submittedToken === '' || !hash_equals($_SESSION['logout_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('درخواست خروج نامعتبر است. صفحه را تازه‌سازی و دوباره تلاش کنید.');
    }

    $_SESSION = array();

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
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('روش درخواست پشتیبانی نمی‌شود.');
}

$csrfToken = htmlspecialchars($_SESSION['logout_csrf'], ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>خروج از پودینه</title>
    <link rel="stylesheet" href="assets/css/main.css">
    <link rel="stylesheet" href="assets/css/liquid-glass.css">\n    <script src="assets/js/theme.js" defer></script>
    <style>
        .logout-wrap{min-height:100vh;display:grid;place-items:center;padding:24px}
        .logout-card{width:min(100%,440px);padding:32px;border-radius:24px;background:rgba(255,255,255,.92);box-shadow:0 24px 70px rgba(48,35,90,.16);text-align:center}
        .logout-card h1{font-size:1.55rem;margin:0 0 12px;color:#29233d}
        .logout-card p{color:#625c73;line-height:1.9;margin:0 0 24px}
        .logout-actions{display:flex;gap:12px;justify-content:center;flex-wrap:wrap}
        .logout-actions button,.logout-actions a{border:0;border-radius:12px;padding:12px 22px;font:inherit;font-weight:700;text-decoration:none;cursor:pointer}
        .logout-confirm{background:#7d68db;color:#fff}
        .logout-cancel{background:#eeeaf9;color:#4b426c}
        @media(prefers-color-scheme:dark){.logout-card{background:#1c1a2a}.logout-card h1{color:#f2efff}.logout-card p{color:#c3bdd7}}
    </style>
</head>
<body class="logout-page">
    <main class="logout-wrap">
        <section class="logout-card" aria-labelledby="logout-title">
            <h1 id="logout-title">از حساب پودینه خارج می‌شوید؟</h1>
            <p>برای پایان امن نشست، خروج را تأیید کنید.</p>
            <div class="logout-actions">
                <form method="post" action="logout.php">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <button class="logout-confirm" type="submit">خروج از حساب</button>
                </form>
                <a class="logout-cancel" href="javascript:history.back()">بازگشت</a>
            </div>
        </section>
    </main>
</body>
</html>
