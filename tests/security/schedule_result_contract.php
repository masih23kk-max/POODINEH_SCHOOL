<?php
/**
 * Regression contract: the schedule result set must be consumed exactly once.
 * PDOStatement::fetchAll() empties the cursor, so a second call overwrites the
 * populated list with an empty array and hides every saved schedule.
 */
function scheduleContractAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$schedulePage = file_get_contents(__DIR__ . '/../../admin/schedule.php');
scheduleContractAssert($schedulePage !== false, 'Admin schedule page is missing.');
$count = preg_match_all('/\$schedules\s*=\s*\$scheduleQuery->fetchAll\s*\(/', $schedulePage);
scheduleContractAssert($count === 1, 'Admin schedule results must be fetched exactly once.');
scheduleContractAssert(
    strpos($schedulePage, '$schedules = $scheduleQuery->fetchAll(PDO::FETCH_ASSOC);') !== false,
    'Admin schedule page must retain the fetched schedule rows for rendering.'
);

echo "Admin schedule result-set contract passed." . PHP_EOL;
