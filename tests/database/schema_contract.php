<?php
$schemaPath = __DIR__ . '/../../database/schema.sql';

if (!is_file($schemaPath)) {
    fwrite(STDERR, "Database schema file is missing.\n");
    exit(1);
}

$schema = file_get_contents($schemaPath);

if ($schema === false) {
    fwrite(STDERR, "Database schema file could not be read.\n");
    exit(1);
}

$contract = [
    'users' => ['username', 'password_hash', 'full_name', 'role', 'is_active', 'must_change_password'],
    'login_attempts' => ['attempt_key', 'attempted_at'],
    'classes' => ['grade', 'class_name', 'is_active'],
    'students' => ['user_id', 'class_id', 'student_number', 'birth_date', 'gender'],
    'student_grades' => ['student_id', 'subject_name', 'assessment_title', 'grade', 'max_grade', 'term', 'description'],
    'class_schedules' => ['class_id', 'teacher_id', 'weekday', 'start_time', 'end_time', 'subject_name', 'room'],
    'teacher_assignments' => ['teacher_id', 'class_id', 'subject_name'],
    'teacher_subjects' => ['teacher_id', 'subject_name'],
    'teacher_grades' => ['teacher_id', 'grade'],
    'password_history' => ['user_id', 'password_hash'],
    'teacher_homework' => ['teacher_id', 'class_id', 'subject_name', 'title', 'description', 'due_at', 'is_active'],
    'student_homework_submissions' => ['homework_id', 'student_id', 'answer_text', 'file_name', 'status', 'teacher_feedback', 'grade', 'submitted_at', 'updated_at'],
    'parents' => ['user_id', 'phone'],
    'student_parents' => ['parent_id', 'student_id', 'relationship'],
    'school_announcements' => ['author_id', 'title', 'body', 'audience_role', 'class_id', 'status', 'published_at'],
    'attendance_records' => ['student_id', 'class_id', 'teacher_id', 'attendance_date', 'status', 'note', 'created_at', 'updated_at'],
    'student_discipline_records' => ['student_id', 'class_id', 'teacher_id', 'title', 'description', 'severity', 'status', 'parent_visible', 'created_at', 'updated_at'],
    'teacher_assessments' => ['teacher_id', 'class_id', 'subject_name', 'title', 'kind', 'opens_at', 'closes_at', 'duration_minutes', 'attempt_limit', 'status'],
    'assessment_questions' => ['assessment_id', 'question_text', 'option_a', 'option_b', 'option_c', 'option_d', 'correct_option', 'points', 'sort_order'],
    'assessment_attempts' => ['assessment_id', 'student_id', 'attempt_no', 'started_at', 'submitted_at', 'score', 'status'],
    'assessment_attempt_answers' => ['attempt_id', 'question_id', 'selected_option', 'is_correct', 'awarded_points'],
    'school_conversations' => ['type', 'class_id', 'title', 'created_by', 'created_at', 'updated_at'],
    'conversation_members' => ['conversation_id', 'user_id', 'last_read_at', 'joined_at'],
    'school_messages' => ['conversation_id', 'sender_id', 'body', 'created_at', 'edited_at'],
    'school_notifications' => ['author_id', 'title', 'body', 'audience_role', 'class_id', 'status', 'expires_at', 'created_at'],
    'notification_reads' => ['notification_id', 'user_id', 'read_at']
];

$errors = [];

foreach ($contract as $table => $columns) {
    $tablePattern = '/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`?' . preg_quote($table, '/') . '`?\s*\((.*?)\)\s*ENGINE\s*=/is';

    if (!preg_match($tablePattern, $schema, $tableMatch)) {
        $errors[] = 'Missing table definition: ' . $table;
        continue;
    }

    $tableDefinition = $tableMatch[1];

    foreach ($columns as $column) {
        $columnPattern = '/^\s*`?' . preg_quote($column, '/') . '`?\s+/mi';

        if (!preg_match($columnPattern, $tableDefinition)) {
            $errors[] = 'Missing column ' . $table . '.' . $column;
        }
    }
}

if (!preg_match('/opens_at\\s+DATETIME\\s+DEFAULT\\s+NULL/i', $schema)
    || !preg_match('/closes_at\\s+DATETIME\\s+DEFAULT\\s+NULL/i', $schema)) {
    $errors[] = 'Assessment window columns must allow NULL for unrestricted quizzes.';
}


$retentionConstraints = [
    'fk_attendance_student' => '/CONSTRAINT\\s+fk_attendance_student\\s+FOREIGN KEY\\s*\\(student_id\\)\\s+REFERENCES\\s+students\\s*\\(id\\)\\s+ON DELETE RESTRICT/i',
    'fk_attendance_class' => '/CONSTRAINT\\s+fk_attendance_class\\s+FOREIGN KEY\\s*\\(class_id\\)\\s+REFERENCES\\s+classes\\s*\\(id\\)\\s+ON DELETE RESTRICT/i',
    'fk_attendance_teacher' => '/CONSTRAINT\\s+fk_attendance_teacher\\s+FOREIGN KEY\\s*\\(teacher_id\\)\\s+REFERENCES\\s+users\\s*\\(id\\)\\s+ON DELETE RESTRICT/i',
    'fk_discipline_student' => '/CONSTRAINT\\s+fk_discipline_student\\s+FOREIGN KEY\\s*\\(student_id\\)\\s+REFERENCES\\s+students\\s*\\(id\\)\\s+ON DELETE RESTRICT/i',
    'fk_discipline_class' => '/CONSTRAINT\\s+fk_discipline_class\\s+FOREIGN KEY\\s*\\(class_id\\)\\s+REFERENCES\\s+classes\\s*\\(id\\)\\s+ON DELETE RESTRICT/i',
    'fk_discipline_teacher' => '/CONSTRAINT\\s+fk_discipline_teacher\\s+FOREIGN KEY\\s*\\(teacher_id\\)\\s+REFERENCES\\s+users\\s*\\(id\\)\\s+ON DELETE RESTRICT/i'
];
foreach ($retentionConstraints as $constraint => $pattern) {
    if (!preg_match($pattern, $schema)) {
        $errors[] = 'Missing restrictive history-retention foreign key: ' . $constraint;
    }
}

$migrationPath = __DIR__ . '/../../database/migrations/2026_12_03_optional_quiz_window.sql';
$migration = is_file($migrationPath) ? file_get_contents($migrationPath) : false;
if (
    $migration === false ||
    strpos($migration, 'MODIFY COLUMN opens_at DATETIME NULL DEFAULT NULL') === false ||
    strpos($migration, 'MODIFY COLUMN closes_at DATETIME NULL DEFAULT NULL') === false
) {
    $errors[] = 'Existing-database migration must make both assessment window columns nullable.';
}

if ($errors) {
    fwrite(STDERR, implode("\n", $errors) . "\n");
    exit(1);
}

fwrite(STDOUT, "Database schema contract passed for " . count($contract) . " tables.\n");
