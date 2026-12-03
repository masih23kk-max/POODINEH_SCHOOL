<?php
$submit = file_get_contents(__DIR__ . '/../../student/submit_homework.php');
$teacherCreate = file_get_contents(__DIR__ . '/../../teacher/homework.php');
$teacherReview = file_get_contents(__DIR__ . '/../../teacher/homework_submissions.php');
function homeworkScopeAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}
homeworkScopeAssert(strpos($submit, 'INNER JOIN classes active_class') !== false && strpos($submit, 'active_class.is_active = 1') !== false, 'Students must not submit homework for inactive classes.');
homeworkScopeAssert(strpos($submit, 'h.is_active = 1') !== false && strpos($submit, 'h.class_id = ?') !== false, 'Homework submission must be limited to active homework assigned to the student class.');
homeworkScopeAssert(strpos($teacherCreate, 'assigned_class.is_active = 1') !== false, 'Teachers must not create homework for inactive classes.');
homeworkScopeAssert(strpos($teacherReview, 'h.teacher_id = ?') !== false && strpos($teacherReview, 'c.is_active = 1') !== false, 'Teachers may review only their own homework submissions in active classes.');
echo "Homework class and ownership scope contract passed." . PHP_EOL;
