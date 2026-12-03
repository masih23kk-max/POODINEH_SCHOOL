<?php
$studentList = file_get_contents(__DIR__ . '/../../student/exams.php');
$studentTake = file_get_contents(__DIR__ . '/../../student/exam_take.php');
$teacherList = file_get_contents(__DIR__ . '/../../teacher/exams.php');
$teacherResults = file_get_contents(__DIR__ . '/../../teacher/assessment_results.php');
$teacherReview = file_get_contents(__DIR__ . '/../../teacher/assessment_attempt_review.php');

function assessmentClassScopeAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

foreach ([$studentList, $studentTake, $teacherList, $teacherResults, $teacherReview] as $source) {
    assessmentClassScopeAssert($source !== false, 'Assessment class-scope source must be readable.');
    assessmentClassScopeAssert(strpos($source, 'is_active=1') !== false || strpos($source, 'is_active = 1') !== false, 'Assessment access must exclude inactive classes.');
    assessmentClassScopeAssert(strpos($source, 'grade IN (7,8,9)') !== false || strpos($source, 'grade IN(7,8,9)') !== false, 'Assessment access must remain limited to grades 7, 8, and 9.');
}

assessmentClassScopeAssert(strpos($studentTake, 'active_class.is_active=1') !== false, 'Direct exam URLs must revalidate active class membership.');
assessmentClassScopeAssert(strpos($teacherResults, 'a.teacher_id=?') !== false, 'Assessment results must remain restricted to the owning teacher.');
assessmentClassScopeAssert(strpos($teacherReview, 'a.teacher_id=?') !== false, 'Attempt review must remain restricted to the owning teacher.');

echo "Assessment active-class and teacher ownership contract passed." . PHP_EOL;
