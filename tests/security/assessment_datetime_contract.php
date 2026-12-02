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

echo "Assessment datetime validation passed." . PHP_EOL;
