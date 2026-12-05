<?php
require_once __DIR__ . '/../../includes/assessment_validation.php';

function assessmentTextAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$persianTitle = str_repeat('آزمون فارسی ', 12);
assessmentTextAssert(strlen($persianTitle) > 150, 'Fixture must exceed the old byte-based title limit.');
assessmentTextAssert(poodinehAssessmentTextLength($persianTitle) <= 150, 'A Persian title within 150 characters must be accepted.');

assessmentTextAssert(poodinehAssessmentTextLength(str_repeat('س', 150)) === 150, 'Persian characters must be counted as Unicode characters.');
assessmentTextAssert(poodinehAssessmentTextLength(str_repeat('س', 151)) === 151, 'Unicode character count must be exact above the title limit.');
assessmentTextAssert(poodinehAssessmentTextLength(str_repeat('پ', 2000)) === 2000, 'Question text must support 2,000 Persian characters.');
assessmentTextAssert(poodinehAssessmentTextLength(str_repeat('پ', 2001)) === 2001, 'Question text over 2,000 characters must be measurable.');
assessmentTextAssert(poodinehAssessmentTextLength(str_repeat('گزینه', 100)) === 500, 'Answer options must support the database limit of 500 characters.');
assessmentTextAssert(poodinehAssessmentTextLength(str_repeat('گزینه', 101)) === 505, 'Answer options above the database limit must be measurable.');
assessmentTextAssert(poodinehAssessmentTextLength(str_repeat('توضیح ', 2000)) === 12000, 'Description must support 12,000 Unicode characters.');
assessmentTextAssert(poodinehAssessmentTextLength(array('not text')) === PHP_INT_MAX, 'Non-string input must fail closed.');
assessmentTextAssert(poodinehAssessmentTextLength("\xFF") === PHP_INT_MAX, 'Invalid UTF-8 must fail closed.');

$teacherForm = file_get_contents(__DIR__ . '/../../teacher/exams.php');
$schema = file_get_contents(__DIR__ . '/../../database/schema.sql');
assessmentTextAssert(
    $teacherForm !== false
        && strpos($teacherForm, 'poodinehAssessmentTextLength($title)>150') !== false
        && strpos($teacherForm, 'poodinehAssessmentTextLength($qtext)>2000') !== false
        && strpos($teacherForm, 'poodinehAssessmentTextLength(') !== false
        && strpos($teacherForm, '>500') !== false,
    'Teacher assessment form must validate title, question and option lengths using Unicode character counts.'
);
assessmentTextAssert(
    $schema !== false
        && preg_match('/option_a VARCHAR\\(500\\)/', $schema) === 1,
    'Assessment answer option storage must remain limited to 500 characters.'
);

echo "Unicode-aware Persian assessment text validation passed." . PHP_EOL;
