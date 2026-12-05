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
