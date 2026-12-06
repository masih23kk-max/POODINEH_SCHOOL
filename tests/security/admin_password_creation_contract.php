<?php
require_once __DIR__ . '/../../includes/password_policy.php';

function adminPasswordCreationAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

adminPasswordCreationAssert(
    poodinehPasswordWithinHashLimit(str_repeat('a', 72)),
    'A 72-byte administrator-created password must be accepted.'
);
adminPasswordCreationAssert(
    !poodinehPasswordWithinHashLimit(str_repeat('a', 73)),
    'A 73-byte administrator-created password must be rejected.'
);

$adminTool = file_get_contents(__DIR__ . '/../../tools/create_admin.php');
$readme = file_get_contents(__DIR__ . '/../../README.md');

adminPasswordCreationAssert(
    $adminTool !== false &&
    strpos($adminTool, 'adminSetupPasswordPrompt') !== false &&
    strpos($adminTool, 'Read-Host -AsSecureString') !== false &&
    strpos($adminTool, 'ToBase64String([Text.Encoding]::UTF8.GetBytes($plain))') !== false &&
    strpos($adminTool, 'base64_decode(trim($encoded), true)') !== false &&
    strpos($adminTool, "stty -echo < /dev/tty") !== false &&
    strpos($adminTool, "stty -g < /dev/tty") !== false &&
    strpos($adminTool, 'stty -echo < /dev/tty 2>/dev/null && printf "echo-disabled"') !== false &&
    strpos($adminTool, "adminSetupPasswordPrompt('رمز عبور مدیر (ورودی مخفی)')") !== false,
    'The initial administrator password must be collected without console echo on Windows and Unix-like terminals.'
);

adminPasswordCreationAssert(
    $readme !== false &&
    strpos($readme, 'رمز هنگام تایپ در کنسول نمایش داده می‌شود') === false &&
    strpos($readme, 'ورودی مخفی') !== false,
    'Setup documentation must no longer warn that the initial administrator password is echoed.'
);

$parents = file_get_contents(__DIR__ . '/../../admin/parents.php');
$students = file_get_contents(__DIR__ . '/../../admin/students.php');

adminPasswordCreationAssert(
    strpos($parents, "require_once __DIR__ . '/../includes/password_policy.php';") !== false
        && strpos($parents, 'poodinehPasswordWithinHashLimit($password)') !== false
        && strpos($parents, 'poodinehPasswordMeetsMinimumLength($password)') !== false
        && strpos($parents, 'بیش از ۷۲ بایت') !== false
        && strpos($parents, 'minlength="8" maxlength="72"') !== false,
    'Parent account creation must enforce the bcrypt byte limit.'
);

adminPasswordCreationAssert(
    strpos($students, "require_once __DIR__ . '/../includes/password_policy.php';") !== false
        && strpos($students, 'poodinehPasswordWithinHashLimit($password)') !== false
        && strpos($students, 'poodinehPasswordMeetsMinimumLength($password)') !== false
        && strpos($students, 'حداکثر ۷۲ بایت') !== false
        && strpos($students, 'maxlength="72"') !== false,
    'Manual student account creation must enforce the bcrypt byte limit.'
);

echo "Administrator-created account password limits passed." . PHP_EOL;
