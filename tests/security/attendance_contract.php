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
attendanceContractAssert(strpos($schema, 'CREATE TABLE IF NOT EXISTS attendance_records') !== false && strpos($migration, 'CREATE TABLE IF NOT EXISTS attendance_records') !== false, 'Attendance table must exist in the fresh schema and upgrade migration.');
attendanceContractAssert(strpos($dashboard, 'attendance.php') !== false, 'Teacher dashboard must link to attendance management.');
echo "Attendance access, validation and schema contract passed." . PHP_EOL;
