<?php
/**
 * Ensure student uploads are rejected unless the public upload directory
 * has a verified Apache deny rule.
 */
function homeworkUploadProtectionAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$source = file_get_contents(__DIR__ . '/../../student/submit_homework.php');
homeworkUploadProtectionAssert($source !== false, 'Student homework submission source must be readable.');

$writePosition = strpos($source, '$protectionWrite = @file_put_contents(');
$failurePosition = strpos($source, '$protectionWrite === false');
$guardPosition = strpos($source, "if (\$uploadError === '')", $writePosition === false ? 0 : $writePosition);
$movePosition = strpos($source, 'move_uploaded_file(', $writePosition === false ? 0 : $writePosition);

homeworkUploadProtectionAssert(
    strpos($source, 'Require all denied') !== false &&
    strpos($source, '<IfModule mod_authz_core.c>') !== false &&
    strpos($source, '<IfModule !mod_authz_core.c>') !== false &&
    strpos($source, 'Deny from all') !== false &&
    strpos($source, 'Order allow,deny') !== false &&
    $writePosition !== false &&
    $failurePosition !== false &&
    $guardPosition !== false &&
    $movePosition !== false &&
    $writePosition < $failurePosition &&
    $failurePosition < $guardPosition &&
    $guardPosition < $movePosition,
    'Image files must not be moved into the public directory unless the deny rule was written successfully.'
);
homeworkUploadProtectionAssert(
    strpos($source, '@file_get_contents($htaccessPath) !== $htaccessContent') !== false &&
    strpos($source, 'ایمن‌سازی پوشه ذخیره تصویر ناموفق بود.') !== false,
    'The upload handler must verify the deny rule and report a safe failure when protection cannot be confirmed.'
);

echo "Homework upload directory protection contract passed." . PHP_EOL;
