<?php
$teacherExams = file_get_contents(__DIR__ . '/../../teacher/exams.php');
$adminClasses = file_get_contents(__DIR__ . '/../../admin/classes.php');
$studentExamTake = file_get_contents(__DIR__ . '/../../student/exam_take.php');

function supportedAssessmentClassAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

foreach ([$teacherExams, $adminClasses, $studentExamTake] as $source) {
    supportedAssessmentClassAssert($source !== false, 'Required class-scope source must be readable.');
}

supportedAssessmentClassAssert(
    strpos($teacherExams, 'c.is_active=1 AND c.grade IN (7,8,9)') !== false,
    'Teacher assessment assignment selector must exclude inactive and unsupported classes.'
);
supportedAssessmentClassAssert(
    strpos($teacherExams, 'c.is_active=1 AND c.grade IN (7,8,9)') !== false
        && strpos($teacherExams, 'c.grade IN (7,8,9) ORDER BY c.created_at') === false,
    'Teacher assessment class selector must remain constrained to supported grades.'
);
supportedAssessmentClassAssert(
    strpos($teacherExams, 'c.grade IN (7,8,9)') !== false,
    'Teacher assessment records must be restricted to grades 7, 8, and 9.'
);
supportedAssessmentClassAssert(
    strpos($adminClasses, 'AND grade IN (7, 8, 9)') !== false,
    'Administrator class listing must not expose unsupported legacy grades.'
);
supportedAssessmentClassAssert(
    strpos($adminClasses, 'in_array($grade, [7, 8, 9], true)') !== false,
    'Administrator class creation must accept only grades 7, 8, and 9.'
);
supportedAssessmentClassAssert(
    strpos($studentExamTake, 'active_class.is_active=1 AND active_class.grade IN (7,8,9)') !== false,
    'Student exam access must independently enforce active supported classes.'
);

echo "Teacher assessment and administrator class grade scope contract passed." . PHP_EOL;
