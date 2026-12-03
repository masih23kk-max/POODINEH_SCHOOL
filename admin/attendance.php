<?php
$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth.php';
date_default_timezone_set('Asia/Tehran');

function adminAttendanceEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
function adminAttendancePersianNumber($value)
{
    return strtr((string) $value, array(
        '0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴',
        '5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹'
    ));
}

$today = date('Y-m-d');
$selectedDate = isset($_GET['date']) && is_string($_GET['date']) ? $_GET['date'] : $today;
$dateObject = DateTime::createFromFormat('!Y-m-d', $selectedDate);
if (!$dateObject || $dateObject->format('Y-m-d') !== $selectedDate || $selectedDate > $today) {
    $selectedDate = $today;
}
$selectedClassId = isset($_GET['class_id']) && is_scalar($_GET['class_id']) ? (int) $_GET['class_id'] : 0;
$classes = array();
$summary = array('present'=>0, 'absent'=>0, 'late'=>0, 'excused'=>0);
$records = array();
$errorMessage = '';

try {
    $classesStmt = $pdo->query(
        "SELECT id, grade, class_name
         FROM classes
         WHERE is_active = 1 AND grade IN (7, 8, 9)
         ORDER BY grade, class_name"
    );
    $classes = $classesStmt->fetchAll(PDO::FETCH_ASSOC);
    $validClassIds = array_map('intval', array_column($classes, 'id'));
    if ($selectedClassId > 0 && !in_array($selectedClassId, $validClassIds, true)) {
        http_response_code(400);
        exit('کلاس انتخاب‌شده معتبر نیست.');
    }

    $where = 'ar.attendance_date = ?';
    $params = array($selectedDate);
    if ($selectedClassId > 0) {
        $where .= ' AND ar.class_id = ?';
        $params[] = $selectedClassId;
    }

    $summaryStmt = $pdo->prepare(
        "SELECT ar.status, COUNT(*) AS total
         FROM attendance_records ar
         INNER JOIN students s ON s.id = ar.student_id
         INNER JOIN users u ON u.id = s.user_id AND u.role = 'student'
         INNER JOIN classes c ON c.id = ar.class_id
         WHERE " . $where . "
         GROUP BY ar.status"
    );
    $summaryStmt->execute($params);
    foreach ($summaryStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (array_key_exists($row['status'], $summary)) {
            $summary[$row['status']] = (int) $row['total'];
        }
    }

    $recordsStmt = $pdo->prepare(
        "SELECT ar.attendance_date, ar.status, ar.note,
                u.full_name AS student_name, s.student_number,
                c.grade, c.class_name, teacher.full_name AS teacher_name
         FROM attendance_records ar
         INNER JOIN students s ON s.id = ar.student_id
         INNER JOIN users u ON u.id = s.user_id AND u.role = 'student'
         INNER JOIN classes c ON c.id = ar.class_id
         INNER JOIN users teacher ON teacher.id = ar.teacher_id AND teacher.role = 'teacher'
         WHERE " . $where . "
         ORDER BY c.grade, c.class_name, u.full_name
         LIMIT 100"
    );
    $recordsStmt->execute($params);
    $records = $recordsStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $error) {
    http_response_code(500);
    $errorMessage = 'دریافت گزارش حضور و غیاب ممکن نشد. ساختار دیتابیس را بررسی کنید.';
}

