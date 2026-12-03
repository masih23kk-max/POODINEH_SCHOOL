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
echo "Active student and teacher class scope contract passed." . PHP_EOL;
