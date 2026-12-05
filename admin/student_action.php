<?php
date_default_timezone_set('Asia/Tehran');

$requiredRole = 'admin';

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

/* فقط POST */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: students.php');
    exit;
}

/* بررسی CSRF */
$token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
    ? $_POST['csrf_token']
    : '';

if (
    empty($_SESSION['students_csrf']) ||
    !is_string($_SESSION['students_csrf']) ||
    !hash_equals($_SESSION['students_csrf'], $token)
) {
    header('Location: students.php?status=invalid');
    exit;
}

/* دریافت اطلاعات؛ شناسه باید یک عدد صحیح مثبت و scalar باشد. */
$studentIdRaw = isset($_POST['student_id']) && is_string($_POST['student_id'])
    ? $_POST['student_id']
    : '';

$studentId = ctype_digit($studentIdRaw) && (int) $studentIdRaw > 0
    ? (int) $studentIdRaw
    : 0;

$action = isset($_POST['action']) && is_string($_POST['action'])
    ? $_POST['action']
    : '';

if (
    $studentId <= 0 ||
    !in_array($action, ['toggle', 'delete'], true)
) {
    header('Location: students.php?status=invalid');
    exit;
}

try {

    /* پیدا کردن دانش‌آموز */
    $stmt = $pdo->prepare("
        SELECT
            s.id,
            s.user_id,
            s.student_number,
            u.username,
            u.is_active
        FROM students s
        INNER JOIN users u ON u.id = s.user_id
        WHERE s.id = ?
          AND u.role = 'student'
        LIMIT 1
    ");

    $stmt->execute([$studentId]);

    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        header('Location: students.php?status=notfound');
        exit;
    }

    $studentId = (int) $student['id'];
    $userId = (int) $student['user_id'];

    /* فعال یا غیرفعال کردن */
    if ($action === 'toggle') {

        $newStatus = ((int) $student['is_active'] === 1) ? 0 : 1;

        $stmt = $pdo->prepare("
            UPDATE users
            SET is_active = ?
            WHERE id = ?
              AND role = 'student'
        ");

        $stmt->execute([
            $newStatus,
            $userId
        ]);

        header(
            'Location: students.php?status=' .
            ($newStatus === 1 ? 'activated' : 'deactivated') .
            '#students-list'
        );

        exit;
    }

    /* حذف دانش‌آموز */
    if ($action === 'delete') {

        $pdo->beginTransaction();

        /*
         * هرگونه سابقه آموزشی یا ارتباطی باید حفظ شود.
         * اگر سابقه‌ای وجود دارد، حذف دائمی متوقف می‌شود تا مدیر حساب را غیرفعال کند.
         */
        /*
         * سوابق آموزشی و ارتباطی دانش‌آموز باید حفظ شوند.
         * وجود هر سابقه‌ای حذف دائمی را متوقف می‌کند؛ مدیر می‌تواند حساب را غیرفعال کند.
         * ستون‌ها و مقادیر فقط از فهرست ثابت زیر انتخاب می‌شوند.
         */
        $protectedStudentHistory = [
            'attendance_records' => ['student_id', $studentId],
            'student_discipline_records' => ['student_id', $studentId],
            'student_grades' => ['student_id', $studentId],
            'student_homework_submissions' => ['student_id', $studentId],
            'assessment_attempts' => ['student_id', $studentId],
            'school_messages' => ['sender_id', $userId],
            'school_conversations' => ['created_by', $userId]
        ];

        /*
         * A student may only have received messages (or participated in a class
         * conversation) without ever sending one. Preserve those conversations too.
         */
        $receivedMessageHistory = $pdo->prepare("
            SELECT 1
            FROM conversation_members cm
            INNER JOIN school_messages sm
                ON sm.conversation_id = cm.conversation_id
            WHERE cm.user_id = ?
            LIMIT 1
        ");
        $receivedMessageHistory->execute([$userId]);

        if ($receivedMessageHistory->fetchColumn()) {
            $pdo->rollBack();
            header('Location: students.php?status=history_protected#students-list');
            exit;
        }

        foreach ($protectedStudentHistory as $historyTable => $historyDetails) {
            $historyColumn = $historyDetails[0];
            $historyValue = $historyDetails[1];
            $historyCheck = $pdo->prepare(
                'SELECT COUNT(*) FROM ' . $historyTable . ' WHERE ' . $historyColumn . ' = ?'
            );
            $historyCheck->execute([$historyValue]);

            if ((int) $historyCheck->fetchColumn() > 0) {
                $pdo->rollBack();
                header('Location: students.php?status=history_protected#students-list');
                exit;
            }
        }

        /* پیدا کردن ارتباط‌های دیتابیس */
        $schemaStmt = $pdo->query("
            SELECT
                TABLE_NAME,
                COLUMN_NAME,
                REFERENCED_TABLE_NAME,
                REFERENCED_COLUMN_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE CONSTRAINT_SCHEMA = DATABASE()
              AND REFERENCED_TABLE_NAME IN ('students', 'users')
        ");

        $relations = $schemaStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($relations as $relation) {

            $table = $relation['TABLE_NAME'];
            $column = $relation['COLUMN_NAME'];
            $referencedTable = $relation['REFERENCED_TABLE_NAME'];
            $referencedColumn = $relation['REFERENCED_COLUMN_NAME'];

            /* حذف جداگانه جدول‌های اصلی یا سوابقی که باید حفظ شوند */
            $protectedHistoryTables = array_keys($protectedStudentHistory);
            if (
                $table === 'students' ||
                $table === 'users' ||
                in_array($table, $protectedHistoryTables, true)
            ) {
                continue;
            }

            /* تعیین مقدار مرجع */
            if ($referencedTable === 'students') {

                if ($referencedColumn === 'id') {
                    $referencedValue = $studentId;
                } elseif ($referencedColumn === 'student_number') {
                    $referencedValue = $student['student_number'];
                } else {
                    continue;
                }

            } elseif ($referencedTable === 'users') {

                if ($referencedColumn === 'id') {
                    $referencedValue = $userId;
                } elseif ($referencedColumn === 'username') {
                    $referencedValue = $student['username'];
                } else {
                    continue;
                }

            } else {
                continue;
            }

            /* بررسی نام جدول و ستون */
            if (
                !preg_match('/^[a-zA-Z0-9_]+$/', $table) ||
                !preg_match('/^[a-zA-Z0-9_]+$/', $column)
            ) {
                continue;
            }

            $safeTable = '`' . $table . '`';
            $safeColumn = '`' . $column . '`';

            $deleteRelated = $pdo->prepare("
                DELETE FROM {$safeTable}
                WHERE {$safeColumn} = ?
            ");

            $deleteRelated->execute([
                $referencedValue
            ]);
        }

        /* حذف تاریخچه رمز */
        $deleteHistory = $pdo->prepare("
            DELETE FROM password_history
            WHERE user_id = ?
        ");

        $deleteHistory->execute([$userId]);

        /* حذف پرونده دانش‌آموز */
        $deleteStudent = $pdo->prepare("
            DELETE FROM students
            WHERE id = ?
              AND user_id = ?
        ");

        $deleteStudent->execute([
            $studentId,
            $userId
        ]);

        if ($deleteStudent->rowCount() !== 1) {
            throw new RuntimeException(
                'Student record could not be deleted.'
            );
        }

        /* حذف حساب کاربری */
        $deleteUser = $pdo->prepare("
            DELETE FROM users
            WHERE id = ?
              AND role = 'student'
        ");

        $deleteUser->execute([$userId]);

        if ($deleteUser->rowCount() !== 1) {
            throw new RuntimeException(
                'Student user account could not be deleted.'
            );
        }

        $pdo->commit();

        header(
            'Location: students.php?status=deleted#students-list'
        );

        exit;
    }

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Poodineh student action error: ' .
        $e->getMessage()
    );

    header('Location: students.php?status=delete_error');
    exit;
}