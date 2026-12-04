<?php
$dsn = 'mysql:host=127.0.0.1;port=3306;charset=utf8mb4';

try {
    $pdo = new PDO($dsn, 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $error) {
    fwrite(STDERR, "MySQL test service is not reachable.\n");
    exit(1);
}

$schemaPath = __DIR__ . '/../../database/schema.sql';
$schema = file_get_contents($schemaPath);

if ($schema === false) {
    fwrite(STDERR, "Unable to read database/schema.sql.\n");
    exit(1);
}

// Remove whole-line SQL comments before splitting the schema into statements.
$schema = preg_replace('/^\s*--.*$/m', '', $schema);
$statements = array_filter(array_map('trim', explode(';', $schema)));

foreach ($statements as $statement) {
    $pdo->exec($statement);
}

$pdo->exec('USE poodineh_school');

$migrationPath = __DIR__ . '/../../database/migrations/2026_12_03_optional_quiz_window.sql';
$migrationSql = file_get_contents($migrationPath);
if ($migrationSql === false) {
    fwrite(STDERR, "Optional quiz-window migration is missing.\n");
    exit(1);
}
$migrationSql = preg_replace('/^\\s*--.*$/m', '', $migrationSql);
foreach (array_filter(array_map('trim', explode(';', $migrationSql))) as $statement) {
    $pdo->exec($statement);
}

$studentHistoryMigrationPath = __DIR__ . '/../../database/migrations/2026_12_04_protect_student_academic_history.sql';
$studentHistoryMigrationSql = file_get_contents($studentHistoryMigrationPath);
if ($studentHistoryMigrationSql === false) {
    fwrite(STDERR, "Student history-retention migration is missing.\n");
    exit(1);
}
$studentHistoryMigrationSql = preg_replace('/^\\s*--.*$/m', '', $studentHistoryMigrationSql);
foreach (array_filter(array_map('trim', explode(';', $studentHistoryMigrationSql))) as $statement) {
    $pdo->exec($statement);
}

$teacherHistoryMigrationPath = __DIR__ . '/../../database/migrations/2026_12_04_protect_teacher_authored_history.sql';
$teacherHistoryMigrationSql = file_get_contents($teacherHistoryMigrationPath);
if ($teacherHistoryMigrationSql === false) {
    fwrite(STDERR, "Teacher history-retention migration is missing.\n");
    exit(1);
}
$teacherHistoryMigrationSql = preg_replace('/^\\s*--.*$/m', '', $teacherHistoryMigrationSql);
foreach (array_filter(array_map('trim', explode(';', $teacherHistoryMigrationSql))) as $statement) {
    $pdo->exec($statement);
}

$expectedTables = [
    'users', 'login_attempts', 'classes', 'students', 'student_grades', 'class_schedules',
    'teacher_assignments', 'teacher_subjects', 'teacher_grades', 'password_history',
    'teacher_homework', 'student_homework_submissions', 'parents', 'student_parents',
    'school_announcements', 'attendance_records', 'student_discipline_records', 'teacher_assessments', 'assessment_questions', 'assessment_attempts', 'assessment_attempt_answers', 'school_conversations', 'conversation_members', 'school_messages', 'school_notifications', 'notification_reads'
];

$tableCheck = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.tables
     WHERE table_schema = ? AND table_type = ? AND table_name IN (' .
     implode(',', array_fill(0, count($expectedTables), '?')) . ')'
);
$tableCheck->execute(array_merge(['poodineh_school', 'BASE TABLE'], $expectedTables));

if ((int) $tableCheck->fetchColumn() !== count($expectedTables)) {
    fwrite(STDERR, "Not all expected Poodineh tables were created.\n");
    exit(1);
}

$windowColumns = $pdo->prepare(
    "SELECT COUNT(*)
     FROM information_schema.columns
     WHERE table_schema = ?
       AND table_name = 'teacher_assessments'
       AND column_name IN ('opens_at', 'closes_at')
       AND is_nullable = 'YES'"
);
$windowColumns->execute(['poodineh_school']);
if ((int) $windowColumns->fetchColumn() !== 2) {
    fwrite(STDERR, "Assessment window columns must allow NULL for unrestricted quizzes.\n");
    exit(1);
}

$userInsert = $pdo->prepare(
    'INSERT INTO users (username, password_hash, full_name, role, is_active, must_change_password)
     VALUES (?, ?, ?, ?, 1, 0)'
);
$userInsert->execute(['ci_mysql_admin', password_hash('AdminPass123!', PASSWORD_DEFAULT), 'CI مدیر', 'admin']);
$adminId = (int) $pdo->lastInsertId();
$userInsert->execute(['ci_mysql_teacher', password_hash('TeacherPass123!', PASSWORD_DEFAULT), 'CI معلم', 'teacher']);
$teacherId = (int) $pdo->lastInsertId();
$userInsert->execute(['ci_mysql_student', password_hash('StudentPass123!', PASSWORD_DEFAULT), 'CI دانش‌آموز', 'student']);
$studentUserId = (int) $pdo->lastInsertId();
$userInsert->execute(['ci_mysql_parent', password_hash('ParentPass123!', PASSWORD_DEFAULT), 'CI والد', 'parent']);
$parentUserId = (int) $pdo->lastInsertId();

$classInsert = $pdo->prepare('INSERT INTO classes (grade, class_name, is_active) VALUES (?, ?, 1)');
$classInsert->execute([7, 'MYSQL-7A']);
$classId = (int) $pdo->lastInsertId();
$classInsert->execute([8, 'MYSQL-8A']);
$otherClassId = (int) $pdo->lastInsertId();
$optionalQuiz = $pdo->prepare(
    'INSERT INTO teacher_assessments
        (teacher_id, class_id, subject_name, title, description, kind, opens_at, closes_at, duration_minutes, attempt_limit, status)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$optionalQuiz->execute([$teacherId, $classId, 'ریاضی', 'MYSQL unrestricted quiz', null, 'quiz', null, null, 20, 3, 'published']);
$assessmentId = (int) $pdo->lastInsertId();

$studentInsert = $pdo->prepare(
    'INSERT INTO students (user_id, class_id, student_number, birth_date, gender)
     VALUES (?, ?, ?, ?, ?)'
);
$studentInsert->execute([$studentUserId, $classId, 'MYSQL-001', '2013-01-01', 'unknown']);
$studentId = (int) $pdo->lastInsertId();

$pdo->prepare(
    'INSERT INTO student_grades (student_id, subject_name, assessment_title, grade, max_grade, term, description)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
)->execute([$studentId, 'ریاضی', 'آزمون CI', 18.5, 20, 'نوبت اول', 'Schema smoke']);

$pdo->prepare(
    'INSERT INTO teacher_assignments (teacher_id, class_id, subject_name) VALUES (?, ?, ?)'
)->execute([$teacherId, $classId, 'ریاضی']);
$pdo->prepare(
    'INSERT INTO teacher_assignments (teacher_id, class_id, subject_name) VALUES (?, ?, ?)'
)->execute([$teacherId, $otherClassId, 'علوم']);
$pdo->prepare(
    'INSERT INTO teacher_subjects (teacher_id, subject_name) VALUES (?, ?)'
)->execute([$teacherId, 'ریاضی']);
$pdo->prepare(
    'INSERT INTO teacher_grades (teacher_id, grade) VALUES (?, ?)'
)->execute([$teacherId, 7]);
$pdo->prepare(
    'INSERT INTO class_schedules (class_id, teacher_id, weekday, start_time, end_time, subject_name, room)
     VALUES (?, NULL, ?, ?, ?, ?, ?)'
)->execute([$classId, 1, '08:00:00', '08:45:00', 'ریاضی', 'کلاس ۷']);
$pdo->prepare(
    'INSERT INTO password_history (user_id, password_hash) VALUES (?, ?)'
)->execute([$studentUserId, password_hash('PreviousPass123!', PASSWORD_DEFAULT)]);

$pdo->prepare(
    'INSERT INTO teacher_homework (teacher_id, class_id, subject_name, title, description, due_at, is_active)
     VALUES (?, ?, ?, ?, ?, ?, 1)'
)->execute([$teacherId, $classId, 'ریاضی', 'تکلیف CI', 'توضیح', '2030-01-01 10:00:00']);
$homeworkId = (int) $pdo->lastInsertId();

$pdo->prepare(
    'INSERT INTO student_homework_submissions (homework_id, student_id, answer_text, file_name, status)
     VALUES (?, ?, ?, ?, ?)'
)->execute([$homeworkId, $studentId, 'پاسخ', null, 'submitted']);

$pdo->prepare(
    'INSERT INTO assessment_attempts (assessment_id, student_id, attempt_no, started_at, status)
     VALUES (?, ?, ?, NOW(), ?)'
)->execute([$assessmentId, $studentId, 1, 'submitted']);

$pdo->prepare(
    'INSERT INTO school_conversations (type, class_id, title, created_by)
     VALUES (?, ?, ?, ?)'
)->execute(['direct', $classId, 'CI student retention', $studentUserId]);
$conversationId = (int) $pdo->lastInsertId();

$pdo->prepare(
    'INSERT INTO school_messages (conversation_id, sender_id, body)
     VALUES (?, ?, ?)'
)->execute([$conversationId, $studentUserId, 'CI message retention']);


$pdo->prepare('INSERT INTO parents (user_id, phone) VALUES (?, ?)')->execute([$parentUserId, '09120000000']);
$parentId = (int) $pdo->lastInsertId();
$pdo->prepare(
    'INSERT INTO student_parents (parent_id, student_id, relationship) VALUES (?, ?, ?)'
)->execute([$parentId, $studentId, 'parent']);

$pdo->prepare(
    'INSERT INTO school_announcements (author_id, title, body, audience_role, class_id, status, published_at)
     VALUES (?, ?, ?, ?, ?, ?, NOW())'
)->execute([$adminId, 'CI اطلاعیه', 'متن', 'all', $classId, 'published']);
$pdo->prepare(
    'INSERT INTO school_announcements (author_id, title, body, audience_role, class_id, status)
     VALUES (?, ?, ?, ?, ?, ?)'
)->execute([$adminId, 'CI class-bound', 'متن', 'all', $otherClassId, 'published']);

$attendanceInsert = $pdo->prepare(
    'INSERT INTO attendance_records (student_id, class_id, teacher_id, attendance_date, status, note)
     VALUES (?, ?, ?, ?, ?, ?)'
);
$attendanceInsert->execute([$studentId, $classId, $teacherId, '2026-12-04', 'present', null]);

$disciplineInsert = $pdo->prepare(
    'INSERT INTO student_discipline_records (student_id, class_id, teacher_id, title, description, severity, status, parent_visible)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);
$disciplineInsert->execute([$studentId, $classId, $teacherId, 'CI discipline record', 'Retention check', 'notice', 'pending', 1]);

$pdo->prepare(
    'INSERT INTO class_schedules (class_id, teacher_id, weekday, start_time, end_time, subject_name, room)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
)->execute([$classId, $teacherId, 2, '09:00:00', '09:45:00', 'علوم', 'اتاق ۲']);

$pdo->prepare(
    'INSERT INTO school_announcements (author_id, title, body, audience_role, class_id, status, published_at)
     VALUES (?, ?, ?, ?, ?, ?, NOW())'
)->execute([$teacherId, 'CI teacher announcement', 'Teacher history retention', 'student', $classId, 'published']);

$pdo->prepare(
    'INSERT INTO school_notifications (author_id, title, body, audience_role, class_id, status)
     VALUES (?, ?, ?, ?, ?, ?)'
)->execute([$teacherId, 'CI teacher notification', 'Teacher history retention', 'student', $classId, 'published']);

$pdo->prepare(
    'INSERT INTO school_conversations (type, class_id, title, created_by)
     VALUES (?, ?, ?, ?)'
)->execute(['direct', $classId, 'CI teacher conversation', $teacherId]);
$teacherConversationId = (int) $pdo->lastInsertId();

$pdo->prepare(
    'INSERT INTO school_messages (conversation_id, sender_id, body)
     VALUES (?, ?, ?)'
)->execute([$teacherConversationId, $teacherId, 'CI teacher message']);

$expectedRestrictConstraints = [
    'fk_attendance_student', 'fk_attendance_class', 'fk_attendance_teacher',
    'fk_discipline_student', 'fk_discipline_class', 'fk_discipline_teacher',
    'fk_student_grades_student', 'fk_homework_submissions_student',
    'fk_assessment_attempt_student', 'fk_conversation_creator',
    'fk_school_message_sender', 'fk_class_schedules_teacher',
    'fk_teacher_homework_teacher', 'fk_announcements_author',
    'fk_assessment_teacher', 'fk_school_notification_author',
    'fk_class_schedules_class', 'fk_teacher_homework_class',
    'fk_announcements_class', 'fk_assessment_class',
    'fk_conversation_class', 'fk_school_notification_class',
    'fk_teacher_assignments_teacher', 'fk_teacher_assignments_class'
];
$restrictCheck = $pdo->prepare(
    'SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = ? AND DELETE_RULE = ? AND CONSTRAINT_NAME IN (' .
     implode(',', array_fill(0, count($expectedRestrictConstraints), '?')) . ')'
);
$restrictCheck->execute(array_merge(['poodineh_school', 'RESTRICT'], $expectedRestrictConstraints));
if (count($restrictCheck->fetchAll(PDO::FETCH_COLUMN)) !== count($expectedRestrictConstraints)) {
    fwrite(STDERR, "Attendance, discipline, academic and communication history foreign keys must use ON DELETE RESTRICT.\n");
    exit(1);
}

$studentDeleteRestricted = false;
try {
    $pdo->prepare('DELETE FROM students WHERE id = ?')->execute([$studentId]);
} catch (PDOException $error) {
    $studentDeleteRestricted = true;
}
if (!$studentDeleteRestricted) {
    fwrite(STDERR, "Attendance, discipline and academic records must prevent silent student-history deletion.\n");
    exit(1);
}

$pdo->prepare('DELETE FROM attendance_records WHERE student_id = ?')->execute([$studentId]);
$pdo->prepare('DELETE FROM student_discipline_records WHERE student_id = ?')->execute([$studentId]);

// Restore teacher-attributed records after the student cascade check so teacher retention is tested independently.
$attendanceInsert->execute([$studentId, $classId, $teacherId, '2026-12-04', 'present', 'Teacher history retention']);
$disciplineInsert->execute([$studentId, $classId, $teacherId, 'CI teacher history record', 'Teacher history retention', 'notice', 'pending', 1]);

$invalidForeignKeyRejected = false;
try {
    $pdo->prepare(
        'INSERT INTO student_homework_submissions (homework_id, student_id, answer_text, status)
         VALUES (?, ?, ?, ?)'
    )->execute([999999, $studentId, 'invalid', 'submitted']);
} catch (PDOException $error) {
    $invalidForeignKeyRejected = true;
}

if (!$invalidForeignKeyRejected) {
    fwrite(STDERR, "Foreign-key constraint did not reject an invalid homework reference.\n");
    exit(1);
}

$classDeleteRestricted = false;
try {
    $pdo->prepare('DELETE FROM classes WHERE id = ?')->execute([$otherClassId]);
} catch (PDOException $error) {
    $classDeleteRestricted = true;
}
if (!$classDeleteRestricted) {
    fwrite(STDERR, "Class-linked school history must prevent permanent class deletion.\n");
    exit(1);
}

$announcementCheck = $pdo->prepare('SELECT COUNT(*) FROM school_announcements WHERE title = ?');
$announcementCheck->execute(['CI class-bound']);
$classCheck = $pdo->prepare('SELECT COUNT(*) FROM classes WHERE id = ?');
$classCheck->execute([$otherClassId]);

if ((int) $announcementCheck->fetchColumn() !== 1 || (int) $classCheck->fetchColumn() !== 1) {
    fwrite(STDERR, "A blocked class deletion must preserve both the class and its announcement.\n");
    exit(1);
}

$pdo->prepare('DELETE FROM school_announcements WHERE class_id = ?')->execute([$otherClassId]);

$assignmentClassDeleteRestricted = false;
try {
    $pdo->prepare('DELETE FROM classes WHERE id = ?')->execute([$otherClassId]);
} catch (PDOException $error) {
    $assignmentClassDeleteRestricted = true;
}
$assignmentClassCheck = $pdo->prepare('SELECT COUNT(*) FROM teacher_assignments WHERE class_id = ?');
$assignmentClassCheck->execute([$otherClassId]);
if (!$assignmentClassDeleteRestricted || (int) $assignmentClassCheck->fetchColumn() !== 1) {
    fwrite(STDERR, "A blocked class deletion must preserve its teacher assignment records.\\n");
    exit(1);
}
$pdo->prepare('DELETE FROM teacher_assignments WHERE class_id = ?')->execute([$otherClassId]);
$pdo->prepare('DELETE FROM classes WHERE id = ?')->execute([$otherClassId]);

$academicDeleteRestricted = false;
try {
    $pdo->prepare('DELETE FROM students WHERE id = ?')->execute([$studentId]);
} catch (PDOException $error) {
    $academicDeleteRestricted = true;
}
if (!$academicDeleteRestricted) {
    fwrite(STDERR, "Academic records must prevent permanent student deletion.\n");
    exit(1);
}

$userDeleteRestricted = false;
try {
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$studentUserId]);
} catch (PDOException $error) {
    $userDeleteRestricted = true;
}
if (!$userDeleteRestricted) {
    fwrite(STDERR, "Student-authored conversations and messages must prevent permanent account deletion.\n");
    exit(1);
}

$studentStillExists = $pdo->prepare('SELECT COUNT(*) FROM students WHERE id = ?');
$studentStillExists->execute([$studentId]);
if ((int) $studentStillExists->fetchColumn() !== 1) {
    fwrite(STDERR, "Student record must remain after a protected deletion attempt.\n");
    exit(1);
}

foreach ([
    'student_grades' => ['student_id', $studentId],
    'student_homework_submissions' => ['student_id', $studentId],
    'assessment_attempts' => ['student_id', $studentId],
    'school_conversations' => ['created_by', $studentUserId],
    'school_messages' => ['sender_id', $studentUserId]
] as $table => $reference) {
    $check = $pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $reference[0] . ' = ?');
    $check->execute([$reference[1]]);

    if ((int) $check->fetchColumn() < 1) {
        fwrite(STDERR, "Protected student history disappeared from " . $table . ".\n");
        exit(1);
    }
}

