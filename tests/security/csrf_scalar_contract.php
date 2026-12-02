<?php
$root = dirname(__DIR__, 2);
$contracts = [
    'admin/schedule.php' => '$token = isset($_POST[\'csrf_token\']) && is_string($_POST[\'csrf_token\'])',
    'admin/grades.php' => '$postedToken = isset($_POST[\'csrf_token\']) && is_string($_POST[\'csrf_token\'])',
    'change_password.php' => '!is_string($submittedToken)',
    'student/submit_homework.php' => 'isset($_POST[\'answer_text\']) && is_string($_POST[\'answer_text\'])'
];
foreach ($contracts as $relativePath => $requiredSnippet) {
    $source = file_get_contents($root . '/' . $relativePath);
    if ($source === false || strpos($source, $requiredSnippet) === false) {
        fwrite(STDERR, 'Missing scalar input guard in ' . $relativePath . PHP_EOL);
        exit(1);
    }
}
echo "Scalar CSRF and malformed form-input contract passed." . PHP_EOL;
