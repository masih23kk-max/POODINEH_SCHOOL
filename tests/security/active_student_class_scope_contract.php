<?php
$messages = file_get_contents(__DIR__ . '/../../includes/messages_view.php');
$notifications = file_get_contents(__DIR__ . '/../../includes/notifications_view.php');
$announcements = file_get_contents(__DIR__ . '/../../includes/announcements_view.php');
$teacherSubmit = file_get_contents(__DIR__ . '/../../teacher/announcement_submit.php');
$teacherHomework = file_get_contents(__DIR__ . '/../../teacher/homework.php');
function activeClassScopeAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}
foreach ([$messages, $notifications, $announcements] as $source) {
    activeClassScopeAssert($source !== false, 'Class-scope source must be readable.');
    activeClassScopeAssert(strpos($source, 'student_user.role=') !== false || strpos($source, 'student_user.role =') !== false, 'Class membership must require a student-role account.');
    activeClassScopeAssert(strpos($source, 'student_user.is_active=1') !== false || strpos($source, 'student_user.is_active = 1') !== false, 'Class membership must exclude inactive student accounts.');
    activeClassScopeAssert(strpos($source, 'active_class.is_active = 1') !== false || strpos($source, 'assigned_class.is_active = 1') !== false || strpos($source, 'c.is_active=1') !== false, 'Class membership must exclude inactive classes.');
}
foreach ([$messages, $notifications, $announcements, $teacherSubmit, $teacherHomework] as $source) {
    activeClassScopeAssert($source !== false, 'Teacher class-scope source must be readable.');
    activeClassScopeAssert(strpos($source, 'teacher_user.role') !== false || strpos($source, "u.role='teacher'") !== false, 'Teacher assignments must belong to a teacher-role account.');
    activeClassScopeAssert(strpos($source, 'teacher_user.is_active') !== false || strpos($source, "u.is_active=1") !== false, 'Teacher assignments must exclude inactive teacher accounts.');
}
activeClassScopeAssert(strpos($teacherHomework, 'assigned_class.is_active = 1') !== false, 'Homework creation must reject inactive classes.');

$studentHomework = file_get_contents(__DIR__ . '/../../student/homework.php');
$studentSchedule = file_get_contents(__DIR__ . '/../../student/schedule.php');
$teacherStudent = file_get_contents(__DIR__ . '/../../teacher/student.php');
$teacherClass = file_get_contents(__DIR__ . '/../../teacher/class.php');
$teacherHomeworkPage = file_get_contents(__DIR__ . '/../../teacher/homework.php');
$teacherSchedule = file_get_contents(__DIR__ . '/../../teacher/schedule.php');
$teacherDashboard = file_get_contents(__DIR__ . '/../../teacher/dashboard.php');
$studentDashboard = file_get_contents(__DIR__ . '/../../student/dashboard.php');
$studentGrades = file_get_contents(__DIR__ . '/../../student/grades.php');
$parentDashboard = file_get_contents(__DIR__ . '/../../parent/dashboard.php');
$parentStudent = file_get_contents(__DIR__ . '/../../parent/student.php');
foreach ([$studentHomework, $studentSchedule, $teacherStudent, $teacherClass, $teacherHomeworkPage, $teacherSchedule, $teacherDashboard, $studentDashboard, $studentGrades, $parentDashboard, $parentStudent, $teacherSubmit] as $source) {
    activeClassScopeAssert($source !== false, 'Student and teacher class page source must be readable.');
    activeClassScopeAssert(strpos($source, 'grade IN (7, 8, 9)') !== false, 'Student and teacher class pages must restrict access to supported grades 7, 8, and 9.');
}
activeClassScopeAssert(strpos($studentHomework, 'c.is_active = 1') !== false, 'Student homework must be hidden when the assigned class is inactive.');
activeClassScopeAssert(strpos($studentSchedule, 'is_active = 1') !== false, 'Student schedule must be hidden when the assigned class is inactive.');
activeClassScopeAssert(strpos($teacherStudent, 'active_class.is_active = 1') !== false, 'Teacher student-profile access must require an active assigned class.');
activeClassScopeAssert(strpos($teacherStudent, 'c.is_active = 1') !== false, 'Teacher student-profile lookup must independently require an active class.');
activeClassScopeAssert(strpos($teacherClass, 'c.is_active = 1') !== false, 'Teacher class roster must require an active class.');
activeClassScopeAssert(strpos($teacherHomeworkPage, 'assigned_class.grade IN (7, 8, 9)') !== false && strpos($teacherHomeworkPage, 'c.grade IN (7, 8, 9)') !== false, 'Teacher homework lists and creation must be limited to supported grades.');
activeClassScopeAssert(strpos($teacherSchedule, 'c.grade IN (7, 8, 9)') !== false, 'Teacher schedule must exclude unsupported grades.');
activeClassScopeAssert(substr_count($teacherDashboard, 'c.grade IN (7, 8, 9)') >= 3, 'Teacher dashboard metrics and class lists must exclude unsupported grades.');


