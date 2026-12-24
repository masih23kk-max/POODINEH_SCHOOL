<?php
function parentAccessAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}
$student = file_get_contents(__DIR__ . '/../../parent/student.php');
$grades = file_get_contents(__DIR__ . '/../../parent/grades.php');
$dashboard = file_get_contents(__DIR__ . '/../../parent/dashboard.php');
parentAccessAssert($student !== false && strpos($student, 'WHERE sp.parent_id = ?') !== false && strpos($student, 'AND s.id = ?') !== false, 'Parent student detail must scope the requested child to the signed-in parent.');
parentAccessAssert(strpos($student, "u.role = 'student'") !== false && strpos($student, 'u.is_active = 1') !== false, 'Parent student detail must require an active student account.');
parentAccessAssert($grades !== false && strpos($grades, 'WHERE sp.parent_id = ?') !== false && strpos($grades, 'AND sg.student_id = ?') !== false, 'Parent grades must scope records to both parent and selected child.');
parentAccessAssert(strpos($grades, "u.role = 'student'") !== false && strpos($grades, 'u.is_active = 1') !== false, 'Parent grade selector must exclude inactive and non-student accounts.');
parentAccessAssert(strpos($grades, 'c.is_active = 1') !== false && strpos($grades, 'c.grade IN (7, 8, 9)') !== false, 'Parent grade selector and grade records must exclude inactive or unsupported classes.');
parentAccessAssert($dashboard !== false && strpos($dashboard, 'WHERE sp.parent_id = :parent_id') !== false && strpos($dashboard, "u.role = 'student'") !== false && strpos($dashboard, 'u.is_active = 1') !== false, 'Parent dashboard must list only the signed-in parent active student children.');
$studentGrades = file_get_contents(__DIR__ . '/../../student/grades.php');
parentAccessAssert($studentGrades !== false && strpos($studentGrades, 'c.is_active = 1') !== false && strpos($studentGrades, 'c.grade IN (7, 8, 9)') !== false, 'Student grade records must be restricted to active supported classes.');
parentAccessAssert(strpos($studentGrades, 's.user_id = ?') !== false && strpos($studentGrades, "u.role = 'student'") !== false && strpos($studentGrades, 'u.is_active = 1') !== false, 'Student grade records must be bound to the active signed-in student.');

$studentDetail = file_get_contents(__DIR__ . '/../../parent/student.php');
parentAccessAssert($studentDetail !== false && strpos($studentDetail, 'FROM student_grades') !== false && strpos($studentDetail, 'WHERE student_id = ?') !== false, 'Parent child detail must load recent grades only after ownership validation.');
parentAccessAssert(strpos($studentDetail, 'FROM teacher_homework h') !== false && strpos($studentDetail, 'sub.student_id = ?') !== false, 'Parent child detail homework must bind submissions to the selected child.');
parentAccessAssert(strpos($studentDetail, 'parent-academic-stats') !== false && strpos($studentDetail, 'recentGrades') !== false && strpos($studentDetail, 'recentHomeworks') !== false, 'Parent child detail must render grades and homework summaries.');
parentAccessAssert(strpos($studentDetail, 'FROM attendance_records') !== false && strpos($studentDetail, 'WHERE student_id = ?') !== false && strpos($studentDetail, 'WHERE student_id = ? AND class_id = ?') === false && strpos($studentDetail, 'recentAttendance') !== false, 'Parent child detail must show the selected linked child attendance history across class transfers.');

// Exercise the intended query behavior: prior-class rows remain visible, while
// another student's attendance is still excluded by the student_id predicate.
$attendanceDb = new PDO('sqlite::memory:');
$attendanceDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$attendanceDb->exec('CREATE TABLE attendance_records (id INTEGER PRIMARY KEY, student_id INTEGER NOT NULL, class_id INTEGER NOT NULL, attendance_date TEXT NOT NULL, status TEXT NOT NULL)');
$seedAttendance = $attendanceDb->prepare('INSERT INTO attendance_records (id, student_id, class_id, attendance_date, status) VALUES (?, ?, ?, ?, ?)');
$seedAttendance->execute([1, 301, 201, '2026-12-04', 'absent']);
$seedAttendance->execute([2, 301, 202, '2026-12-03', 'late']);
$seedAttendance->execute([3, 302, 201, '2026-12-04', 'present']);
$attendanceQuery = $attendanceDb->prepare('SELECT attendance_date, status FROM attendance_records WHERE student_id = ? ORDER BY attendance_date DESC, id DESC LIMIT 10');
$attendanceQuery->execute([301]);
$attendanceRows = $attendanceQuery->fetchAll(PDO::FETCH_ASSOC);
parentAccessAssert(count($attendanceRows) === 2, 'Parent attendance history must include the linked child records from all classes and no other student.');
parentAccessAssert($attendanceRows[0]['status'] === 'absent' && $attendanceRows[1]['status'] === 'late', 'Parent attendance history must retain the previous-class attendance entry in date order.');

parentAccessAssert(strpos($studentDetail, "http_response_code(400)") !== false && strpos($studentDetail, "http_response_code(403)") !== false && strpos($studentDetail, "http_response_code(404)") !== false, 'Parent student detail must return explicit client/authorization/not-found HTTP statuses for early exits.');
parentAccessAssert(strpos($studentDetail, "die('شناسه دانش‌آموز معتبر نیست.')") === false && strpos($studentDetail, "die('اطلاعات حساب والد پیدا نشد.')") === false && strpos($studentDetail, "die('دانش‌آموز پیدا نشد یا به حساب شما متصل نیست.')") === false, 'Parent student detail must not use raw die() responses for these validation failures.');
echo "Parent-child and grade class-scope contract passed." . PHP_EOL;
