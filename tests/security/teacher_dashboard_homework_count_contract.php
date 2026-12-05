<?php
/**
 * The teacher dashboard must count active homework with either a future
 * deadline or no deadline, while excluding expired homework and inactive classes.
 */
function teacherDashboardHomeworkAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$root = dirname(__DIR__, 2);
$dashboard = file_get_contents($root . '/teacher/dashboard.php');
teacherDashboardHomeworkAssert($dashboard !== false, 'Teacher dashboard must be readable.');

$expectedCondition = 'AND (h.due_at IS NULL OR h.due_at >= ?)';
teacherDashboardHomeworkAssert(
    strpos($dashboard, $expectedCondition) !== false,
    'The dashboard homework count must include active homework with no deadline.'
);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE classes (id INTEGER PRIMARY KEY, is_active INTEGER NOT NULL, grade INTEGER NOT NULL)');
$pdo->exec('CREATE TABLE teacher_homework (id INTEGER PRIMARY KEY, teacher_id INTEGER NOT NULL, class_id INTEGER NOT NULL, is_active INTEGER NOT NULL, due_at TEXT DEFAULT NULL)');
$pdo->exec("INSERT INTO classes (id, is_active, grade) VALUES (1, 1, 7), (2, 0, 7), (3, 1, 10)");
$insert = $pdo->prepare('INSERT INTO teacher_homework (id, teacher_id, class_id, is_active, due_at) VALUES (?, ?, ?, ?, ?)');
$rows = [
    [1, 22, 1, 1, null],
    [2, 22, 1, 1, '2099-12-31 23:59:59'],
    [3, 22, 1, 1, '2000-01-01 00:00:00'],
    [4, 22, 1, 0, null],
    [5, 22, 2, 1, null],
    [6, 22, 3, 1, null],
    [7, 23, 1, 1, null],
];
foreach ($rows as $row) {
    $insert->execute($row);
}

$query = $pdo->prepare(
    'SELECT COUNT(*)
     FROM teacher_homework h
     INNER JOIN classes c ON c.id = h.class_id
         AND c.is_active = 1
         AND c.grade IN (7, 8, 9)
     WHERE h.teacher_id = ?
       AND h.is_active = 1
       AND (h.due_at IS NULL OR h.due_at >= ?)'
);
$query->execute([22, '2026-12-05 12:00:00']);
teacherDashboardHomeworkAssert(
    (int) $query->fetchColumn() === 2,
    'The dashboard count must include no-deadline and future homework only.'
);

echo "Teacher dashboard optional-deadline homework count contract passed." . PHP_EOL;
