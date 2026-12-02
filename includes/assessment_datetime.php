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

    $date = DateTime::createFromFormat('!Y-m-d\\TH:i', $value);
    $errors = DateTime::getLastErrors();

    if (
        !$date ||
        ($errors !== false && (
            $errors['warning_count'] > 0 ||
            $errors['error_count'] > 0
        )) ||
        $date->format('Y-m-d\\TH:i') !== $value
    ) {
        return false;
    }

    return $date;
}