$teacherDeleteRestricted = false;
try {
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$teacherId]);
} catch (PDOException $error) {
    $teacherDeleteRestricted = true;
}
if (!$teacherDeleteRestricted) {
    fwrite(STDERR, "Teacher-authored school history must prevent permanent account deletion.\n");
    exit(1);
}

$teacherStillExists = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id = ? AND role = ?');
$teacherStillExists->execute([$teacherId, 'teacher']);
if ((int) $teacherStillExists->fetchColumn() !== 1) {
    fwrite(STDERR, "Teacher account must remain after a protected deletion attempt.\n");
    exit(1);
}

foreach ([
    'teacher_homework' => 'teacher_id',
    'school_announcements' => 'author_id',
    'teacher_assessments' => 'teacher_id',
    'school_conversations' => 'created_by',
    'school_messages' => 'sender_id',
    'school_notifications' => 'author_id',
    'class_schedules' => 'teacher_id',
    'attendance_records' => 'teacher_id',
    'student_discipline_records' => 'teacher_id',
    'teacher_assignments' => 'teacher_id'
] as $table => $column) {
    $check = $pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $column . ' = ?');
    $check->execute([$teacherId]);
    if ((int) $check->fetchColumn() < 1) {
        fwrite(STDERR, "Protected teacher history disappeared from " . $table . ".\n");
        exit(1);
    }
}

fwrite(STDOUT, "MySQL schema smoke passed: " . count($expectedTables) . " tables, student and teacher history retention, relations, and delete rules verified.\n");
