
<?php
$requiredRole = 'parent';
require_once __DIR__ . '/../includes/auth.php';


$userId = (int) $_SESSION['user_id'];

/* دریافت شناسه دانش‌آموز از آدرس */
$studentId = isset($_GET['id'])
    ? (int) $_GET['id']
    : 0;

if ($studentId <= 0) {
    http_response_code(400);
    exit('شناسه دانش‌آموز معتبر نیست.');
}

/* دریافت شناسه والد */
$parentStmt = $pdo->prepare(
    "SELECT id
     FROM parents
     WHERE user_id = ?
     LIMIT 1"
);

$parentStmt->execute([$userId]);

$parent = $parentStmt->fetch(PDO::FETCH_ASSOC);

if (!$parent) {
    http_response_code(403);
    exit('دسترسی به اطلاعات حساب والد امکان‌پذیر نیست.');
}

/*
 * دریافت اطلاعات دانش‌آموز
 * فقط در صورتی که به همین والد متصل باشد
 */
$studentStmt = $pdo->prepare(
    "SELECT
        s.id,
        s.class_id,
        s.student_number,
        s.birth_date,
        s.gender,
        sp.relationship,
        u.full_name,
        c.grade,
        c.class_name
     FROM student_parents sp
     INNER JOIN students s
        ON s.id = sp.student_id
     INNER JOIN users u
        ON u.id = s.user_id
     INNER JOIN classes c
        ON c.id = s.class_id
        AND c.is_active = 1
        AND c.grade IN (7, 8, 9)
     WHERE sp.parent_id = ?
     AND s.id = ?
     AND u.role = 'student'
     AND u.is_active = 1
     LIMIT 1"
);

$studentStmt->execute([
    $parent['id'],
    $studentId
]);

$student = $studentStmt->fetch(PDO::FETCH_ASSOC);

/* جلوگیری از مشاهده اطلاعات فرزند دیگران */
if (!$student) {
    // Avoid disclosing whether an unrelated student ID exists.
    http_response_code(404);
    exit('اطلاعات دانش‌آموز در دسترس نیست.');
}

/* دریافت خلاصه تحصیلی فقط پس از احراز مالکیت فرزند */
$recentGrades = [];
$recentHomeworks = [];
$homeworkSummary = ['total' => 0, 'pending' => 0, 'reviewed' => 0];

$gradeStmt = $pdo->prepare(
    "SELECT subject_name, assessment_title, grade, max_grade, term, created_at
     FROM student_grades
     WHERE student_id = ?
     ORDER BY created_at DESC, id DESC
     LIMIT 5"
);
$gradeStmt->execute([(int) $student['id']]);
$recentGrades = $gradeStmt->fetchAll(PDO::FETCH_ASSOC);

$homeworkSummaryStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN sub.id IS NULL THEN 1 ELSE 0 END) AS pending,
        SUM(CASE WHEN sub.status = 'reviewed' THEN 1 ELSE 0 END) AS reviewed
     FROM teacher_homework h
     LEFT JOIN student_homework_submissions sub
        ON sub.homework_id = h.id AND sub.student_id = ?
     WHERE h.class_id = ? AND h.is_active = 1"
);
$homeworkSummaryStmt->execute([
    (int) $student['id'],
    (int) $student['class_id']
]);
$summaryRow = $homeworkSummaryStmt->fetch(PDO::FETCH_ASSOC);
if ($summaryRow) {
    $homeworkSummary = [
        'total' => (int) $summaryRow['total'],
        'pending' => (int) $summaryRow['pending'],
        'reviewed' => (int) $summaryRow['reviewed']
    ];
}

$homeworkStmt = $pdo->prepare(
    "SELECT h.subject_name, h.title, h.due_at,
            sub.status AS submission_status,
            sub.grade AS submission_grade
     FROM teacher_homework h
     LEFT JOIN student_homework_submissions sub
        ON sub.homework_id = h.id AND sub.student_id = ?
     WHERE h.class_id = ? AND h.is_active = 1
     ORDER BY h.due_at ASC, h.created_at DESC
     LIMIT 5"
);
$homeworkStmt->execute([
    (int) $student['id'],
    (int) $student['class_id']
]);
$recentHomeworks = $homeworkStmt->fetchAll(PDO::FETCH_ASSOC);

$attendanceStmt = $pdo->prepare(
    "SELECT attendance_date, status
     FROM attendance_records
     WHERE student_id = ?
     ORDER BY attendance_date DESC, id DESC
     LIMIT 10"
);
$attendanceStmt->execute([
    (int) $student['id']
]);
$recentAttendance = $attendanceStmt->fetchAll(PDO::FETCH_ASSOC);


function parentStudentEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/* تبدیل اعداد به فارسی */
function parentStudentPersianNumber($number)
{
    return str_replace(
        ['0','1','2','3','4','5','6','7','8','9'],
        ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'],
        (string) $number
    );
}
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        اطلاعات دانش‌آموز | پودینه
    </title>

    <link
        rel="stylesheet"
        href="../assets/css/parent-dashboard.css"
    >

<link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>

