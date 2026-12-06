<?php
function attendanceContractAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}
$page = file_get_contents(__DIR__ . '/../../teacher/attendance.php');
$schema = file_get_contents(__DIR__ . '/../../database/schema.sql');
$migration = file_get_contents(__DIR__ . '/../../database/migrations/2026_12_04_attendance_records.sql');
$dashboard = file_get_contents(__DIR__ . '/../../teacher/dashboard.php');
attendanceContractAssert($page !== false && strpos($page, "require_once __DIR__ . '/../includes/auth.php'") !== false, 'Attendance page must use the shared teacher authentication guard.');
attendanceContractAssert(strpos($page, "['admin', 'teacher']") === false && strpos($page, '$requiredRole = \'teacher\'') !== false, 'Attendance page must be restricted to teachers.');
attendanceContractAssert(strpos($page, 'attendance_csrf') !== false && strpos($page, 'hash_equals') !== false, 'Attendance writes must validate CSRF tokens.');
attendanceContractAssert(strpos($page, 'teacher_assignments') !== false && strpos($page, 'ta.teacher_id = ?') !== false, 'Teachers may only select classes assigned to them.');
attendanceContractAssert(strpos($page, 'in_array($postedStatuses[$rosterId], $allowedStatuses, true)') !== false, 'Attendance status values must be allow-listed for every active student in the roster.');
attendanceContractAssert(strpos($page, 'beginTransaction') !== false && strpos($page, 'rollBack') !== false && strpos($page, 'commit') !== false, 'Attendance roster updates must be transactional.');
attendanceContractAssert(strpos($page, "getAttribute(PDO::ATTR_DRIVER_NAME)") !== false && strpos($page, "ON CONFLICT(student_id, attendance_date)") !== false, 'Attendance upsert must support the SQLite browser-test driver as well as MySQL.');
$adminPage = file_get_contents(__DIR__ . '/../../admin/attendance.php');
$adminDashboard = file_get_contents(__DIR__ . '/../../admin/dashboard.php');
attendanceContractAssert($adminPage !== false && strpos($adminPage, '$requiredRole = \'admin\'') !== false && strpos($adminPage, "includes/auth.php") !== false, 'Attendance report must require administrator authentication.');
attendanceContractAssert(strpos($adminPage, 'COUNT(*)') !== false && strpos($adminPage, 'teacher_name') !== false && strpos($adminPage, 'htmlspecialchars') !== false, 'Administrator attendance report must summarize records, identify teachers and escape output.');
attendanceContractAssert(strpos($adminDashboard, 'attendance.php') !== false, 'Administrator dashboard must link to attendance reporting.');
attendanceContractAssert(strpos($schema, 'CREATE TABLE IF NOT EXISTS attendance_records') !== false && strpos($migration, 'CREATE TABLE IF NOT EXISTS attendance_records') !== false, 'Attendance table must exist in the fresh schema and upgrade migration.');
attendanceContractAssert(strpos($migration, 'REFERENCES students (id) ON DELETE RESTRICT') !== false && strpos($migration, 'REFERENCES classes (id) ON DELETE RESTRICT') !== false && strpos($schema, 'CONSTRAINT fk_attendance_student FOREIGN KEY (student_id)') !== false && strpos($schema, 'REFERENCES students (id) ON DELETE RESTRICT') !== false && strpos($schema, 'CONSTRAINT fk_attendance_class FOREIGN KEY (class_id)') !== false && strpos($schema, 'REFERENCES classes (id) ON DELETE RESTRICT') !== false, 'Attendance history must be protected consistently in fresh installs and upgrades.');
attendanceContractAssert(strpos($dashboard, 'attendance.php') !== false, 'Teacher dashboard must link to attendance management.');
echo "Attendance access, validation and schema contract passed." . PHP_EOL;

