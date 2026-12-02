<?php
/**
 * Class-group access must reflect the user's current assignment/enrollment,
 * not only a stale conversation_members row from an earlier class roster.
 */
function poodinehMessageHasClassAccess(array $classMap, $classId)
{
    $classId = (int) $classId;
    return $classId > 0 && isset($classMap[$classId]);
}

/**
 * Keep direct conversations untouched while excluding class groups that are
 * no longer authorized by the current role-specific class map.
 */
function poodinehMessageFilterConversations(array $conversations, array $classMap)
{
    return array_values(array_filter($conversations, function ($conversation) use ($classMap) {
        return isset($conversation['type'])
            && ($conversation['type'] !== 'class'
                || poodinehMessageHasClassAccess($classMap, $conversation['class_id'] ?? 0));
    }));
}