activeClassScopeAssert(strpos($studentDashboard, 'c.is_active = 1') !== false && strpos($studentDashboard, 'c.grade IN (7, 8, 9)') !== false, 'Student dashboard must require an active supported class.');
activeClassScopeAssert(strpos($studentGrades, 'c.is_active = 1') !== false && strpos($studentGrades, 'c.grade IN (7, 8, 9)') !== false, 'Student grade history must require an active supported class.');
activeClassScopeAssert(strpos($teacherDashboard, 'c.is_active = 1') !== false && substr_count($teacherDashboard, 'c.grade IN (7, 8, 9)') >= 5, 'Teacher dashboard metrics and lists must exclude inactive and unsupported classes.');

activeClassScopeAssert(strpos($parentDashboard, 'c.is_active = 1') !== false && strpos($parentDashboard, 'c.grade IN (7, 8, 9)') !== false, 'Parent dashboard must only list children in active supported classes.');
activeClassScopeAssert(strpos($parentStudent, 'c.is_active = 1') !== false && strpos($parentStudent, 'c.grade IN (7, 8, 9)') !== false, 'Parent child profile must require an active supported class.');
activeClassScopeAssert(strpos($teacherSubmit, 'c.is_active=1 AND c.grade IN (7, 8, 9)') !== false, 'Teacher announcement submission must target only active supported classes.');


$adminStudents = file_get_contents(__DIR__ . '/../../admin/students.php');
$adminParents = file_get_contents(__DIR__ . '/../../admin/parents.php');
$adminTeachers = file_get_contents(__DIR__ . '/../../admin/teachers.php');
$adminSchedule = file_get_contents(__DIR__ . '/../../admin/schedule.php');

foreach ([$adminStudents, $adminParents, $adminTeachers, $adminSchedule] as $source) {
    activeClassScopeAssert($source !== false, 'Administrator class management source must be readable.');
}

activeClassScopeAssert(
    strpos($adminStudents, "WHERE u.role = 'student' AND c.is_active = 1 AND c.grade IN (7, 8, 9)") !== false,
    'Administrator student search and pagination must exclude inactive and unsupported classes.'
);
activeClassScopeAssert(
    substr_count($adminParents, 'c.is_active = 1') >= 3
        && substr_count($adminParents, 'c.grade IN (7, 8, 9)') >= 3,
    'Parent management selectors, child links, and child listings must use active supported classes.'
);
activeClassScopeAssert(
    substr_count($adminTeachers, 'c.is_active = 1') >= 3
        && substr_count($adminTeachers, 'c.grade IN (7, 8, 9)') >= 5,
    'Teacher assignment synchronization, lists, filters, and edit lookups must use active supported classes.'
);
activeClassScopeAssert(
    substr_count($adminSchedule, 'c.is_active = 1') >= 2
        && substr_count($adminSchedule, 'c.grade IN (7, 8, 9)') >= 2,
    'Administrator schedule listings and edit lookups must exclude inactive and unsupported classes.'
);

echo "Active student and teacher class scope contract passed." . PHP_EOL;
