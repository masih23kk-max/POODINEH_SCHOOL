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


/**
 * Return the current user's eligible direct-message recipients in one query.
 * The POST/open handlers still call poodinehMessageCanDirect() independently,
 * so this list is a UI optimization and never an authorization boundary.
 */
function poodinehMessageDirectRecipients(PDO $pdo, $userId)
{
    $userId = (int) $userId;
    if ($userId < 1) {
        return [];
    }

    $current = $pdo->prepare('SELECT role FROM users WHERE id = ? AND is_active = 1 LIMIT 1');
    $current->execute([$userId]);
    $role = $current->fetchColumn();
    if (!$role) {
        return [];
    }

    if ($role === 'admin') {
        $sql = "SELECT id, full_name, username, role FROM users WHERE is_active=1 AND id<>? ORDER BY full_name LIMIT 2500";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    if ($role === 'student') {
        $sql = "SELECT u.id,u.full_name,u.username,u.role
            FROM users u
            WHERE u.is_active=1 AND u.id<>? AND (
                u.role='admin'
                OR (u.role='parent' AND EXISTS (
                    SELECT 1 FROM students s
                    JOIN users su ON su.id=s.user_id AND su.role='student' AND su.is_active=1
                    JOIN classes cl ON cl.id=s.class_id AND cl.is_active=1
                    JOIN student_parents sp ON sp.student_id=s.id
                    JOIN parents p ON p.id=sp.parent_id
                    WHERE s.user_id=? AND p.user_id=u.id
                ))
                OR (u.role='teacher' AND EXISTS (
                    SELECT 1 FROM students s
                    JOIN users su ON su.id=s.user_id AND su.role='student' AND su.is_active=1
                    JOIN classes cl ON cl.id=s.class_id AND cl.is_active=1
                    JOIN teacher_assignments ta ON ta.class_id=s.class_id
                    JOIN users tu ON tu.id=ta.teacher_id AND tu.role='teacher' AND tu.is_active=1
                    WHERE s.user_id=? AND ta.teacher_id=u.id
                ))
            )
            ORDER BY u.full_name LIMIT 2500";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$userId, $userId, $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    if ($role === 'parent') {
        $sql = "SELECT u.id,u.full_name,u.username,u.role
            FROM users u
            WHERE u.is_active=1 AND u.id<>? AND (
                u.role='admin'
                OR (u.role='student' AND EXISTS (
                    SELECT 1 FROM parents p
                    JOIN student_parents sp ON sp.parent_id=p.id
                    JOIN students s ON s.id=sp.student_id
                    JOIN users su ON su.id=s.user_id AND su.role='student' AND su.is_active=1
                    JOIN classes cl ON cl.id=s.class_id AND cl.is_active=1
                    WHERE p.user_id=? AND s.user_id=u.id
                ))
                OR (u.role='teacher' AND EXISTS (
                    SELECT 1 FROM parents p
                    JOIN student_parents sp ON sp.parent_id=p.id
                    JOIN students s ON s.id=sp.student_id
                    JOIN users su ON su.id=s.user_id AND su.role='student' AND su.is_active=1
                    JOIN classes cl ON cl.id=s.class_id AND cl.is_active=1
                    JOIN teacher_assignments ta ON ta.class_id=s.class_id
                    JOIN users tu ON tu.id=ta.teacher_id AND tu.role='teacher' AND tu.is_active=1
                    WHERE p.user_id=? AND ta.teacher_id=u.id
                ))
            )
            ORDER BY u.full_name LIMIT 2500";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$userId, $userId, $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    if ($role === 'teacher') {
        $sql = "SELECT u.id,u.full_name,u.username,u.role
            FROM users u
            WHERE u.is_active=1 AND u.id<>? AND (
                u.role='admin'
                OR (u.role='student' AND EXISTS (
                    SELECT 1 FROM teacher_assignments ta
                    JOIN classes cl ON cl.id=ta.class_id AND cl.is_active=1
                    JOIN students s ON s.class_id=ta.class_id
                    JOIN users su ON su.id=s.user_id AND su.role='student' AND su.is_active=1
                    WHERE ta.teacher_id=? AND s.user_id=u.id
                ))
                OR (u.role='parent' AND EXISTS (
                    SELECT 1 FROM teacher_assignments ta
                    JOIN classes cl ON cl.id=ta.class_id AND cl.is_active=1
                    JOIN students s ON s.class_id=ta.class_id
                    JOIN users su ON su.id=s.user_id AND su.role='student' AND su.is_active=1
                    JOIN student_parents sp ON sp.student_id=s.id
                    JOIN parents p ON p.id=sp.parent_id
                    WHERE ta.teacher_id=? AND p.user_id=u.id
                ))
            )
            ORDER BY u.full_name LIMIT 2500";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$userId, $userId, $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Roles outside the four public portals can still contact administrators,
    // matching the server-side policy's administrator exception.
    $sql = "SELECT id, full_name, username, role FROM users WHERE is_active=1 AND id<>? AND role='admin' ORDER BY full_name LIMIT 2500";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$userId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
