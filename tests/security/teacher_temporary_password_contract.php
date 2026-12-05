<?php
function teacherTemporaryPasswordAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$source = file_get_contents(__DIR__ . '/../../admin/teachers.php');
$strongGenerator = 'bin2hex(random_bytes(16))';

teacherTemporaryPasswordAssert(
    substr_count($source, $strongGenerator) === 2,
    'Both teacher creation and password reset must generate 128-bit temporary passwords.'
);

teacherTemporaryPasswordAssert(
    strpos($source, 'bin2hex(random_bytes(4))') === false,
    'Weak 32-bit temporary password generation must not remain.'
);

echo "Teacher temporary password strength contract passed." . PHP_EOL;
