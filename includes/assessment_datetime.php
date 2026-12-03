<?php
/**
 * Parse a datetime-local value without allowing PHP to normalize invalid dates.
 * Returns a DateTime object on exact valid input, or false otherwise.
 */
function poodinehParseAssessmentDateTime($value)
{
    if (!is_string($value) || $value === '') {
        return false;
    }

    $date = DateTime::createFromFormat('!Y-m-d\TH:i', $value);
    $errors = DateTime::getLastErrors();

    if (
        !$date ||
        ($errors !== false && (
            $errors['warning_count'] > 0 ||
            $errors['error_count'] > 0
        )) ||
        $date->format('Y-m-d\TH:i') !== $value
    ) {
        return false;
    }

    return $date;
}

/**
 * Validate an assessment's optional availability window.
 * Exams require both endpoints; quizzes may omit both endpoints.
 * A one-sided window is never accepted.
 */
function poodinehParseAssessmentWindow($kind, $opensAt, $closesAt)
{
    if (
        !is_string($kind) ||
        !in_array($kind, ['exam', 'quiz'], true) ||
        !is_string($opensAt) ||
        !is_string($closesAt)
    ) {
        return false;
    }

    $opensAt = trim($opensAt);
    $closesAt = trim($closesAt);

    if ($opensAt === '' && $closesAt === '') {
        return $kind === 'quiz'
            ? ['opens_at' => null, 'closes_at' => null]
            : false;
    }

    if ($opensAt === '' || $closesAt === '') {
        return false;
    }

    $openDate = poodinehParseAssessmentDateTime($opensAt);
    $closeDate = poodinehParseAssessmentDateTime($closesAt);

    if (
        !$openDate ||
        !$closeDate ||
        $closeDate <= $openDate
    ) {
        return false;
    }

    return [
        'opens_at' => $openDate,
        'closes_at' => $closeDate
    ];
}
