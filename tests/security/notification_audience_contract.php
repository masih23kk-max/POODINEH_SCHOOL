<?php
$view = file_get_contents(__DIR__ . '/../../includes/notifications_view.php');
function notificationContractAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}
notificationContractAssert(strpos($view, "in_array($"."notificationRole,['admin','teacher'],true)") !== false, 'Only admin and teacher may publish notifications.');
notificationContractAssert(strpos($view, "['student','parent']") !== false, 'Teachers may notify only students and parents.');
notificationContractAssert(strpos($view, "['all','student','teacher','parent']") !== false, 'Admin notification audiences must be allow-listed.');
notificationContractAssert(strpos($view, "n.audience_role=?") !== false && strpos($view, "'all'") !== false, 'Recipients must receive only all-user or role-matched notifications.');
notificationContractAssert(strpos($view, "if($"."target&&$"."notificationRole!=='admin'&&!isset($"."classMap[$"."target]))continue;") !== false, 'Class notifications must be limited to current class membership.');
notificationContractAssert(strpos($view, 'INSERT INTO notification_reads') !== false, 'Notification reads must be recorded for the signed-in user.');
notificationContractAssert(strpos($view, 'پاسخ در این بخش ارسال نمی‌شود') !== false, 'Notification UI must remain read-only.');
echo "Notification audience and read-only contract passed." . PHP_EOL;
