<?php
/**
 * Keep optional homework deadlines and title limits aligned across the form,
 * fresh-install schema, and existing-database migration.
 */
function homeworkSchemaAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$root = dirname(__DIR__, 2);
$form = file_get_contents($root . '/teacher/homework.php');
$schema = file_get_contents($root . '/database/schema.sql');
$migration = file_get_contents($root . '/database/migrations/2026_12_04_optional_homework_due_date.sql');

homeworkSchemaAssert($form !== false && $schema !== false && $migration !== false, 'Homework form, schema, and migration must all be readable.');
homeworkSchemaAssert(
    strpos($form, "\$databaseDueAt = null;") !== false &&
    strpos($form, "'Y-m-d\\TH:i'") !== false,
    'The homework form must continue to support an omitted deadline and validate supplied dates.'
);
homeworkSchemaAssert(
    preg_match('/title\\s+VARCHAR\\(200\\)\\s+NOT NULL/i', $schema) === 1 &&
    preg_match('/due_at\\s+DATETIME\\s+DEFAULT\\s+NULL/i', $schema) === 1,
    'Fresh schema must allow NULL homework deadlines and support the form title limit.'
);
homeworkSchemaAssert(
    strpos($migration, 'MODIFY COLUMN title VARCHAR(200) NOT NULL') !== false &&
    strpos($migration, 'MODIFY COLUMN due_at DATETIME NULL DEFAULT NULL') !== false,
    'Existing databases must receive both compatible homework column definitions.'
);

echo "Homework form and database schema contract passed." . PHP_EOL;
