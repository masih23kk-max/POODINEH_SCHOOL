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
directMessageAssert(strpos($view, 'poodinehMessageCanDirect($pdo,$userId,(int)$candidate[\'id\'])') !== false, 'Recipient list must contain only authorized contacts.');
directMessageAssert(substr_count($view, 'poodinehMessageCanDirect($pdo,$userId,$other)') === 1, 'Starting a direct conversation must enforce the policy server-side.');
directMessageAssert(substr_count($view, 'poodinehMessageCanDirect($pdo,$userId,$peerId)') >= 2, 'Opening and posting to existing direct conversations must revalidate the other participant.');
echo "Role-aware direct-message access contract passed." . PHP_EOL;
