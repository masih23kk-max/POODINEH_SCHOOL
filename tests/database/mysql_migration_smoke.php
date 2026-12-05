<?php
/**
 * Exercise the full upgrade path against a fresh schema deliberately reverted
 * to the relevant legacy column and foreign-key rules.
 */
$dsn = 'mysql:host=127.0.0.1;port=3306;charset=utf8mb4';

try {
    $pdo = new PDO($dsn, 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $error) {
    fwrite(STDERR, "MySQL migration test service is not reachable.\n");
    exit(1);
}

$schemaPath = __DIR__ . '/../../database/schema.sql';
$schema = file_get_contents($schemaPath);
if ($schema === false) {
    fwrite(STDERR, "Unable to read database/schema.sql.\n");
    exit(1);
}

$schema = preg_replace('/^\\s*--.*$/m', '', $schema);
foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
    $pdo->exec($statement);
}
$pdo->exec('USE poodineh_school');

// Restore representative legacy CASCADE/SET NULL rules before running migrations.
$legacyStatements = [
    'ALTER TABLE student_grades DROP FOREIGN KEY fk_student_grades_student',
    'ALTER TABLE student_grades ADD CONSTRAINT fk_student_grades_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE student_homework_submissions DROP FOREIGN KEY fk_homework_submissions_student',
    'ALTER TABLE student_homework_submissions ADD CONSTRAINT fk_homework_submissions_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE assessment_attempts DROP FOREIGN KEY fk_assessment_attempt_student',
    'ALTER TABLE assessment_attempts ADD CONSTRAINT fk_assessment_attempt_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE school_conversations DROP FOREIGN KEY fk_conversation_creator',
    'ALTER TABLE school_conversations ADD CONSTRAINT fk_conversation_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE school_messages DROP FOREIGN KEY fk_school_message_sender',
    'ALTER TABLE school_messages ADD CONSTRAINT fk_school_message_sender FOREIGN KEY (sender_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE class_schedules DROP FOREIGN KEY fk_class_schedules_teacher',
    'ALTER TABLE class_schedules ADD CONSTRAINT fk_class_schedules_teacher FOREIGN KEY (teacher_id) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE',
    'ALTER TABLE teacher_homework DROP FOREIGN KEY fk_teacher_homework_teacher',
    'ALTER TABLE teacher_homework ADD CONSTRAINT fk_teacher_homework_teacher FOREIGN KEY (teacher_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE school_announcements DROP FOREIGN KEY fk_announcements_author',
    'ALTER TABLE school_announcements ADD CONSTRAINT fk_announcements_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE teacher_assessments DROP FOREIGN KEY fk_assessment_teacher',
    'ALTER TABLE teacher_assessments ADD CONSTRAINT fk_assessment_teacher FOREIGN KEY (teacher_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE school_notifications DROP FOREIGN KEY fk_school_notification_author',
    'ALTER TABLE school_notifications ADD CONSTRAINT fk_school_notification_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE teacher_assignments DROP FOREIGN KEY fk_teacher_assignments_teacher',
    'ALTER TABLE teacher_assignments ADD CONSTRAINT fk_teacher_assignments_teacher FOREIGN KEY (teacher_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE teacher_assignments DROP FOREIGN KEY fk_teacher_assignments_class',
    'ALTER TABLE teacher_assignments ADD CONSTRAINT fk_teacher_assignments_class FOREIGN KEY (class_id) REFERENCES classes (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE class_schedules DROP FOREIGN KEY fk_class_schedules_class',
    'ALTER TABLE class_schedules ADD CONSTRAINT fk_class_schedules_class FOREIGN KEY (class_id) REFERENCES classes (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE teacher_homework DROP FOREIGN KEY fk_teacher_homework_class',
    'ALTER TABLE teacher_homework ADD CONSTRAINT fk_teacher_homework_class FOREIGN KEY (class_id) REFERENCES classes (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE school_announcements DROP FOREIGN KEY fk_announcements_class',
    'ALTER TABLE school_announcements ADD CONSTRAINT fk_announcements_class FOREIGN KEY (class_id) REFERENCES classes (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE teacher_assessments DROP FOREIGN KEY fk_assessment_class',
    'ALTER TABLE teacher_assessments ADD CONSTRAINT fk_assessment_class FOREIGN KEY (class_id) REFERENCES classes (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE school_conversations DROP FOREIGN KEY fk_conversation_class',
    'ALTER TABLE school_conversations ADD CONSTRAINT fk_conversation_class FOREIGN KEY (class_id) REFERENCES classes (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE school_notifications DROP FOREIGN KEY fk_school_notification_class',
    'ALTER TABLE school_notifications ADD CONSTRAINT fk_school_notification_class FOREIGN KEY (class_id) REFERENCES classes (id) ON DELETE CASCADE ON UPDATE CASCADE',
    'ALTER TABLE teacher_homework MODIFY COLUMN title VARCHAR(150) NOT NULL, MODIFY COLUMN due_at DATETIME NOT NULL',
    'ALTER TABLE teacher_assessments MODIFY COLUMN opens_at DATETIME NOT NULL, MODIFY COLUMN closes_at DATETIME NOT NULL'
];