$disciplineMigration = file_get_contents(__DIR__ . '/../../database/migrations/2026_12_04_student_discipline_records.sql');
$teacherDiscipline = file_get_contents(__DIR__ . '/../../teacher/discipline.php');
$adminDiscipline = file_get_contents(__DIR__ . '/../../admin/discipline.php');
$studentDiscipline = file_get_contents(__DIR__ . '/../../student/discipline.php');
$parentDiscipline = file_get_contents(__DIR__ . '/../../parent/discipline.php');
$studentDashboard = file_get_contents(__DIR__ . '/../../student/dashboard.php');
$parentDashboard = file_get_contents(__DIR__ . '/../../parent/dashboard.php');
$adminDashboard = file_get_contents(__DIR__ . '/../../admin/dashboard.php');
$teacherDashboard = file_get_contents(__DIR__ . '/../../teacher/dashboard.php');
attendanceContractAssert(strpos($schema, 'CREATE TABLE IF NOT EXISTS student_discipline_records') !== false && strpos($disciplineMigration, 'CREATE TABLE IF NOT EXISTS student_discipline_records') !== false, 'Discipline records must exist in the fresh schema and upgrade migration.');
attendanceContractAssert(strpos($disciplineMigration, 'REFERENCES students (id) ON DELETE RESTRICT') !== false && strpos($disciplineMigration, 'REFERENCES classes (id) ON DELETE RESTRICT') !== false, 'Discipline history must not be silently erased when a student or class is deleted.');
attendanceContractAssert(strpos($schema, 'CONSTRAINT fk_discipline_student FOREIGN KEY (student_id)') !== false && strpos($schema, 'REFERENCES students (id) ON DELETE RESTRICT') !== false && strpos($schema, 'CONSTRAINT fk_discipline_class FOREIGN KEY (class_id)') !== false && strpos($schema, 'REFERENCES classes (id) ON DELETE RESTRICT') !== false, 'Fresh-install schema must also protect discipline history from cascading student or class deletion.');
attendanceContractAssert(strpos($teacherDiscipline, "\$requiredRole = 'teacher'") !== false && strpos($teacherDiscipline, 'teacher_assignments') !== false && strpos($teacherDiscipline, 'hash_equals') !== false, 'Teacher discipline reporting must require teacher authentication, assigned-class scope and CSRF validation.');
attendanceContractAssert(strpos($teacherDiscipline, 'in_array($severity,array(\'notice\',\'warning\',\'serious\'),true)') !== false && strpos($teacherDiscipline, 'student_discipline_records') !== false, 'Teacher discipline severity must be allow-listed and reports stored in the discipline table.');
attendanceContractAssert(strpos($adminDiscipline, "\$requiredRole='admin'") !== false && strpos($adminDiscipline, 'hash_equals') !== false && strpos($adminDiscipline, 'in_array($status,$allowed,true)') !== false, 'Only administrators may update allow-listed discipline review statuses with CSRF validation.');
attendanceContractAssert(strpos($studentDiscipline, 's.user_id=?') !== false && strpos($studentDiscipline, 'd.student_id=?') !== false, 'Student discipline history must be scoped to the authenticated student.');
attendanceContractAssert(strpos($parentDiscipline, 'sp.parent_id=?') !== false && strpos($parentDiscipline, 'd.parent_visible=1') !== false, 'Parent discipline history must verify parent-child linkage and parent visibility.');
$studentAction = file_get_contents(__DIR__ . '/../../admin/student_action.php');
$studentAdminPage = file_get_contents(__DIR__ . '/../../admin/students.php');
$protectedStudentTables = array(
    'attendance_records', 'student_discipline_records', 'student_grades',
    'student_homework_submissions', 'assessment_attempts',
    'school_messages', 'school_conversations'
);
foreach ($protectedStudentTables as $protectedTable) {
    attendanceContractAssert(
        strpos($studentAction, "'" . $protectedTable . "'") !== false,
        'Permanent student deletion must check and preserve ' . $protectedTable . '.'
    );
}
$studentHistoryCheck = strpos($studentAction, '$protectedStudentHistory = [');
$studentCleanup = strpos($studentAction, '$schemaStmt = $pdo->query');
attendanceContractAssert($studentHistoryCheck !== false && $studentCleanup !== false && $studentHistoryCheck < $studentCleanup, 'Student history must be checked before generic related-record cleanup.');
attendanceContractAssert(strpos($studentAction, '$protectedStudentHistory = [') !== false && strpos($studentAction, 'status=history_protected') !== false, 'Permanent student deletion must detect protected academic and communication history before cleanup.');
$receivedMessageGuard = strpos($studentAction, '$receivedMessageHistory = $pdo->prepare(');
$studentCleanupPosition = strpos($studentAction, '$schemaStmt = $pdo->query');
attendanceContractAssert(
    $receivedMessageGuard !== false &&
    $studentCleanupPosition !== false &&
    $receivedMessageGuard < $studentCleanupPosition &&
    strpos($studentAction, 'FROM conversation_members cm') !== false &&
    strpos($studentAction, 'INNER JOIN school_messages sm') !== false &&
    strpos($studentAction, 'WHERE cm.user_id = ?') !== false,
    'Permanent student deletion must preserve conversations containing received messages, not only messages authored by the student.'
);

