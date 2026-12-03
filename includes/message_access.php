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

/**
 * Direct-message policy:
 * - administrators may contact any active account;
 * - students may contact their linked parents, assigned teachers, and admins;
 * - parents may contact their linked children, those children's assigned teachers, and admins;
 * - teachers may contact students and parents in their currently assigned classes, and admins.
 */
function poodinehMessageCanDirect(PDO $pdo, $userId, $otherId)
{
    $userId = (int) $userId;
    $otherId = (int) $otherId;
    if ($userId < 1 || $otherId < 1 || $userId === $otherId) {
        return false;
    }

    $target = $pdo->prepare('SELECT id, role FROM users WHERE id = ? AND is_active = 1 LIMIT 1');
    $target->execute([$otherId]);
    $target = $target->fetch(PDO::FETCH_ASSOC);
    if (!$target) {
        return false;
    }

    $current = $pdo->prepare('SELECT role FROM users WHERE id = ? AND is_active = 1 LIMIT 1');
    $current->execute([$userId]);
    $currentRole = $current->fetchColumn();
    if (!$currentRole) {
        return false;
    }
    if ($currentRole === 'admin' || $target['role'] === 'admin') {
        return true;
    }

    if ($currentRole === 'student') {
        if ($target['role'] === 'parent') {
            $sql = "SELECT 1 FROM students s JOIN users su ON su.id=s.user_id AND su.role='student' AND su.is_active=1 JOIN classes cl ON cl.id=s.class_id AND cl.is_active=1 JOIN student_parents sp ON sp.student_id=s.id JOIN parents p ON p.id=sp.parent_id JOIN users pu ON pu.id=p.user_id AND pu.role='parent' AND pu.is_active=1 WHERE s.user_id=? AND p.user_id=? LIMIT 1";
        } elseif ($target['role'] === 'teacher') {
            $sql = "SELECT 1 FROM students s JOIN users su ON su.id=s.user_id AND su.role='student' AND su.is_active=1 JOIN classes cl ON cl.id=s.class_id AND cl.is_active=1 JOIN teacher_assignments ta ON ta.class_id=s.class_id JOIN users tu ON tu.id=ta.teacher_id AND tu.role='teacher' AND tu.is_active=1 WHERE s.user_id=? AND ta.teacher_id=? LIMIT 1";
        } else {
            return false;
        }
    } elseif ($currentRole === 'parent') {
        if ($target['role'] === 'student') {
            $sql = "SELECT 1 FROM parents p JOIN users pu ON pu.id=p.user_id AND pu.role='parent' AND pu.is_active=1 JOIN student_parents sp ON sp.parent_id=p.id JOIN students s ON s.id=sp.student_id JOIN users su ON su.id=s.user_id AND su.role='student' AND su.is_active=1 JOIN classes cl ON cl.id=s.class_id AND cl.is_active=1 WHERE p.user_id=? AND s.user_id=? LIMIT 1";
        } elseif ($target['role'] === 'teacher') {
            $sql = "SELECT 1 FROM parents p JOIN users pu ON pu.id=p.user_id AND pu.role='parent' AND pu.is_active=1 JOIN student_parents sp ON sp.parent_id=p.id JOIN students s ON s.id=sp.student_id JOIN users su ON su.id=s.user_id AND su.role='student' AND su.is_active=1 JOIN classes cl ON cl.id=s.class_id AND cl.is_active=1 JOIN teacher_assignments ta ON ta.class_id=s.class_id JOIN users tu ON tu.id=ta.teacher_id AND tu.role='teacher' AND tu.is_active=1 WHERE p.user_id=? AND ta.teacher_id=? LIMIT 1";
        } else {
            return false;
        }
    } elseif ($currentRole === 'teacher') {
        if ($target['role'] === 'student') {
            $sql = "SELECT 1 FROM teacher_assignments ta JOIN users tu ON tu.id=ta.teacher_id AND tu.role='teacher' AND tu.is_active=1 JOIN classes cl ON cl.id=ta.class_id AND cl.is_active=1 JOIN students s ON s.class_id=ta.class_id JOIN users su ON su.id=s.user_id AND su.role='student' AND su.is_active=1 WHERE ta.teacher_id=? AND s.user_id=? LIMIT 1";
        } elseif ($target['role'] === 'parent') {
            $sql = "SELECT 1 FROM teacher_assignments ta JOIN users tu ON tu.id=ta.teacher_id AND tu.role='teacher' AND tu.is_active=1 JOIN classes cl ON cl.id=ta.class_id AND cl.is_active=1 JOIN students s ON s.class_id=ta.class_id JOIN users su ON su.id=s.user_id AND su.role='student' AND su.is_active=1 JOIN student_parents sp ON sp.student_id=s.id JOIN parents p ON p.id=sp.parent_id JOIN users pu ON pu.id=p.user_id AND pu.role='parent' AND pu.is_active=1 WHERE ta.teacher_id=? AND p.user_id=? LIMIT 1";
        } else {
            return false;
        }
    } else {
        return false;
    }

    $check = $pdo->prepare($sql);
    $check->execute([$userId, $otherId]);
    return (bool) $check->fetchColumn();
}
