<?php
require_once __DIR__ . '/../../includes/assessment_datetime.php';

function assessmentDateAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$valid = poodinehParseAssessmentDateTime('2026-12-02T23:15');
assessmentDateAssert($valid instanceof DateTime, 'Valid datetime-local value must parse.');
assessmentDateAssert($valid->format('Y-m-d H:i:s') === '2026-12-02 23:15:00', 'Valid value must retain its exact date and time.');

assessmentDateAssert(poodinehParseAssessmentDateTime('2026-02-31T12:00') === false, 'Invalid calendar date must be rejected, not normalized.');
assessmentDateAssert(poodinehParseAssessmentDateTime('2026-04-31T12:00') === false, 'Invalid day for month must be rejected.');
assessmentDateAssert(poodinehParseAssessmentDateTime('2026-12-02T25:00') === false, 'Invalid hour must be rejected.');
assessmentDateAssert(poodinehParseAssessmentDateTime('2026-12-02T1:00') === false, 'Non-exact datetime-local format must be rejected.');
assessmentDateAssert(poodinehParseAssessmentDateTime('') === false, 'Empty datetime must be rejected.');
assessmentDateAssert(poodinehParseAssessmentDateTime(['2026-12-02T23:15']) === false, 'Array input must be rejected safely.');


$unrestrictedQuiz = poodinehParseAssessmentWindow('quiz', '', '');
assessmentDateAssert(is_array($unrestrictedQuiz), 'Quiz may omit both availability-window endpoints.');
assessmentDateAssert($unrestrictedQuiz['opens_at'] === null && $unrestrictedQuiz['closes_at'] === null, 'An unrestricted quiz must persist null window endpoints.');

assessmentDateAssert(poodinehParseAssessmentWindow('exam', '', '') === false, 'A formal exam must require both window endpoints.');
assessmentDateAssert(poodinehParseAssessmentWindow('quiz', '2026-12-02T10:00', '') === false, 'A one-sided quiz window must be rejected.');
assessmentDateAssert(poodinehParseAssessmentWindow('quiz', '', '2026-12-02T12:00') === false, 'A one-sided quiz closing time must be rejected.');
$quizWindow = poodinehParseAssessmentWindow('quiz', '2026-12-02T10:00', '2026-12-02T12:00');
assessmentDateAssert(is_array($quizWindow) && $quizWindow['opens_at'] instanceof DateTime && $quizWindow['closes_at'] instanceof DateTime, 'Quiz may use a valid bounded window.');
assessmentDateAssert(poodinehParseAssessmentWindow('exam', '2026-12-02T12:00', '2026-12-02T10:00') === false, 'Window close must be later than window open.');
assessmentDateAssert(poodinehParseAssessmentWindow('invalid', '', '') === false, 'Unknown assessment kinds must be rejected.');


$teacherDashboard = file_get_contents(__DIR__ . '/../../teacher/dashboard.php');
assessmentDateAssert(
    $teacherDashboard !== false
        && strpos($teacherDashboard, '(a.opens_at IS NULL OR a.opens_at <= ?)') !== false
        && strpos($teacherDashboard, '(a.closes_at IS NULL OR a.closes_at >= ?)') !== false,
    'Teacher dashboard active-assessment counts must include quizzes without an availability window.'
);

echo "Assessment datetime and optional quiz-window validation passed." . PHP_EOL;
