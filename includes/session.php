<?php
/**
 * Centralized secure session startup for Poodineh.
 * Compatible with PHP 7.4+.
 */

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

if (!function_exists('poodineh_start_session')) {
    function poodineh_start_session()
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            poodineh_send_no_store_headers();
            return true;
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
        }

        return $started;
    }
}
