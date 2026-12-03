<?php
function adminAttendanceContractAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}
$page = file_get_contents(__DIR__ . '/../../admin/attendance.php');
$dashboard = file_get_contents(__DIR__ . '/../../admin/dashboard.php');
adminAttendanceContractAssert($page !== false && strpos($page, '$requiredRole = \'admin\'') !== false && strpos($page, "require_once __DIR__ . '/../includes/auth.php'") !== false, 'Attendance report must require administrator authentication.');
adminAttendanceContractAssert(strpos($page, 'FROM attendance_records ar') !== false && strpos($page, 'GROUP BY ar.status') !== false, 'Administrator report must aggregate attendance status counts.');
adminAttendanceContractAssert(strpos($page, 'INNER JOIN users teacher ON teacher.id = ar.teacher_id') !== false, 'Attendance detail must identify the recording teacher.');
adminAttendanceContractAssert(strpos($page, 'LIMIT 100') !== false && strpos($page, 'htmlspecialchars') !== false, 'Attendance detail must be bounded and escaped.');
adminAttendanceContractAssert(strpos($dashboard, 'href="attendance.php"') !== false, 'Administrator dashboard must link to attendance reporting.');
echo "Administrator attendance report contract passed." . PHP_EOL;