<body class="classes-page">

    <div class="parent-dashboard">

        <header class="classes-header">

            <div>
                <h1>اطلاعات دانش‌آموز</h1>

                <p>
                    مشاهده اطلاعات فرزند در سامانه پودینه
                </p>
            </div>

            <a
                href="dashboard.php"
                class="classes-back"
            >
                بازگشت به پنل والدین
            </a>

        </header>

        <main>

            <section class="classes-panel">

                <h2>
                    <?php
                    echo htmlspecialchars(
                        $student['full_name'],
                        ENT_QUOTES,
                        'UTF-8'
                    );
                    ?>
                </h2>

                <div class="classes-list">

                    <div class="class-item">

                        <div class="student-info">

                            <strong>
                                مشخصات دانش‌آموز
                            </strong>

                            <div class="student-number">
                                شماره دانش‌آموزی:
                                <?php
                                echo htmlspecialchars(
                                    $student['student_number'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                );
                                ?>
                            </div>

                            <div class="student-number">
                                پایه:
                                <?php
                                echo parentStudentPersianNumber(
                                    $student['grade']
                                );
                                ?>
                            </div>

                            <div class="student-number">
                                کلاس:
                                <?php
                                echo htmlspecialchars(
                                    $student['class_name'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                );
                                ?>
                            </div>

                            <?php if (!empty($student['relationship'])): ?>

                                <div class="student-number">
                                    نسبت:
                                    <?php
                                    echo htmlspecialchars(
                                        $student['relationship'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );
                                    ?>
                                </div>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

                <section class="parent-academic-section">
                    <div class="parent-academic-heading">
                        <div><span>گزارش آموزشی</span><h3>وضعیت تحصیلی فرزند</h3></div>
                        <a href="grades.php?student_id=<?php echo (int) $student['id']; ?>">مشاهده همه نمرات</a>
                    </div>
                    <div class="parent-academic-stats">
                        <div class="parent-academic-stat"><span>نمرات اخیر</span><strong><?php echo parentStudentPersianNumber(count($recentGrades)); ?></strong></div>
                        <div class="parent-academic-stat"><span>تکالیف فعال</span><strong><?php echo parentStudentPersianNumber($homeworkSummary['total']); ?></strong></div>
                        <div class="parent-academic-stat"><span>در انتظار ارسال</span><strong><?php echo parentStudentPersianNumber($homeworkSummary['pending']); ?></strong></div>
                        <div class="parent-academic-stat"><span>بررسی‌شده</span><strong><?php echo parentStudentPersianNumber($homeworkSummary['reviewed']); ?></strong></div>
                    </div>
                    <div class="parent-academic-grid">
                        <div class="parent-academic-card">
                            <h4>آخرین نمرات</h4>
                            <?php if (empty($recentGrades)): ?>
                                <p class="parent-academic-empty">هنوز نمره‌ای برای این دانش‌آموز ثبت نشده است.</p>
                            <?php else: ?>
                                <div class="parent-academic-list">
                                    <?php foreach ($recentGrades as $grade): ?>
                                        <div class="parent-academic-row">
                                            <div><strong><?php echo parentStudentEscape($grade['subject_name']); ?></strong><span><?php echo parentStudentEscape($grade['assessment_title']); ?></span></div>
                                            <b><?php echo parentStudentEscape(parentStudentPersianNumber($grade['grade'])); ?> / <?php echo parentStudentEscape(parentStudentPersianNumber($grade['max_grade'])); ?></b>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="parent-academic-card">
                            <h4>آخرین تکالیف</h4>
                            <?php if (empty($recentHomeworks)): ?>
                                <p class="parent-academic-empty">در حال حاضر تکلیف فعالی برای کلاس ثبت نشده است.</p>
                            <?php else: ?>
                                <div class="parent-academic-list">
                                    <?php foreach ($recentHomeworks as $homework): ?>
                                        <?php
                                        if (empty($homework['submission_status'])) {
                                            $homeworkStatusLabel = 'ارسال نشده';
                                        } elseif ($homework['submission_status'] === 'reviewed') {
                                            $homeworkStatusLabel = 'بررسی شده';
                                        } elseif ($homework['submission_status'] === 'needs_revision') {
                                            $homeworkStatusLabel = 'نیازمند اصلاح';
                                        } else {
                                            $homeworkStatusLabel = 'ارسال شده';
                                        }
                                        ?>
                                        <div class="parent-academic-row homework-row">
                                            <div><strong><?php echo parentStudentEscape($homework['title']); ?></strong><span><?php echo parentStudentEscape($homework['subject_name']); ?></span></div>
                                            <small><?php echo parentStudentEscape($homeworkStatusLabel); ?></small>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="parent-academic-card">
                            <h4>سوابق حضور و غیاب</h4>
                            <?php if (empty($recentAttendance)): ?>
                                <p class="parent-academic-empty">هنوز سابقه‌ای برای حضور و غیاب ثبت نشده است.</p>
                            <?php else: ?>
                                <div class="parent-academic-list">
                                    <?php foreach ($recentAttendance as $attendance): ?>
                                        <?php
                                        $attendanceLabels = array(
                                            'present' => 'حاضر',
                                            'absent' => 'غایب',
                                            'late' => 'با تأخیر',
                                            'excused' => 'غیبت موجه'
                                        );
                                        $attendanceLabel = isset($attendanceLabels[$attendance['status']])
                                            ? $attendanceLabels[$attendance['status']]
                                            : 'نامشخص';
                                        ?>
                                        <div class="parent-academic-row homework-row">
                                            <div><strong><?php echo parentStudentEscape($attendanceLabel); ?></strong><span><?php echo parentStudentEscape(parentStudentPersianNumber($attendance['attendance_date'])); ?></span></div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>

            </section>

        </main>

    </div>

</body>
</html>
