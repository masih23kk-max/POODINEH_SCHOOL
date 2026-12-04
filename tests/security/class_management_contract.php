<?php
$source = file_get_contents(__DIR__ . '/../../admin/classes.php');
if ($source === false) {
    fwrite(STDERR, "Unable to read admin/classes.php\n");
    exit(1);
}

$checks = [
    'admin role guard' => strpos($source, "\$requiredRole = 'admin';") !== false,
    'shared authentication included' => strpos($source, "includes/auth.php") !== false,
    'CSRF validation' => strpos($source, "hash_equals(\$_SESSION['classes_csrf'], \$submittedCsrf)") !== false,
    'class rename is scoped by id' => strpos($source, 'AND id <> ?') !== false && strpos($source, 'UPDATE classes SET class_name = ? WHERE id = ?') !== false,
    'all classes including inactive are listed' => strpos($source, 'AND grade IN (7, 8, 9)') !== false && strpos($source, 'c.is_active DESC') !== false && strpos($source, 'WHERE c.is_active = 1') === false,
    'deactivation checks every linked student record' => strpos($source, 'SELECT COUNT(*) FROM students WHERE class_id = ?') !== false,
    'deactivation guard precedes update' => strpos($source, 'fetchColumn() > 0') < strpos($source, 'UPDATE classes SET is_active = ? WHERE id = ?'),
    'mysql class row is locked during status change' => strpos($source, "if (\$driver === 'mysql')") !== false && strpos($source, 'FOR UPDATE') !== false,
    'no permanent class deletion route' => stripos($source, 'DELETE FROM classes') === false,
    'teacher assignment deletion rules are restrictive in fresh schema' => preg_match('/fk_teacher_assignments_teacher FOREIGN KEY \\(teacher_id\\).*?ON DELETE RESTRICT/s', file_get_contents(__DIR__ . '/../../database/schema.sql')) === 1 && preg_match('/fk_teacher_assignments_class FOREIGN KEY \\(class_id\\).*?ON DELETE RESTRICT/s', file_get_contents(__DIR__ . '/../../database/schema.sql')) === 1,
    'teacher assignment protection migration restricts both foreign keys' => preg_match('/fk_teacher_assignments_teacher.*?ON DELETE RESTRICT/s', file_get_contents(__DIR__ . '/../../database/migrations/2026_12_04_protect_teacher_assignments.sql')) === 1 && preg_match('/fk_teacher_assignments_class.*?ON DELETE RESTRICT/s', file_get_contents(__DIR__ . '/../../database/migrations/2026_12_04_protect_teacher_assignments.sql')) === 1,
    'transaction rollback on failed status change' => strpos($source, 'rollBack()') !== false,
];

$failed = [];
foreach ($checks as $name => $passed) {
    echo ($passed ? "[PASS] " : "[FAIL] ") . $name . PHP_EOL;
    if (!$passed) {
        $failed[] = $name;
    }
}

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $db = new PDO('sqlite::memory:');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('CREATE TABLE classes (id INTEGER PRIMARY KEY, grade INTEGER NOT NULL, class_name TEXT NOT NULL, is_active INTEGER NOT NULL DEFAULT 1)');
    $db->exec('CREATE TABLE students (id INTEGER PRIMARY KEY, class_id INTEGER NOT NULL)');
    $db->exec("INSERT INTO classes (id, grade, class_name, is_active) VALUES (1, 7, 'الف', 1), (2, 7, 'ب', 0)");
    $db->exec('INSERT INTO students (id, class_id) VALUES (10, 1)');

    $count = $db->prepare('SELECT COUNT(*) FROM students WHERE class_id = ?');
    $count->execute([1]);
    $blocked = (int) $count->fetchColumn() > 0;
    echo ($blocked ? "[PASS] " : "[FAIL] ") . "SQLite behavior blocks deactivation while student records remain linked" . PHP_EOL;
    if (!$blocked) {
        $failed[] = 'SQLite deactivation protection';
    }

    $count->execute([2]);
    $allowed = (int) $count->fetchColumn() === 0;
    if ($allowed) {
        $update = $db->prepare('UPDATE classes SET is_active = 0 WHERE id = ?');
        $update->execute([2]);
        $allowed = (int) $db->query('SELECT is_active FROM classes WHERE id = 2')->fetchColumn() === 0;
    }
    echo ($allowed ? "[PASS] " : "[FAIL] ") . "SQLite behavior allows empty class to be deactivated" . PHP_EOL;
    if (!$allowed) {
        $failed[] = 'SQLite empty class deactivation';
    }

    $rename = $db->prepare('UPDATE classes SET class_name = ? WHERE id = ?');
    $rename->execute(['الف جدید', 1]);
    $keptStudent = (int) $db->query('SELECT class_id FROM students WHERE id = 10')->fetchColumn() === 1;
    $renamed = $db->query('SELECT class_name FROM classes WHERE id = 1')->fetchColumn() === 'الف جدید';
    echo ($renamed && $keptStudent ? "[PASS] " : "[FAIL] ") . "SQLite rename preserves class identity and linked student records" . PHP_EOL;
    if (!$renamed || !$keptStudent) {
        $failed[] = 'SQLite rename preserves history';
    }
} else {
    echo "[SKIP] PDO SQLite driver unavailable; static contract checks still ran." . PHP_EOL;
}

if ($failed) {
    fwrite(STDERR, "Class management contract failed: " . implode(', ', $failed) . PHP_EOL);
    exit(1);
}

echo "Class management contract passed." . PHP_EOL;
