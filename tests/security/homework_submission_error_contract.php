<?php
/**
 * Ensure student homework submission database errors are not exposed.
 * Run from the repository root: php tests/security/homework_submission_error_contract.php
 */
$root = dirname(__DIR__, 2);
$source = file_get_contents($root . '/student/submit_homework.php');
if ($source === false) {
    fwrite(STDERR, "Unable to read student homework submission page.\n");
    exit(1);
}
$pdoCatch = strpos($source, '$error instanceof PDOException');
$genericMessage = strpos($source, "ثبت پاسخ ناموفق بود. لطفاً دوباره تلاش کنید.");
$rawMessage = strpos($source, '$message = $error->getMessage();');
if ($pdoCatch === false || $genericMessage === false || $rawMessage === false || $pdoCatch > $rawMessage || $genericMessage > $rawMessage) {
    fwrite(STDERR, "Student homework submission may expose a database exception.\n");
    exit(1);
}
echo "Homework submission error contract passed.\n";
