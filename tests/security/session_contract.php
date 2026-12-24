<?php
require_once __DIR__ . '/../../includes/session.php';

function assert_session_setting($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

session_save_path(sys_get_temp_dir());
$_SERVER['HTTPS'] = 'off';
poodineh_start_session();
$params = session_get_cookie_params();
assert_session_setting(ini_get('session.use_strict_mode') === '1', 'Strict session mode must be enabled.');
assert_session_setting(ini_get('session.use_only_cookies') === '1', 'Session IDs must use cookies only.');
assert_session_setting(ini_get('session.use_trans_sid') === '0', 'Session IDs must not be added to URLs.');
assert_session_setting($params['httponly'] === true, 'Session cookie must be HttpOnly.');
assert_session_setting($params['samesite'] === 'Lax', 'Session cookie SameSite must be Lax.');
assert_session_setting($params['path'] === '/', 'Session cookie path must be site root.');
assert_session_setting($params['secure'] === false, 'Local HTTP session cookie must not require HTTPS.');
session_destroy();

$_SERVER['HTTPS'] = 'on';
poodineh_start_session();
$params = session_get_cookie_params();
assert_session_setting($params['secure'] === true, 'HTTPS session cookie must be Secure.');
session_destroy();

$loginSource = file_get_contents(__DIR__ . '/../../login.php');
assert_session_setting(
    strpos($loginSource, "if (!session_regenerate_id(true))") !== false,
    "Login must check whether session ID rotation succeeds."
);
assert_session_setting(
    strpos($loginSource, "poodineh_session_clear();") !== false,
    "Login must clear the session if ID rotation fails."
);

fwrite(STDOUT, "Session security contract OK.\n");