foreach ($legacyStatements as $statement) {
    $pdo->exec($statement);
}

$migrationFiles = glob(__DIR__ . '/../../database/migrations/*.sql');
sort($migrationFiles, SORT_STRING);
if (!$migrationFiles) {
    fwrite(STDERR, "No database migrations were found.\n");
    exit(1);
}

foreach ($migrationFiles as $migrationPath) {
    $migration = file_get_contents($migrationPath);
    if ($migration === false) {
        fwrite(STDERR, "Unable to read migration: " . basename($migrationPath) . "\n");
        exit(1);
    }
    $migration = preg_replace('/^\\s*--.*$/m', '', $migration);
    foreach (array_filter(array_map('trim', explode(';', $migration))) as $statement) {
        $pdo->exec($statement);
    }
}

$expectedConstraints = [
    'fk_student_grades_student',
    'fk_homework_submissions_student',
    'fk_assessment_attempt_student',
    'fk_conversation_creator',
    'fk_school_message_sender',
    'fk_class_schedules_teacher',
    'fk_teacher_homework_teacher',
    'fk_announcements_author',
    'fk_assessment_teacher',
    'fk_school_notification_author',
    'fk_class_schedules_class',
    'fk_teacher_homework_class',
    'fk_announcements_class',
    'fk_assessment_class',
    'fk_conversation_class',
    'fk_school_notification_class',
    'fk_teacher_assignments_teacher',
    'fk_teacher_assignments_class'
];

$constraintCheck = $pdo->prepare(
    "SELECT COUNT(*)
     FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE()
       AND DELETE_RULE = 'RESTRICT'
       AND CONSTRAINT_NAME IN (" . implode(',', array_fill(0, count($expectedConstraints), '?')) . ")"
);
$constraintCheck->execute($expectedConstraints);
if ((int) $constraintCheck->fetchColumn() !== count($expectedConstraints)) {
    fwrite(STDERR, "All 18 student, teacher and class history foreign keys must migrate to RESTRICT.\n");
    exit(1);
}

$nullableColumns = [
    'teacher_homework' => ['due_at'],
    'teacher_assessments' => ['opens_at', 'closes_at']
];
foreach ($nullableColumns as $table => $columns) {
    foreach ($columns as $column) {
        $columnCheck = $pdo->prepare(
            'SELECT IS_NULLABLE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $columnCheck->execute([$table, $column]);
        if ($columnCheck->fetchColumn() !== 'YES') {
            fwrite(STDERR, "Migration did not make " . $table . "." . $column . " nullable.\n");
            exit(1);
        }
    }
}

$homeworkTitleCheck = $pdo->prepare(
    "SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_homework' AND COLUMN_NAME = 'title'"
);
$homeworkTitleCheck->execute();
if ((int) $homeworkTitleCheck->fetchColumn() !== 200) {
    fwrite(STDERR, "Homework title column must allow 200 characters after migration.\n");
    exit(1);
}

fwrite(STDOUT, "MySQL migration smoke passed: " . count($migrationFiles) . " migrations and all history-retention/optional-column upgrades verified.\n");