$conversationPdo = new PDO('sqlite::memory:');
$conversationPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$conversationPdo->exec('CREATE TABLE conversation_members (conversation_id INTEGER NOT NULL, user_id INTEGER NOT NULL)');
$conversationPdo->exec('CREATE TABLE school_messages (id INTEGER PRIMARY KEY, conversation_id INTEGER NOT NULL, sender_id INTEGER NOT NULL)');
$conversationPdo->exec('INSERT INTO conversation_members (conversation_id, user_id) VALUES (100, 10), (200, 20), (300, 30), (400, 12)');
$conversationPdo->exec('INSERT INTO school_messages (conversation_id, sender_id) VALUES (100, 99), (300, 30), (400, 99)');
$receivedCheck = $conversationPdo->prepare(
    'SELECT 1 FROM conversation_members cm
     INNER JOIN school_messages sm ON sm.conversation_id = cm.conversation_id
     WHERE cm.user_id = ? LIMIT 1'
);
$receivedCheck->execute([10]);
attendanceContractAssert((bool) $receivedCheck->fetchColumn(), 'A student who only received messages must retain their conversation history.');
$receivedCheck->execute([20]);
attendanceContractAssert($receivedCheck->fetchColumn() === false, 'A conversation without messages must not block permanent deletion.');
$receivedCheck->execute([40]);
attendanceContractAssert($receivedCheck->fetchColumn() === false, 'A non-member must not be treated as having conversation history.');

