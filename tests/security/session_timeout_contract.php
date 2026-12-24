<?php
/**
 * Contract checks for session idle/absolute timeout and id rotation.
 */
require_once __DIR__ . '/../../includes/session.php';

function sessionTimeoutAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

session_save_path(sys_get_temp_dir());
$_SERVER['HTTPS'] = 'off';

poodineh_start_session();
$_SESSION['user_id'] = 7;
$_SESSION['role'] = 'student';
$_SESSION['__poodineh_started_at'] = time() - 120;
$_SESSION['__poodineh_last_seen'] = time() - 60;
$_SESSION['__poodineh_rotated_at'] = time() - 60;

sessionTimeoutAssert(poodineh_session_touch() === true, 'Active session must stay valid.');
sessionTimeoutAssert((int) $_SESSION['__poodineh_last_seen'] >= time() - 1, 'Activity must refresh the idle marker.');
sessionTimeoutAssert(isset($_SESSION['user_id']), 'Active session must keep the user.');

/* Idle timeout */
$_SESSION['__poodineh_last_seen'] = time() - (POODINEH_SESSION_IDLE_SECONDS + 5);
sessionTimeoutAssert(poodineh_session_touch() === false, 'Idle session must expire.');
sessionTimeoutAssert(!isset($_SESSION['user_id']), 'Idle expiry must clear session data.');
sessionTimeoutAssert(!empty($_SESSION[POODINEH_SESSION_EXPIRED_KEY]), 'Idle expiry must leave a marker for the login page.');

/* Absolute timeout with recent activity */
poodineh_start_session();
$_SESSION['user_id'] = 8;
$_SESSION['role'] = 'admin';
$_SESSION['__poodineh_started_at'] = time() - (POODINEH_SESSION_ABSOLUTE_SECONDS + 5);
$_SESSION['__poodineh_last_seen'] = time();
$_SESSION['__poodineh_rotated_at'] = time();
sessionTimeoutAssert(poodineh_session_touch() === false, 'Session past the absolute limit must expire.');
sessionTimeoutAssert(!isset($_SESSION['user_id']), 'Absolute expiry must clear session data.');

/* Anonymous legacy session may initialize markers. */
poodineh_start_session();
$_SESSION = array('anonymous_flow' => 1);
sessionTimeoutAssert(poodineh_session_touch() === true, 'Anonymous session without markers may be initialized.');
sessionTimeoutAssert(isset($_SESSION['__poodineh_started_at']), 'Anonymous session must get timeout markers.');

/* Authenticated session with missing markers must fail closed. */
$_SESSION = array('user_id' => 9, 'role' => 'parent');
sessionTimeoutAssert(poodineh_session_touch() === false, 'Authenticated session without markers must expire.');
sessionTimeoutAssert(!isset($_SESSION['user_id']), 'Rejected legacy authenticated session must clear user data.');
sessionTimeoutAssert(!empty($_SESSION[POODINEH_SESSION_EXPIRED_KEY]), 'Rejected session must leave expiry marker.');

echo "Session timeout contract passed." . PHP_EOL;