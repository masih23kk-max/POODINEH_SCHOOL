<?php
$source = file_get_contents(__DIR__ . '/../../admin/grades.php');
function adminGradeScopeAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}
adminGradeScopeAssert($source !== false, 'Admin grade management source must be readable.');
adminGradeScopeAssert(strpos($source, "u.role = 'student'") !== false && strpos($source, 'u.is_active = 1') !== false, 'Grade management must only target active student accounts.');
adminGradeScopeAssert(strpos($source, 'c.is_active = 1') !== false && strpos($source, 'c.grade IN (7, 8, 9)') !== false, 'Grade management must only target active classes in grades 7, 8, and 9.');
adminGradeScopeAssert(strpos($source, 'student_id IN (') !== false, 'Grade deletion must revalidate the linked student and class.');
adminGradeScopeAssert(strpos($source, 'SELECT g.id') !== false && strpos($source, 'SELECT g.*') !== false, 'Grade edit and update lookup must revalidate student and class access.');
adminGradeScopeAssert(strpos($source, 'grade IN (7, 8, 9)') !== false, 'Class and student selectors must exclude unsupported grades.');
echo "Admin grade management class-scope contract passed." . PHP_EOL;
