<?php
require_once __DIR__ . '/../../includes/message_access.php';

function messageAccessAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$currentClassMap = [
    17 => ['id' => 17, 'grade' => 7, 'class_name' => '7A']
];
messageAccessAssert(poodinehMessageHasClassAccess($currentClassMap, 17), 'Current class member must be allowed.');
messageAccessAssert(!poodinehMessageHasClassAccess($currentClassMap, 18), 'Former/unassigned class must be denied.');
messageAccessAssert(!poodinehMessageHasClassAccess($currentClassMap, 0), 'Invalid class id must be denied.');

$rows = [
    ['id' => 1, 'type' => 'direct', 'class_id' => null],
    ['id' => 2, 'type' => 'class', 'class_id' => 17],
    ['id' => 3, 'type' => 'class', 'class_id' => 18]
];
$filtered = poodinehMessageFilterConversations($rows, $currentClassMap);
messageAccessAssert(count($filtered) === 2, 'Conversation list must hide class groups without current access.');
messageAccessAssert($filtered[0]['type'] === 'direct' && $filtered[1]['class_id'] === 17, 'Direct conversations and authorized class groups must remain visible.');

$source = file_get_contents(__DIR__ . '/../../includes/messages_view.php');
messageAccessAssert($source !== false, 'Message view source must be readable.');
messageAccessAssert(substr_count($source, 'poodinehMessageHasClassAccess($classMap') >= 2, 'POST and GET message thread access must both enforce current class access.');
messageAccessAssert(strpos($source, 'poodinehMessageFilterConversations($conversations,$classMap)') !== false, 'Conversation sidebar must filter unauthorized class groups.');
messageAccessAssert(strpos($source, 'poodinehMessageSyncClassMembers($pdo,$classId,$conversationId,$userId)') !== false, 'Class group membership must refresh from the current roster.');

echo "Class-group message access contract passed." . PHP_EOL;
