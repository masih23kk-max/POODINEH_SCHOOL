<?php
/**
 * PASSWORD_DEFAULT uses bcrypt on the project's PHP 7.4 target.
 * bcrypt considers at most the first 72 bytes of a password.
 */
if (!defined('POODINEH_PASSWORD_MAX_BYTES')) {
    define('POODINEH_PASSWORD_MAX_BYTES', 72);
}

if (!function_exists('poodinehPasswordWithinHashLimit')) {
    function poodinehPasswordWithinHashLimit($password)
    {
        return is_string($password)
            && strlen($password) <= POODINEH_PASSWORD_MAX_BYTES;
    }
}

/**
 * Require at least eight Unicode code points, independently of UTF-8 byte size.
 * Invalid UTF-8 and non-string inputs fail closed.
 */
if (!function_exists('poodinehPasswordMeetsMinimumLength')) {
    function poodinehPasswordMeetsMinimumLength($password)
    {
        if (!is_string($password)) {
            return false;
        }

        $length = preg_match_all('/[\\s\\S]/u', $password, $matches);

        return $length !== false && $length >= 8;
    }
}
