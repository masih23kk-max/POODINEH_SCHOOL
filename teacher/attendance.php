<?php
$requiredRole = 'teacher';
require_once __DIR__ . '/../includes/auth.php';
date_default_timezone_set('Asia/Tehran');

$teacherId = (int) $_SESSION['user_id'];
if (empty($_SESSION['attendance_csrf'])) {
    $_SESSION['attendance_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['attendance_csrf'];

function attendanceEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
function attendancePersianNumber($value)
{
    return strtr((string) $value, array(
        '0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴',
        '5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹'
    ));
}

$today = date('Y-m-d');
$selectedDate = isset($_REQUEST['date']) && is_string($_REQUEST['date'])
    ? $_REQUEST['date'] : $today;
$dateObject = DateTime::createFromFormat('!Y-m-d', $selectedDate);
if (!$dateObject || $dateObject->format('Y-m-d') !== $selectedDate || $selectedDate > $today) {
    $selectedDate = $today;
}
$selectedClassId = isset($_REQUEST['class_id']) && is_scalar($_REQUEST['class_id'])
    ? (int) $_REQUEST['class_id'] : 0;
$message = '';
$messageType = '';
$classes = array();
$students = array();
$existingAttendance = array();

try {
    $classStmt = $pdo->prepare(
        "SELECT DISTINCT c.id, c.grade, c.class_name
         FROM teacher_assignments ta
         INNER JOIN classes c ON c.id = ta.class_id
         WHERE ta.teacher_id = ?
           AND c.is_active = 1
           AND c.grade IN (7, 8, 9)
         ORDER BY c.grade, c.class_name"
    );
    $classStmt->execute(array($teacherId));
    $classes = $classStmt->fetchAll(PDO::FETCH_ASSOC);

    $allowedClassIds = array();
    foreach ($classes as $classRow) {
        $allowedClassIds[] = (int) $classRow['id'];
    }

    if ($selectedClassId > 0 && !in_array($selectedClassId, $allowedClassIds, true)) {
        http_response_code(403);
        exit('این کلاس به شما اختصاص داده نشده است.');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $postedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
            ? $_POST['csrf_token'] : '';
        $postedStatuses = isset($_POST['attendance']) && is_array($_POST['attendance'])
            ? $_POST['attendance'] : array();

        if (!hash_equals($csrfToken, $postedToken)) {
            $message = 'درخواست معتبر نیست. صفحه را تازه‌سازی کنید.';
            $messageType = 'error';
        } elseif ($selectedClassId <= 0 || !in_array($selectedClassId, $allowedClassIds, true)) {
            $message = 'کلاس انتخاب‌شده معتبر نیست.';
            $messageType = 'error';
        } else {
            $rosterStmt = $pdo->prepare(
                "SELECT s.id
                 FROM students s
                 INNER JOIN users u ON u.id = s.user_id
                 WHERE s.class_id = ? AND u.role = 'student' AND u.is_active = 1
                 ORDER BY s.id"
            );
            $rosterStmt->execute(array($selectedClassId));
            $rosterIds = array_map('intval', $rosterStmt->fetchAll(PDO::FETCH_COLUMN));

            $allowedStatuses = array('present', 'absent', 'late', 'excused');
            $valid = count($rosterIds) > 0;
            foreach ($rosterIds as $rosterId) {
                if (!isset($postedStatuses[$rosterId]) ||
                    !is_string($postedStatuses[$rosterId]) ||
                    !in_array($postedStatuses[$rosterId], $allowedStatuses, true)) {
                    $valid = false;
                    break;
                }
            }

            if (!$valid) {
                $message = 'وضعیت حضور همه دانش‌آموزان باید مشخص شود.';
                $messageType = 'error';
            } else {
                $pdo->beginTransaction();
                try {
                    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
                    if ($driver === 'sqlite') {
                        $saveSql = "INSERT INTO attendance_records
                            (student_id, class_id, teacher_id, attendance_date, status)
                            VALUES (?, ?, ?, ?, ?)
                            ON CONFLICT(student_id, attendance_date) DO UPDATE SET
                                class_id = excluded.class_id,
                                teacher_id = excluded.teacher_id,
                                status = excluded.status,
                                updated_at = CURRENT_TIMESTAMP";
                    } else {
                        $saveSql = "INSERT INTO attendance_records
                            (student_id, class_id, teacher_id, attendance_date, status)
                            VALUES (?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE
                                class_id = VALUES(class_id),
                                teacher_id = VALUES(teacher_id),
                                status = VALUES(status),
                                updated_at = CURRENT_TIMESTAMP";
                    }
                    $saveStmt = $pdo->prepare($saveSql);
                    foreach ($rosterIds as $rosterId) {
                        $saveStmt->execute(array(
                            $rosterId,
                            $selectedClassId,
                            $teacherId,
                            $selectedDate,
                            $postedStatuses[$rosterId]
                        ));
                    }
                    $pdo->commit();
                    header('Location: attendance.php?class_id=' . $selectedClassId .
                        '&date=' . urlencode($selectedDate) . '&saved=1');
                    exit;
                } catch (Throwable $saveError) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $saveError;
                }
            }
        }
    }

    if ($selectedClassId > 0) {
        $studentStmt = $pdo->prepare(
            "SELECT s.id, s.student_number, u.full_name
             FROM students s
             INNER JOIN users u ON u.id = s.user_id
             WHERE s.class_id = ? AND u.role = 'student' AND u.is_active = 1
             ORDER BY u.full_name, s.id"
        );
        $studentStmt->execute(array($selectedClassId));
        $students = $studentStmt->fetchAll(PDO::FETCH_ASSOC);

        $recordStmt = $pdo->prepare(
            "SELECT student_id, status
             FROM attendance_records
             WHERE class_id = ? AND attendance_date = ?"
        );
        $recordStmt->execute(array($selectedClassId, $selectedDate));
        foreach ($recordStmt->fetchAll(PDO::FETCH_ASSOC) as $record) {
            $existingAttendance[(int) $record['student_id']] = $record['status'];
        }
    }
} catch (PDOException $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    exit('خطا در دریافت یا ذخیره اطلاعات حضور و غیاب.');
}

if (isset($_GET['saved']) && $_GET['saved'] === '1') {
    $message = 'حضور و غیاب با موفقیت ذخیره شد.';
    $messageType = 'success';
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>حضور و غیاب | پودینه</title>
    <link rel="stylesheet" href="../assets/css/main.css">
    <link rel="stylesheet" href="../assets/css/teacher-dashboard.css">
    <link rel="stylesheet" href="../assets/css/liquid-glass.css">
    <style>
        body{background:#11101b;color:#f4f1ff;font-family:Tahoma,Arial,sans-serif}
        .attendance-wrap{max-width:1100px;margin:36px auto;padding:24px}
        .attendance-head,.attendance-panel{background:#1c1a2a;border:1px solid rgba(169,154,255,.18);border-radius:20px;padding:22px;margin-bottom:18px}
        .attendance-head{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap}
        .attendance-head h1{margin:0 0 8px;font-size:23px}
        .attendance-head p{margin:0;color:#aaa6c3;line-height:1.8}
        .attendance-back{color:#b9adff;text-decoration:none}
        .attendance-filters{display:flex;gap:12px;align-items:end;flex-wrap:wrap}
        .attendance-filters label{display:grid;gap:8px;color:#c9c3e6;font-size:13px}
        .attendance-filters select,.attendance-filters input{min-height:42px;padding:8px 12px;border-radius:10px;border:1px solid rgba(169,154,255,.25);background:#11101b;color:#fff}
        .attendance-button{min-height:42px;padding:9px 18px;border:0;border-radius:10px;background:#a99aff;color:#171326;font-weight:bold;cursor:pointer}
        .attendance-message{padding:12px 16px;border-radius:12px;margin:14px 0}
        .attendance-message.success{background:rgba(125,224,192,.12);color:#7de0c0}
        .attendance-message.error{background:rgba(255,120,140,.12);color:#ffb17d}
        .attendance-table-wrap{overflow-x:auto}
        .attendance-table{width:100%;border-collapse:collapse;min-width:600px}
        .attendance-table th,.attendance-table td{padding:13px 10px;border-bottom:1px solid rgba(255,255,255,.07);text-align:right}
        .attendance-table th{color:#b9adff;font-size:13px}
        .attendance-table td{font-size:13px}
        .attendance-table select{min-width:130px;padding:8px;border-radius:9px;background:#11101b;color:#fff;border:1px solid rgba(169,154,255,.25)}
        .attendance-empty{padding:24px;text-align:center;color:#aaa6c3;line-height:2}
        @media(max-width:600px){.attendance-wrap{padding:12px;margin:16px auto}.attendance-head,.attendance-panel{padding:16px}}
    </style>
</head>
<body>
<div class="attendance-wrap">
    <header class="attendance-head">
        <div><h1>ثبت حضور و غیاب</h1><p>وضعیت دانش‌آموزان کلاس‌های تخصیص‌یافته را ثبت کنید.</p></div>
        <a class="attendance-back" href="dashboard.php">بازگشت به داشبورد ←</a>
    </header>

    <?php if ($message !== ''): ?>
        <div class="attendance-message <?php echo attendanceEscape($messageType); ?>"><?php echo attendanceEscape($message); ?></div>
    <?php endif; ?>

    <section class="attendance-panel">
        <form class="attendance-filters" method="get">
            <label>کلاس
                <select name="class_id" required>
                    <option value="">انتخاب کلاس</option>
                    <?php foreach ($classes as $classRow): ?>
                        <option value="<?php echo (int) $classRow['id']; ?>" <?php echo $selectedClassId === (int) $classRow['id'] ? 'selected' : ''; ?>>
                            پایه <?php echo attendancePersianNumber($classRow['grade']); ?> - <?php echo attendanceEscape($classRow['class_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>تاریخ
                <input type="date" name="date" value="<?php echo attendanceEscape($selectedDate); ?>" max="<?php echo attendanceEscape($today); ?>" required>
            </label>
            <button class="attendance-button" type="submit">نمایش فهرست</button>
        </form>
    </section>

    <?php if ($selectedClassId > 0): ?>
        <section class="attendance-panel">
            <?php if (empty($students)): ?>
                <div class="attendance-empty">دانش‌آموز فعالی در این کلاس ثبت نشده است.</div>
            <?php else: ?>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?php echo attendanceEscape($csrfToken); ?>">
                    <input type="hidden" name="class_id" value="<?php echo $selectedClassId; ?>">
                    <input type="hidden" name="date" value="<?php echo attendanceEscape($selectedDate); ?>">
                    <div class="attendance-table-wrap">
                        <table class="attendance-table">
                            <thead><tr><th>دانش‌آموز</th><th>شماره دانش‌آموزی</th><th>وضعیت حضور</th></tr></thead>
                            <tbody>
                            <?php foreach ($students as $student): ?>
                                <?php $currentStatus = isset($existingAttendance[(int) $student['id']]) ? $existingAttendance[(int) $student['id']] : 'present'; ?>
                                <tr>
                                    <td><?php echo attendanceEscape($student['full_name']); ?></td>
                                    <td><?php echo attendanceEscape($student['student_number'] ?: '—'); ?></td>
                                    <td>
                                        <select name="attendance[<?php echo (int) $student['id']; ?>]" required>
                                            <option value="present" <?php echo $currentStatus === 'present' ? 'selected' : ''; ?>>حاضر</option>
                                            <option value="absent" <?php echo $currentStatus === 'absent' ? 'selected' : ''; ?>>غایب</option>
                                            <option value="late" <?php echo $currentStatus === 'late' ? 'selected' : ''; ?>>با تأخیر</option>
                                            <option value="excused" <?php echo $currentStatus === 'excused' ? 'selected' : ''; ?>>غیبت موجه</option>
                                        </select>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <button class="attendance-button" type="submit" style="margin-top:18px">ذخیره حضور و غیاب</button>
                </form>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <section class="attendance-panel"><div class="attendance-empty">برای شروع، کلاس و تاریخ موردنظر را انتخاب کنید.</div></section>
    <?php endif; ?>
</div>
</body>
</html>
