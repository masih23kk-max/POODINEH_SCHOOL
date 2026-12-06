<?php
require_once __DIR__ . '/../../includes/message_access.php';
function directBehaviorAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT, full_name TEXT, role TEXT NOT NULL, is_active INTEGER NOT NULL)');
$pdo->exec('CREATE TABLE classes (id INTEGER PRIMARY KEY, is_active INTEGER NOT NULL)');
$pdo->exec('INSERT INTO classes (id,is_active) VALUES (10,1),(20,1),(30,0)');
$pdo->exec('CREATE TABLE students (id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL, class_id INTEGER NOT NULL)');
$pdo->exec('CREATE TABLE parents (id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL)');
$pdo->exec('CREATE TABLE student_parents (parent_id INTEGER NOT NULL, student_id INTEGER NOT NULL)');
$pdo->exec('CREATE TABLE teacher_assignments (teacher_id INTEGER NOT NULL, class_id INTEGER NOT NULL)');
$pdo->exec("INSERT INTO users (id,role,is_active) VALUES
 (1,'admin',1),(2,'teacher',1),(3,'student',1),(4,'student',1),
 (5,'parent',1),(6,'parent',1),(7,'teacher',1),(8,'admin',0),(9,'student',0),(10,'teacher',0),(11,'student',1),(12,'technical',1)");
$pdo->exec('INSERT INTO students (id,user_id,class_id) VALUES (31,3,10),(32,4,20),(33,9,10),(34,4,30),(35,11,30)');
$pdo->exec('INSERT INTO parents (id,user_id) VALUES (51,5),(52,6)');
$pdo->exec('INSERT INTO student_parents (parent_id,student_id) VALUES (51,31)');
$pdo->exec('INSERT INTO teacher_assignments (teacher_id,class_id) VALUES (2,10),(2,30)');
$cases = [
    [1, 4, true, 'Admin must be able to contact an active account.'],
    [1, 8, false, 'Inactive admin account must not be a valid recipient.'],
    [3, 2, true, 'Student may contact a teacher assigned to the student class.'],
    [3, 5, true, 'Student may contact the linked parent.'],
    [3, 7, false, 'Student must not contact an unrelated teacher.'],
    [3, 4, false, 'Student must not contact another student under the restrictive default policy.'],
    [3, 10, false, 'Student must not contact an inactive teacher.'],
    [3, 9, false, 'Student must not contact an inactive student account.'],
    [5, 3, true, 'Parent may contact the linked child.'],
    [5, 2, true, 'Parent may contact a teacher assigned to the child class.'],
    [5, 7, false, 'Parent must not contact an unrelated teacher.'],
    [2, 3, true, 'Teacher may contact a student in an assigned class.'],
    [2, 5, true, 'Teacher may contact a parent of a student in an assigned class.'],
    [2, 4, false, 'Teacher must not contact a student outside assigned classes.'],
    [2, 9, false, 'Teacher must not contact an inactive student.'],
    [2, 11, false, 'Teacher must not contact a student in an inactive class.'],
    [2, 7, false, 'Teacher-to-teacher direct messages are denied by the default policy.'],
    [2, 10, false, 'Inactive teacher account cannot be a sender.'],
    [3, 3, false, 'A user cannot start a direct conversation with themselves.']
];
foreach ($cases as $case) {
    directBehaviorAssert(
        poodinehMessageCanDirect($pdo, $case[0], $case[1]) === $case[2],
        $case[3]
    );
}

/* The batched recipient list must exactly match the existing per-recipient authorization policy. */
$recipientUsers = [1, 2, 3, 5, 6, 7, 8, 9, 10, 11, 12];
foreach ([1, 2, 3, 5, 6, 7, 12] as $senderId) {
    $expectedIds = [];
    foreach ($recipientUsers as $candidateId) {
        if (poodinehMessageCanDirect($pdo, $senderId, $candidateId)) {
            $expectedIds[] = $candidateId;
        }
    }
    $actualRows = poodinehMessageDirectRecipients($pdo, $senderId);
    $actualIds = array_map('intval', array_column($actualRows, 'id'));
    sort($expectedIds);
    sort($actualIds);
    directBehaviorAssert(
        $actualIds === $expectedIds,
        'Batched recipient list must match direct-message authorization for user ' . $senderId . '.'
    );
}

echo "Role-aware direct-message behavior passed." . PHP_EOL;
