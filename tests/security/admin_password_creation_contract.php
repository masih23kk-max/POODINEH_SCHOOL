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
