<?php
/**
 * Centralized secure session startup for Poodineh.
 * Compatible with PHP 7.4+.
 */

if (!defined('POODINEH_SESSION_IDLE_SECONDS')) {
    /* Inactivity limit for a signed-in session (30 minutes). */
    define('POODINEH_SESSION_IDLE_SECONDS', 1800);
}

if (!defined('POODINEH_SESSION_ABSOLUTE_SECONDS')) {
    /* Hard limit for a signed-in session, even with activity (12 hours). */
    define('POODINEH_SESSION_ABSOLUTE_SECONDS', 43200);
}

if (!defined('POODINEH_SESSION_ROTATE_SECONDS')) {
    /* Rotate the session identifier periodically (15 minutes). */
    define('POODINEH_SESSION_ROTATE_SECONDS', 900);
}

if (!defined('POODINEH_SESSION_EXPIRED_KEY')) {
    define('POODINEH_SESSION_EXPIRED_KEY', '__poodineh_session_expired');
}

if (!function_exists('poodineh_send_no_store_headers')) {
    function poodineh_send_no_store_headers()
    {
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: 0');
        }
    }
}

if (!function_exists('poodineh_session_clear')) {
    /**
     * Remove all session data and the session cookie.
     * The expiry marker is kept so the login page can explain the logout.
     */
    function poodineh_session_clear()
    {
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

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}

if (!function_exists('poodineh_session_expire')) {
    function poodineh_session_expire()
    {
        poodineh_session_clear();

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $_SESSION = array();
        $_SESSION[POODINEH_SESSION_EXPIRED_KEY] = 1;

        return false;
    }
}

if (!function_exists('poodineh_session_touch')) {
    /**
     * Enforce idle and absolute timeouts, then refresh the activity markers.
     * Session data that was created without markers (for example a test
     * helper or a restored session) is adopted instead of rejected.
     */
    function poodineh_session_touch()
    {
        $now = time();

        if (
            !isset($_SESSION['__poodineh_started_at']) ||
            !isset($_SESSION['__poodineh_last_seen'])
        ) {
            $_SESSION['__poodineh_started_at'] = $now;
            $_SESSION['__poodineh_last_seen'] = $now;
            $_SESSION['__poodineh_rotated_at'] = $now;

            return true;
        }

        $startedAt = (int) $_SESSION['__poodineh_started_at'];
        $lastSeen = (int) $_SESSION['__poodineh_last_seen'];

        $idleExpired = ($now - $lastSeen) > POODINEH_SESSION_IDLE_SECONDS;
        $absoluteExpired = ($now - $startedAt) > POODINEH_SESSION_ABSOLUTE_SECONDS;

        if ($idleExpired || $absoluteExpired) {
            return poodineh_session_expire();
        }

        $_SESSION['__poodineh_last_seen'] = $now;

        $rotatedAt = isset($_SESSION['__poodineh_rotated_at'])
            ? (int) $_SESSION['__poodineh_rotated_at']
            : $startedAt;

        if (($now - $rotatedAt) >= POODINEH_SESSION_ROTATE_SECONDS) {
            session_regenerate_id(true);
            $_SESSION['__poodineh_rotated_at'] = $now;
        }

        return true;
    }
}

if (!function_exists('poodineh_start_session')) {
    function poodineh_start_session()
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            poodineh_send_no_store_headers();
            return poodineh_session_touch();
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');

        $isHttps = isset($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== ''
            && strtolower((string) $_SERVER['HTTPS']) !== 'off';

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);

        $started = session_start();
        if ($started) {
            poodineh_send_no_store_headers();

            return poodineh_session_touch();
        }

        return $started;
    }
}