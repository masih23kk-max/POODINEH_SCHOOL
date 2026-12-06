<?php
$access = file_get_contents(__DIR__ . '/../../includes/message_access.php');
$view = file_get_contents(__DIR__ . '/../../includes/messages_view.php');
function directMessageAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}
directMessageAssert(strpos($access, 'function poodinehMessageCanDirect(PDO $pdo, $userId, $otherId)') !== false, 'Role-aware direct-message policy helper must exist.');
foreach (["$"."currentRole === 'admin'", "$"."currentRole === 'student'", "$"."currentRole === 'parent'", "$"."currentRole === 'teacher'"] as $roleCheck) {
    directMessageAssert(strpos($access, $roleCheck) !== false, 'Direct-message policy must explicitly handle each supported role.');
}
directMessageAssert(strpos($access, 'student_parents') !== false && strpos($access, 'teacher_assignments') !== false, 'Direct-message policy must use current parent-child and teacher-class relationships.');
directMessageAssert(substr_count($access, "cl.is_active=1") >= 4, 'Direct-message relationship checks must reject inactive classes.');
directMessageAssert(strpos($view, "student_user.role=\\'student\\'") !== false && strpos($view, "student_user.is_active=1") !== false, 'Student class membership must require an active student account.');
directMessageAssert(strpos($view, "su.role='student'") !== false && strpos($view, "su.is_active=1") !== false, 'Class chat sync must exclude inactive or non-student accounts.');
directMessageAssert(strpos($view, 'poodinehMessageCanDirect($pdo,$userId,(int)$candidate[\'id\'])') !== false, 'Recipient list must contain only authorized contacts.');
directMessageAssert(substr_count($view, 'poodinehMessageCanDirect($pdo,$userId,$other)') === 1, 'Starting a direct conversation must enforce the policy server-side.');
directMessageAssert(substr_count($view, 'poodinehMessageCanDirect($pdo,$userId,$peerId)') >= 2, 'Opening and posting to existing direct conversations must revalidate the other participant.');

directMessageAssert(strpos($access, 'function poodinehMessageDirectRecipients(PDO $pdo, $userId)') !== false, 'Recipient lookup must use a dedicated batched helper.');
directMessageAssert(strpos($view, '$recipients=poodinehMessageDirectRecipients($pdo,$userId);') !== false, 'Message view must use the batched recipient helper.');
directMessageAssert(strpos($view, 'LIMIT 1000') === false && strpos($view, 'foreach($recipientQuery->fetchAll') === false, 'Message recipient loading must not truncate at 1000 or perform per-user authorization queries.');

echo "Role-aware direct-message access contract passed." . PHP_EOL;
