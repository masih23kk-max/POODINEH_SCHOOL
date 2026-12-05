<?php
/**
 * Count Unicode code points in a UTF-8 assessment field.
 * Invalid UTF-8 and non-string values fail closed.
 */
function poodinehAssessmentTextLength($value)
{
    if (!is_string($value)) {
        return PHP_INT_MAX;
    }

    $length = preg_match_all('/[\\s\\S]/u', $value, $matches);

    return $length === false ? PHP_INT_MAX : $length;
}
