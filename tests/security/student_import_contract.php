<?php
$importSource = file_get_contents(__DIR__ . '/../../admin/students_import.php');
$schema = file_get_contents(__DIR__ . '/../../database/schema.sql');

function studentImportAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

studentImportAssert($importSource !== false && $schema !== false, 'Student import and schema sources must be readable.');
studentImportAssert(
    strpos($importSource, 'mb_strlen($fullName, \'UTF-8\') > 100') !== false,
    'Bulk import must reject names longer than the users.full_name column.'
);
studentImportAssert(
    preg_match('/full_name\\s+VARCHAR\\(100\\)/i', $schema) === 1,
    'Database full_name capacity must remain explicitly defined as 100 characters.'
);
studentImportAssert(
    strpos($importSource, "VALUES (?, ?, ?, 'student', 1, 1)") !== false,
    'Imported student accounts must be active and require a first-login password change.'
);
studentImportAssert(
    strpos($importSource, '$pdo->beginTransaction()') !== false
        && strpos($importSource, '$pdo->commit()') !== false
        && strpos($importSource, '$pdo->rollBack()') !== false,
    'Bulk student import must remain atomic.'
);
studentImportAssert(
    strpos($importSource, 'grade IN (7, 8, 9)') !== false
        && strpos($importSource, 'in_array($grade, array(7, 8, 9), true)') !== false,
    'Bulk import must be restricted to active classes in grades 7, 8, and 9.'
);

echo "Bulk student import contract passed." . PHP_EOL;
