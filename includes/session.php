<?php
/**
 * Centralized secure session startup for Poodineh.
 * Compatible with PHP 7.4+.
 */

if (!function_exists('poodineh_start_session')) {
    function poodineh_start_session()
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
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

        return session_start();
    }
}
