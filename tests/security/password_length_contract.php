<?php
require_once __DIR__ . '/../../includes/password_policy.php';

function passwordLengthAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

passwordLengthAssert(poodinehPasswordWithinHashLimit(str_repeat('a', 72)), 'A 72-byte password must be accepted.');
passwordLengthAssert(!poodinehPasswordWithinHashLimit(str_repeat('a', 73)), 'A 73-byte password must be rejected.');
passwordLengthAssert(poodinehPasswordWithinHashLimit(str_repeat('ش', 36)), 'A 36-character Persian password (72 UTF-8 bytes) must be accepted.');
passwordLengthAssert(!poodinehPasswordWithinHashLimit(str_repeat('ش', 37)), 'A 37-character Persian password (74 UTF-8 bytes) must be rejected.');
passwordLengthAssert(!poodinehPasswordWithinHashLimit(null), 'Non-string passwords must be rejected.');
passwordLengthAssert(poodinehPasswordMeetsMinimumLength(str_repeat('a', 8)), 'Eight ASCII characters must meet the minimum length.');
passwordLengthAssert(!poodinehPasswordMeetsMinimumLength(str_repeat('a', 7)), 'Seven ASCII characters must fail the minimum length.');
passwordLengthAssert(poodinehPasswordMeetsMinimumLength(str_repeat('ش', 8)), 'Eight Persian Unicode code points must meet the minimum length.');
passwordLengthAssert(!poodinehPasswordMeetsMinimumLength(str_repeat('ش', 7)), 'Seven Persian Unicode code points must fail the minimum length.');
passwordLengthAssert(!poodinehPasswordMeetsMinimumLength("\xFF"), 'Invalid UTF-8 passwords must fail the minimum length.');
passwordLengthAssert(!poodinehPasswordMeetsMinimumLength(null), 'Non-string passwords must fail the minimum length.');


$changePassword = file_get_contents(__DIR__ . '/../../change_password.php');
$createAdmin = file_get_contents(__DIR__ . '/../../tools/create_admin.php');
passwordLengthAssert(
    strpos($changePassword, "require_once __DIR__ . '/includes/password_policy.php';") !== false
        && strpos($changePassword, 'poodinehPasswordWithinHashLimit($newPassword)') !== false
        && strpos($changePassword, 'poodinehPasswordMeetsMinimumLength($newPassword)') !== false,
    'Password change must enforce the shared bcrypt byte limit.'
);
passwordLengthAssert(
    strpos($createAdmin, "require_once __DIR__ . '/../includes/password_policy.php';") !== false
        && strpos($createAdmin, 'poodinehPasswordWithinHashLimit($password)') !== false
        && strpos($createAdmin, 'poodinehPasswordMeetsMinimumLength($password)') !== false,
    'CLI administrator creation must enforce the shared bcrypt byte limit.'
);

echo "Password hash byte-limit contract passed." . PHP_EOL;