attendanceContractAssert(strpos($studentAction, 'array_keys($protectedStudentHistory)') !== false && strpos($studentAction, 'in_array($table, $protectedHistoryTables, true)') !== false, 'Generic related-record cleanup must never delete protected student history.');
attendanceContractAssert(strpos($studentAdminPage, "'history_protected' =>") !== false && strpos($studentAdminPage, 'نمره‌ها، تکالیف، آزمون‌ها و پیام‌ها') !== false, 'Student deletion must explain that accounts with academic or communication history should be deactivated instead.');
$studentHistoryMigration = file_get_contents(__DIR__ . '/../../database/migrations/2026_12_04_protect_student_academic_history.sql');
$studentHistoryConstraints = array(
    'fk_student_grades_student', 'fk_homework_submissions_student',
    'fk_assessment_attempt_student', 'fk_conversation_creator',
    'fk_school_message_sender'
);
foreach ($studentHistoryConstraints as $constraintName) {
    attendanceContractAssert(
        strpos($studentHistoryMigration, $constraintName) !== false,
        'Existing-database migration must protect ' . $constraintName . '.'
    );
}
attendanceContractAssert(
    substr_count($studentHistoryMigration, 'ON DELETE RESTRICT') === count($studentHistoryConstraints),
    'Existing-database migration must convert every protected student-history foreign key to RESTRICT.'
);
$teacherHistoryMigration = file_get_contents(__DIR__ . '/../../database/migrations/2026_12_04_protect_teacher_authored_history.sql');
$teacherHistoryConstraints = array(
    'fk_class_schedules_teacher', 'fk_teacher_homework_teacher',
    'fk_announcements_author', 'fk_assessment_teacher',
    'fk_school_notification_author'
);
foreach ($teacherHistoryConstraints as $constraintName) {
    attendanceContractAssert(
        strpos($teacherHistoryMigration, $constraintName) !== false,
        'Existing-database migration must protect ' . $constraintName . '.'
    );
}
attendanceContractAssert(
    substr_count($teacherHistoryMigration, 'ON DELETE RESTRICT') === count($teacherHistoryConstraints),
    'Teacher history migration must convert every remaining teacher-authored foreign key to RESTRICT.'
);
$classHistoryMigration = file_get_contents(__DIR__ . '/../../database/migrations/2026_12_04_protect_class_linked_history.sql');
$classHistoryConstraints = array(
    'fk_class_schedules_class', 'fk_teacher_homework_class',
    'fk_announcements_class', 'fk_assessment_class',
    'fk_conversation_class', 'fk_school_notification_class'
);
foreach ($classHistoryConstraints as $constraintName) {
    attendanceContractAssert(
        strpos($classHistoryMigration, $constraintName) !== false,
        'Existing-database migration must protect class-linked history in ' . $constraintName . '.'
    );
}
attendanceContractAssert(
    substr_count($classHistoryMigration, 'ON DELETE RESTRICT') === count($classHistoryConstraints),
    'Class-linked school history migration must convert all six foreign keys to RESTRICT.'
);
foreach ($classHistoryConstraints as $constraintName) {
    $constraintPosition = strpos($schema, 'CONSTRAINT ' . $constraintName);
    attendanceContractAssert(
        $constraintPosition !== false &&
        strpos(substr($schema, $constraintPosition, 220), 'ON DELETE RESTRICT') !== false,
        'Fresh-install schema must define ON DELETE RESTRICT for ' . $constraintName . '.'
    );
}
$teacherAdminPage = file_get_contents(__DIR__ . '/../../admin/teachers.php');
$teacherHistoryCheck = strpos($teacherAdminPage, '$protectedTeacherHistory = array(');
$teacherCleanup = strpos($teacherAdminPage, '$tables = array(', $teacherHistoryCheck === false ? 0 : $teacherHistoryCheck);
attendanceContractAssert($teacherHistoryCheck !== false && $teacherCleanup !== false && $teacherHistoryCheck < $teacherCleanup, 'Teacher history must be checked before deleting assignments or the user account.');
foreach (array('teacher_homework', 'school_announcements', 'teacher_assessments', 'school_conversations', 'school_messages', 'school_notifications', 'class_schedules', 'attendance_records', 'student_discipline_records') as $protectedTable) {
    attendanceContractAssert(strpos($teacherAdminPage, "'" . $protectedTable . "'") !== false, 'Teacher deletion must preserve linked history in ' . $protectedTable . '.');
}
attendanceContractAssert(strpos($teacherAdminPage, 'Teacher has linked school history; permanent deletion was blocked.') !== false, 'Teacher deletion must stop rather than cascade-delete school history.');
attendanceContractAssert(strpos($teacherAdminPage, "UPDATE users SET is_active = 0 WHERE id = ? AND role = 'teacher'") !== false, 'Teacher accounts blocked by history retention must actually be deactivated.');
$teacherReceivedGuard = strpos($teacherAdminPage, '$receivedTeacherMessageHistory = $pdo->prepare(');
$teacherCleanupPosition = strpos($teacherAdminPage, '$tables = array(', $teacherReceivedGuard === false ? 0 : $teacherReceivedGuard);
attendanceContractAssert(
    $teacherReceivedGuard !== false &&
    $teacherCleanupPosition !== false &&
    $teacherReceivedGuard < $teacherCleanupPosition &&
    strpos($teacherAdminPage, 'FROM conversation_members cm') !== false &&
    strpos($teacherAdminPage, 'INNER JOIN school_messages sm') !== false &&
    strpos($teacherAdminPage, 'WHERE cm.user_id = ?') !== false,
    'Permanent teacher deletion must preserve conversations containing received messages.'
);
$receivedCheck->execute([12]);
attendanceContractAssert((bool) $receivedCheck->fetchColumn(), 'A teacher who only received messages must retain their conversation history.');

attendanceContractAssert(strpos($studentDashboard, 'discipline.php') !== false && strpos($parentDashboard, 'discipline.php?student_id=') !== false && strpos($adminDashboard, 'discipline.php') !== false && strpos($teacherDashboard, 'discipline.php') !== false, 'Student and parent dashboards must link to their discipline history.');
