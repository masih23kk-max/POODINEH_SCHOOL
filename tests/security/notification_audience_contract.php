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
notificationContractAssert(strpos($view, 'notification_reads(notification_id,user_id,read_at)') !== false, 'Notification reads must be recorded for the signed-in user.');
notificationContractAssert(strpos($view, 'پاسخ در این بخش ارسال نمی‌شود') !== false, 'Notification UI must remain read-only.');

notificationContractAssert(strpos($view, "INSERT OR IGNORE INTO notification_reads") !== false && strpos($view, "INSERT IGNORE INTO notification_reads") !== false, 'Concurrent page loads must not fail when the same user marks a notification as read more than once.');
notificationContractAssert(strpos($view, "$"."read->execute([(int)$"."notification['id'],$"."notificationUserId]);$"."readAt=$"."read->fetchColumn();}$"."notification['read_at']=$"."readAt;") !== false, 'The displayed read timestamp must be fetched after an idempotent insert.');

$readPdo = new PDO('sqlite::memory:');
$readPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$readPdo->exec('CREATE TABLE notification_reads (id INTEGER PRIMARY KEY AUTOINCREMENT, notification_id INTEGER NOT NULL, user_id INTEGER NOT NULL, read_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE(notification_id,user_id))');
$readInsert = $readPdo->prepare('INSERT OR IGNORE INTO notification_reads(notification_id,user_id,read_at) VALUES(?,?,CURRENT_TIMESTAMP)');
$readInsert->execute([77, 12]);
$readInsert->execute([77, 12]);
notificationContractAssert((int) $readPdo->query('SELECT COUNT(*) FROM notification_reads WHERE notification_id=77 AND user_id=12')->fetchColumn() === 1, 'Repeated concurrent-style read receipt inserts must remain idempotent.');
echo "Notification audience and read-only contract passed." . PHP_EOL;
