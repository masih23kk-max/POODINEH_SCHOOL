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
$workflow = file_get_contents($root . '/.github/workflows/browser-smoke.yml');

homeworkSchemaAssert($form !== false && $schema !== false && $migration !== false && $workflow !== false, 'Homework form, schema, migration, and browser workflow must all be readable.');
homeworkSchemaAssert(
    strpos($form, "\$databaseDueAt = null;") !== false &&
    strpos($form, "'Y-m-d\\TH:i'") !== false,
    'The homework form must continue to support an omitted deadline and validate supplied dates.'
);
homeworkSchemaAssert(
    strpos($schema, 'title VARCHAR(200) NOT NULL') !== false &&
    strpos($schema, 'due_at DATETIME DEFAULT NULL') !== false,
    'Fresh schema must allow NULL homework deadlines and support the form title limit.'
);
homeworkSchemaAssert(
    strpos($migration, 'MODIFY COLUMN title VARCHAR(200) NOT NULL') !== false &&
    strpos($migration, 'MODIFY COLUMN due_at DATETIME NULL DEFAULT NULL') !== false,
    'Existing databases must receive both compatible homework column definitions.'
);

homeworkSchemaAssert(
    strpos($workflow, 'due_at TEXT DEFAULT NULL') !== false &&
    strpos($workflow, 'due_at TEXT NOT NULL') === false,
    'The isolated browser-test database must allow homework without a deadline, matching production.'
);

echo "Homework form and database schema contract passed." . PHP_EOL;