$statusLabels = array(
    'present' => 'حاضر',
    'absent' => 'غایب',
    'late' => 'با تأخیر',
    'excused' => 'غیبت موجه'
);
$totalRecords = array_sum($summary);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>گزارش حضور و غیاب | پودینه</title>
    <link rel="stylesheet" href="../assets/css/main.css">
    <link rel="stylesheet" href="../assets/css/admin-dashboard.css">
    <link rel="stylesheet" href="../assets/css/liquid-glass.css">
    <style>
        body{margin:0;min-height:100vh;background:#11101b;color:#f4f1ff;font-family:Tahoma,Arial,sans-serif}
        .admin-attendance{max-width:1250px;margin:32px auto;padding:20px}
        .aa-head,.aa-panel{background:#1c1a2a;border:1px solid rgba(169,154,255,.18);border-radius:20px;padding:22px;margin-bottom:18px}
        .aa-head{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap}
        .aa-head h1{margin:0 0 8px;font-size:23px}.aa-head p{margin:0;color:#aaa6c3;line-height:1.8}
        .aa-back{color:#b9adff;text-decoration:none}
        .aa-filters{display:flex;align-items:end;gap:12px;flex-wrap:wrap}
        .aa-filters label{display:grid;gap:8px;color:#c9c3e6;font-size:13px}
        .aa-filters select,.aa-filters input{min-height:42px;padding:8px 12px;border-radius:10px;border:1px solid rgba(169,154,255,.25);background:#11101b;color:#fff}
        .aa-button{min-height:42px;padding:9px 18px;border:0;border-radius:10px;background:#a99aff;color:#171326;font-weight:bold;cursor:pointer}
        .aa-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
        .aa-stat{padding:17px;border-radius:15px;background:#11101b;border:1px solid rgba(255,255,255,.06)}
        .aa-stat span{display:block;color:#aaa6c3;font-size:13px}.aa-stat strong{display:block;margin-top:9px;font-size:25px}
        .aa-stat.present strong{color:#7de0c0}.aa-stat.absent strong{color:#ff8b9c}.aa-stat.late strong{color:#ffb17d}.aa-stat.excused strong{color:#82c9ff}
        .aa-table-wrap{overflow-x:auto}.aa-table{width:100%;border-collapse:collapse;min-width:760px}
        .aa-table th,.aa-table td{padding:13px 10px;text-align:right;border-bottom:1px solid rgba(255,255,255,.07);font-size:13px}
        .aa-table th{color:#b9adff}.aa-muted{color:#aaa6c3}.aa-empty{text-align:center;padding:28px;color:#aaa6c3}
        .aa-message{padding:13px;border-radius:12px;background:rgba(255,177,125,.12);color:#ffb17d}
        @media(max-width:760px){.aa-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.admin-attendance{padding:12px;margin:16px auto}.aa-head,.aa-panel{padding:16px}}
    </style>
</head>
<body>
<main class="admin-attendance">
    <header class="aa-head">
        <div><h1>گزارش حضور و غیاب</h1><p>مشاهده وضعیت ثبت‌شده دانش‌آموزان در کلاس‌های پایه هفتم تا نهم</p></div>
        <a class="aa-back" href="dashboard.php">بازگشت به داشبورد ←</a>
    </header>

    <?php if ($errorMessage !== ''): ?>
        <div class="aa-message"><?php echo adminAttendanceEscape($errorMessage); ?></div>
    <?php else: ?>
        <section class="aa-panel">
            <form method="get" class="aa-filters">
                <label>تاریخ
                    <input type="date" name="date" value="<?php echo adminAttendanceEscape($selectedDate); ?>" max="<?php echo adminAttendanceEscape($today); ?>">
                </label>
                <label>کلاس
                    <select name="class_id">
                        <option value="0">همه کلاس‌ها</option>
                        <?php foreach ($classes as $class): ?>
                            <option value="<?php echo (int) $class['id']; ?>" <?php echo $selectedClassId === (int) $class['id'] ? 'selected' : ''; ?>>
                                پایه <?php echo adminAttendancePersianNumber($class['grade']); ?> - <?php echo adminAttendanceEscape($class['class_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button class="aa-button" type="submit">نمایش گزارش</button>
            </form>
        </section>

        <section class="aa-panel">
            <div class="aa-stats">
                <div class="aa-stat present"><span>حاضر</span><strong><?php echo adminAttendancePersianNumber($summary['present']); ?></strong></div>
                <div class="aa-stat absent"><span>غایب</span><strong><?php echo adminAttendancePersianNumber($summary['absent']); ?></strong></div>
                <div class="aa-stat late"><span>با تأخیر</span><strong><?php echo adminAttendancePersianNumber($summary['late']); ?></strong></div>
                <div class="aa-stat excused"><span>غیبت موجه</span><strong><?php echo adminAttendancePersianNumber($summary['excused']); ?></strong></div>
            </div>
            <p class="aa-muted">مجموع رکوردهای ثبت‌شده: <?php echo adminAttendancePersianNumber($totalRecords); ?></p>
        </section>

        <section class="aa-panel">
            <h2>جزئیات ثبت‌ها</h2>
            <?php if (empty($records)): ?>
                <div class="aa-empty">برای این تاریخ و فیلتر انتخاب‌شده، رکوردی ثبت نشده است.</div>
            <?php else: ?>
                <div class="aa-table-wrap">
                    <table class="aa-table">
                        <thead><tr><th>دانش‌آموز</th><th>کلاس</th><th>شماره دانش‌آموزی</th><th>وضعیت</th><th>ثبت‌کننده</th></tr></thead>
                        <tbody>
                        <?php foreach ($records as $record): ?>
                            <tr>
                                <td><?php echo adminAttendanceEscape($record['student_name']); ?></td>
                                <td>پایه <?php echo adminAttendancePersianNumber($record['grade']); ?> - <?php echo adminAttendanceEscape($record['class_name']); ?></td>
                                <td><?php echo adminAttendanceEscape($record['student_number'] ?: '—'); ?></td>
                                <td><?php echo adminAttendanceEscape(isset($statusLabels[$record['status']]) ? $statusLabels[$record['status']] : 'نامشخص'); ?></td>
                                <td><?php echo adminAttendanceEscape($record['teacher_name']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($totalRecords > count($records)): ?>
                    <p class="aa-muted">برای سبک ماندن صفحه، حداکثر ۱۰۰ رکورد نمایش داده می‌شود؛ آمار بالا کل رکوردها را در بر می‌گیرد.</p>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
