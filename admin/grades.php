
<?php
$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

date_default_timezone_set('Asia/Tehran');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$errorMessage = '';
$successMessage = '';

/* -------------------- توابع کمکی -------------------- */

function gradesEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function gradesRedirect($url)
{
    header('Location: ' . $url);
    exit;
}

function gradesNormalizeNumber($value)
{
    $value = trim((string) $value);
    $value = str_replace(',', '.', $value);

    return $value;
}

function gradesValidNumber($value)
{
    return $value !== '' && is_numeric($value);
}

/* -------------------- توکن امنیتی -------------------- */

if (empty($_SESSION['grades_csrf'])) {
    $_SESSION['grades_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['grades_csrf'];

/* -------------------- پیام‌های انتقالی -------------------- */

if (isset($_SESSION['grades_flash'])) {
    $flash = $_SESSION['grades_flash'];

    if (isset($flash['type'], $flash['message'])) {
        if ($flash['type'] === 'success') {
            $successMessage = $flash['message'];
        } else {
            $errorMessage = $flash['message'];
        }
    }

    unset($_SESSION['grades_flash']);
}

/* -------------------- پردازش فرم‌ها -------------------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $postedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (!hash_equals($csrfToken, $postedToken)) {

        $errorMessage = 'درخواست نامعتبر است. صفحه را تازه‌سازی کنید.';

    } else {

        $action = isset($_POST['action'])
            ? (string) $_POST['action']
            : '';

        $gradeId = isset($_POST['grade_id'])
            ? (int) $_POST['grade_id']
            : 0;

        try {

            /* ---------- ثبت یا ویرایش نمره ---------- */

            if ($action === 'save') {

                $studentId = isset($_POST['student_id'])
                    ? (int) $_POST['student_id']
                    : 0;

                $subjectName = isset($_POST['subject_name'])
                    ? trim((string) $_POST['subject_name'])
                    : '';

                $assessmentTitle = isset($_POST['assessment_title'])
                    ? trim((string) $_POST['assessment_title'])
                    : '';

                $gradeValue = isset($_POST['grade'])
                    ? gradesNormalizeNumber($_POST['grade'])
                    : '';

                $maxGradeValue = isset($_POST['max_grade'])
                    ? gradesNormalizeNumber($_POST['max_grade'])
                    : '20';

                $term = isset($_POST['term'])
                    ? trim((string) $_POST['term'])
                    : '';

                $description = isset($_POST['description'])
                    ? trim((string) $_POST['description'])
                    : '';

                $validTerms = [
                    '',
                    'نوبت اول',
                    'نوبت دوم',
                    'مستمر'
                ];

                if (
                    $studentId <= 0 ||
                    $subjectName === '' ||
                    $assessmentTitle === '' ||
                    !gradesValidNumber($gradeValue) ||
                    !gradesValidNumber($maxGradeValue)
                ) {
                    throw new Exception(
                        'لطفاً اطلاعات ضروری را به‌درستی وارد کنید.'
                    );
                }

                if (
                    mb_strlen($subjectName, 'UTF-8') > 100 ||
                    mb_strlen($assessmentTitle, 'UTF-8') > 150
                ) {
                    throw new Exception(
                        'نام درس یا عنوان ارزیابی بیش از حد طولانی است.'
                    );
                }

                if (
                    !in_array($term, $validTerms, true)
                ) {
                    throw new Exception(
                        'نوبت تحصیلی انتخاب‌شده معتبر نیست.'
                    );
                }

                $gradeNumber = (float) $gradeValue;
                $maxGradeNumber = (float) $maxGradeValue;

                if (
                    $maxGradeNumber <= 0 ||
                    $maxGradeNumber > 999.99 ||
                    $gradeNumber < 0 ||
                    $gradeNumber > $maxGradeNumber
                ) {
                    throw new Exception(
                        'نمره باید بین صفر و نمره کامل باشد.'
                    );
                }

                /* بررسی فعال بودن دانش‌آموز */

                $studentCheck = $pdo->prepare(
                    "SELECT s.id
                     FROM students s
                     INNER JOIN users u ON u.id = s.user_id
                     INNER JOIN classes c ON c.id = s.class_id
                     WHERE s.id = ?
                       AND u.role = 'student'
                       AND u.is_active = 1
                       AND c.is_active = 1
                       AND c.grade IN (7, 8, 9)
                     LIMIT 1"
                );

                $studentCheck->execute([$studentId]);

                if (!$studentCheck->fetch(PDO::FETCH_ASSOC)) {
                    throw new Exception(
                        'دانش‌آموز انتخاب‌شده فعال یا معتبر نیست.'
                    );
                }

                if ($gradeId > 0) {

                    /* بررسی وجود نمره برای ویرایش */

                    $existingGrade = $pdo->prepare(
                        "SELECT g.id
                         FROM student_grades g
                         INNER JOIN students s ON s.id = g.student_id
                         INNER JOIN users u ON u.id = s.user_id
                         INNER JOIN classes c ON c.id = s.class_id
                         WHERE g.id = ?
                           AND u.role = 'student'
                           AND u.is_active = 1
                           AND c.is_active = 1
                           AND c.grade IN (7, 8, 9)
                         LIMIT 1"
                    );

                    $existingGrade->execute([$gradeId]);

                    if (!$existingGrade->fetch(PDO::FETCH_ASSOC)) {
                        throw new Exception(
                            'نمره موردنظر برای ویرایش پیدا نشد.'
                        );
                    }

                    $updateStmt = $pdo->prepare(
                        "UPDATE student_grades
                         SET
                            student_id = :student_id,
                            subject_name = :subject_name,
                            assessment_title = :assessment_title,
                            grade = :grade,
                            max_grade = :max_grade,
                            term = :term,
                            description = :description
                         WHERE id = :id"
                    );

                    $updateStmt->execute([
                        ':student_id' => $studentId,
                        ':subject_name' => $subjectName,
                        ':assessment_title' => $assessmentTitle,
                        ':grade' => $gradeNumber,
                        ':max_grade' => $maxGradeNumber,
                        ':term' => $term !== '' ? $term : null,
                        ':description' => $description !== ''
                            ? $description
                            : null,
                        ':id' => $gradeId
                    ]);

                    $_SESSION['grades_flash'] = [
                        'type' => 'success',
                        'message' => 'نمره با موفقیت ویرایش شد.'
                    ];

                } else {

                    $insertStmt = $pdo->prepare(
                        "INSERT INTO student_grades (
                            student_id,
                            subject_name,
                            assessment_title,
                            grade,
                            max_grade,
                            term,
                            description,
                            created_by
                         ) VALUES (
                            :student_id,
                            :subject_name,
                            :assessment_title,
                            :grade,
                            :max_grade,
                            :term,
                            :description,
                            :created_by
                         )"
                    );

                    $insertStmt->execute([
                        ':student_id' => $studentId,
                        ':subject_name' => $subjectName,
                        ':assessment_title' => $assessmentTitle,
                        ':grade' => $gradeNumber,
                        ':max_grade' => $maxGradeNumber,
                        ':term' => $term !== '' ? $term : null,
                        ':description' => $description !== ''
                            ? $description
                            : null,
                        ':created_by' => (int) $_SESSION['user_id']
                    ]);

                    $_SESSION['grades_flash'] = [
                        'type' => 'success',
                        'message' => 'نمره با موفقیت ثبت شد.'
                    ];
                }

                gradesRedirect('grades.php');

            /* ---------- حذف نمره ---------- */

            } elseif ($action === 'delete') {

                if ($gradeId <= 0) {
                    throw new Exception(
                        'شناسه نمره برای حذف معتبر نیست.'
                    );
                }

                $deleteStmt = $pdo->prepare(
                    "DELETE FROM student_grades
                     WHERE id = ?
                       AND student_id IN (
                           SELECT s.id
                           FROM students s
                           INNER JOIN users u ON u.id = s.user_id
                           INNER JOIN classes c ON c.id = s.class_id
                           WHERE u.role = 'student'
                             AND u.is_active = 1
                             AND c.is_active = 1
                             AND c.grade IN (7, 8, 9)
                       )"
                );

                $deleteStmt->execute([$gradeId]);

                if ($deleteStmt->rowCount() > 0) {
                    $_SESSION['grades_flash'] = [
                        'type' => 'success',
                        'message' => 'نمره با موفقیت حذف شد.'
                    ];
                } else {
                    $_SESSION['grades_flash'] = [
                        'type' => 'error',
                        'message' => 'نمره موردنظر پیدا نشد.'
                    ];
                }

                gradesRedirect('grades.php');

            } else {

                throw new Exception(
                    'عملیات درخواستی معتبر نیست.'
                );
            }

        } catch (PDOException $e) {

            $errorMessage = 'خطای دیتابیس رخ داد. اطلاعات واردشده را بررسی کنید.';

        } catch (Exception $e) {

            $errorMessage = $e->getMessage();
        }
    }
}

/* -------------------- فیلترها -------------------- */

$search = isset($_GET['q'])
    ? trim((string) $_GET['q'])
    : '';

$classId = isset($_GET['class_id'])
    ? (int) $_GET['class_id']
    : 0;

$subjectFilter = isset($_GET['subject'])
    ? trim((string) $_GET['subject'])
    : '';

$termFilter = isset($_GET['term'])
    ? trim((string) $_GET['term'])
    : '';

$page = isset($_GET['page'])
    ? max(1, (int) $_GET['page'])
    : 1;

$perPage = 20;
$offset = ($page - 1) * $perPage;

/* -------------------- کلاس‌ها -------------------- */

$classes = [];

try {
    $classesStmt = $pdo->query(
        "SELECT id, grade, class_name
         FROM classes
         WHERE is_active = 1
           AND grade IN (7, 8, 9)
         ORDER BY grade, class_name"
    );

    $classes = $classesStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $errorMessage = 'دریافت فهرست کلاس‌ها انجام نشد.';
}

/* -------------------- دانش‌آموزان فعال -------------------- */

$students = [];

try {
    $studentsStmt = $pdo->query(
        "SELECT
            s.id,
            s.student_number,
            u.username,
            u.full_name,
            c.grade,
            c.class_name
         FROM students s
         INNER JOIN users u ON u.id = s.user_id
         INNER JOIN classes c ON c.id = s.class_id
         WHERE u.role = 'student'
           AND u.is_active = 1
           AND c.is_active = 1
           AND c.grade IN (7, 8, 9)
         ORDER BY c.grade, c.class_name, u.full_name"
    );

    $students = $studentsStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $errorMessage = 'دریافت فهرست دانش‌آموزان انجام نشد.';
}

/* -------------------- اطلاعات نمره برای ویرایش -------------------- */

$editGrade = null;

if (isset($_GET['edit'])) {

    $editId = (int) $_GET['edit'];

    if ($editId > 0) {

        try {
            $editStmt = $pdo->prepare(
                "SELECT g.*
                 FROM student_grades g
                 INNER JOIN students s ON s.id = g.student_id
                 INNER JOIN users u ON u.id = s.user_id
                 INNER JOIN classes c ON c.id = s.class_id
                 WHERE g.id = ?
                   AND u.role = 'student'
                   AND u.is_active = 1
                   AND c.is_active = 1
                   AND c.grade IN (7, 8, 9)
                 LIMIT 1"
            );

            $editStmt->execute([$editId]);

            $editGrade = $editStmt->fetch(PDO::FETCH_ASSOC);

            if (!$editGrade) {
                $errorMessage = 'نمره موردنظر برای ویرایش پیدا نشد.';
            }

        } catch (PDOException $e) {
            $errorMessage = 'دریافت اطلاعات نمره انجام نشد.';
        }
    }
}

/* -------------------- ساخت شرط جست‌وجو -------------------- */

$where = [
    "u.role = 'student'",
    'u.is_active = 1',
    'c.is_active = 1',
    'c.grade IN (7, 8, 9)'
];
$params = [];

if ($search !== '') {

    $where[] = "(
        u.full_name LIKE :search_name
        OR u.username LIKE :search_username
        OR CAST(s.student_number AS CHAR) LIKE :search_number
        OR g.assessment_title LIKE :search_title
    )";

    $searchLike = '%' . $search . '%';

    $params[':search_name'] = $searchLike;
    $params[':search_username'] = $searchLike;
    $params[':search_number'] = $searchLike;
    $params[':search_title'] = $searchLike;
}

if ($classId > 0) {
    $where[] = "s.class_id = :class_id";
    $params[':class_id'] = $classId;
}

if ($subjectFilter !== '') {
    $where[] = "g.subject_name = :subject_name";
    $params[':subject_name'] = $subjectFilter;
}

if ($termFilter !== '') {
    $where[] = "g.term = :term";
    $params[':term'] = $termFilter;
}

$whereSql = count($where) > 0
    ? ' WHERE ' . implode(' AND ', $where)
    : '';

/* -------------------- فهرست درس‌ها -------------------- */

$subjects = [];

try {
    $subjectsStmt = $pdo->query(
        "SELECT DISTINCT g.subject_name
         FROM student_grades g
         INNER JOIN students s ON s.id = g.student_id
         INNER JOIN users u ON u.id = s.user_id
         INNER JOIN classes c ON c.id = s.class_id
         WHERE g.subject_name <> ''
           AND u.role = 'student'
           AND u.is_active = 1
           AND c.is_active = 1
           AND c.grade IN (7, 8, 9)
         ORDER BY g.subject_name"
    );

    $subjects = $subjectsStmt->fetchAll(PDO::FETCH_COLUMN);

} catch (PDOException $e) {
    $subjects = [];
}

/* -------------------- شمارش و میانگین -------------------- */

$totalRecords = 0;
$totalPages = 1;
$averageGrade = null;

try {

    $countSql =
        "SELECT COUNT(*)
         FROM student_grades g
         INNER JOIN students s ON s.id = g.student_id
         INNER JOIN users u ON u.id = s.user_id
         INNER JOIN classes c ON c.id = s.class_id"
        . $whereSql;

    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);

    $totalRecords = (int) $countStmt->fetchColumn();

    $totalPages = max(
        1,
        (int) ceil($totalRecords / $perPage)
    );

    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    $averageSql =
        "SELECT AVG(
            (g.grade / g.max_grade) * 20
         )
         FROM student_grades g
         INNER JOIN students s ON s.id = g.student_id
         INNER JOIN users u ON u.id = s.user_id
         INNER JOIN classes c ON c.id = s.class_id"
        . $whereSql;

    $averageStmt = $pdo->prepare($averageSql);
    $averageStmt->execute($params);

    $averageResult = $averageStmt->fetchColumn();

    if ($averageResult !== false && $averageResult !== null) {
        $averageGrade = round((float) $averageResult, 2);
    }

} catch (PDOException $e) {
    $errorMessage = 'محاسبه آمار نمرات انجام نشد.';
}

/* -------------------- دریافت نمرات -------------------- */

$grades = [];

try {

    $gradesSql =
        "SELECT
            g.id,
            g.student_id,
            g.subject_name,
            g.assessment_title,
            g.grade,
            g.max_grade,
            g.term,
            g.description,
            g.created_at,
            u.full_name,
            u.username,
            s.student_number,
            s.class_id,
            c.grade AS class_grade,
            c.class_name
         FROM student_grades g
         INNER JOIN students s ON s.id = g.student_id
         INNER JOIN users u ON u.id = s.user_id
         INNER JOIN classes c ON c.id = s.class_id"
        . $whereSql
        . " ORDER BY g.created_at DESC, g.id DESC
            LIMIT " . (int) $perPage . "
            OFFSET " . (int) $offset;

    $gradesStmt = $pdo->prepare($gradesSql);
    $gradesStmt->execute($params);

    $grades = $gradesStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $errorMessage = 'دریافت لیست نمرات انجام نشد.';
}

/* -------------------- لینک صفحه‌بندی -------------------- */

$queryParams = $_GET;
unset($queryParams['page']);

function gradesPageUrl($pageNumber, $queryParams)
{
    $queryParams['page'] = $pageNumber;

    return 'grades.php?' . http_build_query($queryParams);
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

    <title>مدیریت نمرات | پودینه</title>

    <link
        rel="stylesheet"
        href="../assets/css/admin-grades.css"
    >

    <style>
        body {
            background: #11101b;
            color: #f3f0ff;
            font-family: Tahoma, Arial, sans-serif;
        }

        .grades-container {
            width: min(1200px, 94%);
            margin: 35px auto;
        }

        .grades-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        .grades-label {
            color: #a99aff;
            font-size: 13px;
        }

        .grades-header h1 {
            margin: 10px 0;
            font-size: 26px;
        }

        .grades-header p {
            color: #aaa5c4;
            margin: 0;
        }

        .grades-back,
        .grades-button {
            display: inline-block;
            border: 0;
            border-radius: 12px;
            padding: 12px 18px;
            text-decoration: none;
            cursor: pointer;
            font-size: 13px;
            font-family: inherit;
        }

        .grades-back {
            background: #28243b;
            color: #dcd5ff;
        }

        .grades-panel {
            background: #1c1a2a;
            border: 1px solid #302b47;
            border-radius: 20px;
            padding: 24px;
            margin-bottom: 24px;
        }

        .grades-panel h2 {
            margin-top: 0;
            font-size: 19px;
        }

        .grades-message {
            padding: 13px 16px;
            border-radius: 12px;
            margin-bottom: 18px;
            font-size: 13px;
        }

        .grades-message.error {
            background: rgba(255, 100, 120, .12);
            color: #ff9eae;
            border: 1px solid rgba(255, 100, 120, .25);
        }

        .grades-message.success {
            background: rgba(125, 224, 192, .12);
            color: #7de0c0;
            border: 1px solid rgba(125, 224, 192, .25);
        }

        .grades-form-grid,
        .grades-filter-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .grades-field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .grades-field.full {
            grid-column: 1 / -1;
        }

        .grades-field label {
            color: #c9c4df;
            font-size: 13px;
        }

        .grades-field input,
        .grades-field select,
        .grades-field textarea {
            width: 100%;
            box-sizing: border-box;
            background: #13121f;
            color: #f3f0ff;
            border: 1px solid #38334f;
            border-radius: 11px;
            padding: 12px;
            font-family: inherit;
            font-size: 13px;
            outline: none;
        }

        .grades-field input:focus,
        .grades-field select:focus,
        .grades-field textarea:focus {
            border-color: #a99aff;
            box-shadow: 0 0 0 3px rgba(169, 154, 255, .1);
        }

        .grades-submit {
            margin-top: 20px;
            background: #a99aff;
            color: #171322;
            border: 0;
            border-radius: 12px;
            padding: 13px 25px;
            font-family: inherit;
            font-weight: bold;
            cursor: pointer;
        }

        .grades-cancel {
            display: inline-block;
            margin-right: 10px;
            color: #bcb5d8;
            text-decoration: none;
            font-size: 13px;
        }

        .grades-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 15px;
            margin-bottom: 24px;
        }

        .grades-stat {
            background: #1c1a2a;
            border: 1px solid #302b47;
            border-radius: 16px;
            padding: 18px;
        }

        .grades-stat span {
            display: block;
            color: #aaa5c4;
            font-size: 12px;
            margin-bottom: 10px;
        }

        .grades-stat strong {
            font-size: 24px;
            color: #7de0c0;
        }

        .grades-table-wrap {
            overflow-x: auto;
        }

        .grades-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        .grades-table th,
        .grades-table td {
            padding: 14px 12px;
            text-align: right;
            border-bottom: 1px solid #302b47;
            font-size: 12px;
        }

        .grades-table th {
            color: #aaa5c4;
            font-weight: normal;
        }

        .grades-table td {
            color: #e7e2fa;
        }

        .grades-table small {
            display: block;
            color: #9993b5;
            margin-top: 5px;
        }

        .grade-value {
            color: #7de0c0;
            font-weight: bold;
        }

        .grades-action {
            display: inline-block;
            padding: 7px 10px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 11px;
            border: 0;
            cursor: pointer;
            font-family: inherit;
        }

        .grades-edit {
            background: rgba(130, 201, 255, .12);
            color: #82c9ff;
        }

        .grades-delete {
            background: rgba(255, 100, 120, .12);
            color: #ff9eae;
        }

        .grades-pagination {
            display: flex;
            justify-content: center;
            gap: 8px;
            flex-wrap: wrap;
            margin-top: 22px;
        }

        .grades-pagination a,
        .grades-pagination span {
            padding: 9px 13px;
            border-radius: 9px;
            background: #28243b;
            color: #dcd5ff;
            text-decoration: none;
            font-size: 12px;
        }

        .grades-pagination .current {
            background: #a99aff;
            color: #171322;
        }

        .grades-empty {
            color: #aaa5c4;
            text-align: center;
            padding: 25px;
        }

        @media (max-width: 700px) {
            .grades-form-grid,
            .grades-filter-grid,
            .grades-stats {
                grid-template-columns: 1fr;
            }

            .grades-panel {
                padding: 16px;
            }

            .grades-header h1 {
                font-size: 21px;
            }
        }
    </style>
    <link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>

<body>

<main class="grades-container">

    <header class="grades-header">
        <div>
            <span class="grades-label">مدیریت آموزشی</span>
            <h1>مدیریت نمرات دانش‌آموزان</h1>
            <p>ثبت، بررسی و ویرایش نمرات در سامانه پودینه</p>
        </div>

        <a href="dashboard.php" class="grades-back">
            بازگشت به داشبورد
        </a>
    </header>

    <?php if ($errorMessage !== ''): ?>
        <div class="grades-message error">
            <?php echo gradesEscape($errorMessage); ?>
        </div>
    <?php endif; ?>

    <?php if ($successMessage !== ''): ?>
        <div class="grades-message success">
            <?php echo gradesEscape($successMessage); ?>
        </div>
    <?php endif; ?>

    <section class="grades-stats">

        <div class="grades-stat">
            <span>تعداد نمرات یافت‌شده</span>
            <strong>
                <?php echo number_format($totalRecords); ?>
            </strong>
        </div>

        <div class="grades-stat">
            <span>میانگین نمرات از ۲۰</span>
            <strong>
                <?php
                echo $averageGrade !== null
                    ? number_format($averageGrade, 2)
                    : '—';
                ?>
            </strong>
        </div>

        <div class="grades-stat">
            <span>صفحه</span>
            <strong>
                <?php echo number_format($page); ?>
                /
                <?php echo number_format($totalPages); ?>
            </strong>
        </div>

    </section>

    <!-- فرم ثبت یا ویرایش -->

    <section class="grades-panel">

        <h2>
            <?php echo $editGrade ? 'ویرایش نمره' : 'ثبت نمره جدید'; ?>
        </h2>

        <form method="post" action="grades.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo gradesEscape($csrfToken); ?>"
            >

            <input type="hidden" name="action" value="save">

            <input
                type="hidden"
                name="grade_id"
                value="<?php echo $editGrade ? (int) $editGrade['id'] : 0; ?>"
            >

            <div class="grades-form-grid">

                <div class="grades-field full">
                    <label for="student_id">دانش‌آموز</label>

                    <select name="student_id" id="student_id" required>
                        <option value="">انتخاب دانش‌آموز</option>

                        <?php foreach ($students as $student): ?>

                            <option
                                value="<?php echo (int) $student['id']; ?>"
                                <?php
                                if (
                                    $editGrade &&
                                    (int) $editGrade['student_id'] ===
                                    (int) $student['id']
                                ) {
                                    echo 'selected';
                                }
                                ?>
                            >
                                <?php
                                echo gradesEscape($student['full_name']);
                                ?>
                                -
                                پایه <?php echo gradesEscape($student['grade']); ?>
                                -
                                <?php echo gradesEscape($student['class_name']); ?>
                                -
                                شماره:
                                <?php echo gradesEscape($student['student_number']); ?>
                            </option>

                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grades-field">
                    <label for="subject_name">نام درس</label>

                    <input
                        type="text"
                        name="subject_name"
                        id="subject_name"
                        maxlength="100"
                        required
                        value="<?php
                        echo $editGrade
                            ? gradesEscape($editGrade['subject_name'])
                            : '';
                        ?>"
                        placeholder="مثلاً ریاضی"
                    >
                </div>

                <div class="grades-field">
                    <label for="assessment_title">عنوان ارزیابی</label>

                    <input
                        type="text"
                        name="assessment_title"
                        id="assessment_title"
                        maxlength="150"
                        required
                        value="<?php
                        echo $editGrade
                            ? gradesEscape($editGrade['assessment_title'])
                            : '';
                        ?>"
                        placeholder="مثلاً امتحان فصل اول"
                    >
                </div>

                <div class="grades-field">
                    <label for="grade">نمره دانش‌آموز</label>

                    <input
                        type="number"
                        name="grade"
                        id="grade"
                        min="0"
                        step="0.01"
                        required
                        value="<?php
                        echo $editGrade
                            ? gradesEscape($editGrade['grade'])
                            : '';
                        ?>"
                    >
                </div>

                <div class="grades-field">
                    <label for="max_grade">نمره کامل</label>

                    <input
                        type="number"
                        name="max_grade"
                        id="max_grade"
                        min="0.01"
                        max="999.99"
                        step="0.01"
                        required
                        value="<?php
                        echo $editGrade
                            ? gradesEscape($editGrade['max_grade'])
                            : '20.00';
                        ?>"
                    >
                </div>

                <div class="grades-field full">
                    <label for="term">نوبت تحصیلی</label>

                    <select name="term" id="term">
                        <option value="">انتخاب نوبت</option>

                        <option
                            value="نوبت اول"
                            <?php
                            if ($editGrade && $editGrade['term'] === 'نوبت اول') {
                                echo 'selected';
                            }
                            ?>
                        >
                            نوبت اول
                        </option>

                        <option
                            value="نوبت دوم"
                            <?php
                            if ($editGrade && $editGrade['term'] === 'نوبت دوم') {
                                echo 'selected';
                            }
                            ?>
                        >
                            نوبت دوم
                        </option>

                        <option
                            value="مستمر"
                            <?php
                            if ($editGrade && $editGrade['term'] === 'مستمر') {
                                echo 'selected';
                            }
                            ?>
                        >
                            نمره مستمر
                        </option>
                    </select>
                </div>

                <div class="grades-field full">
                    <label for="description">توضیحات</label>

                    <textarea
                        name="description"
                        id="description"
                        rows="4"
                        placeholder="توضیحات اختیاری درباره نمره..."
                    ><?php
                    echo $editGrade
                        ? gradesEscape($editGrade['description'])
                        : '';
                    ?></textarea>
                </div>

            </div>

            <button type="submit" class="grades-submit">
                <?php echo $editGrade ? 'ذخیره تغییرات' : 'ثبت نمره'; ?>
            </button>

            <?php if ($editGrade): ?>
                <a href="grades.php" class="grades-cancel">
                    انصراف از ویرایش
                </a>
            <?php endif; ?>

        </form>

    </section>

    <!-- جست‌وجو و فیلتر -->

    <section class="grades-panel">

        <h2>جست‌وجو و فیلتر نمرات</h2>

        <form method="get" action="grades.php">

            <div class="grades-filter-grid">

                <div class="grades-field full">
                    <label for="q">جست‌وجو</label>

                    <input
                        type="text"
                        name="q"
                        id="q"
                        value="<?php echo gradesEscape($search); ?>"
                        placeholder="نام دانش‌آموز، نام کاربری، شماره یا عنوان ارزیابی"
                    >
                </div>

                <div class="grades-field">
                    <label for="class_id">کلاس</label>

                    <select name="class_id" id="class_id">
                        <option value="0">همه کلاس‌ها</option>

                        <?php foreach ($classes as $class): ?>

                            <option
                                value="<?php echo (int) $class['id']; ?>"
                                <?php
                                echo $classId === (int) $class['id']
                                    ? 'selected'
                                    : '';
                                ?>
                            >
                                پایه <?php echo gradesEscape($class['grade']); ?>
                                -
                                <?php echo gradesEscape($class['class_name']); ?>
                            </option>

                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grades-field">
                    <label for="subject">درس</label>

                    <select name="subject" id="subject">
                        <option value="">همه درس‌ها</option>

                        <?php foreach ($subjects as $subject): ?>

                            <option
                                value="<?php echo gradesEscape($subject); ?>"
                                <?php
                                echo $subjectFilter === $subject
                                    ? 'selected'
                                    : '';
                                ?>
                            >
                                <?php echo gradesEscape($subject); ?>
                            </option>

                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grades-field full">
                    <label for="filter_term">نوبت</label>

                    <select name="term" id="filter_term">
                        <option value="">همه نوبت‌ها</option>

                        <option
                            value="نوبت اول"
                            <?php echo $termFilter === 'نوبت اول' ? 'selected' : ''; ?>
                        >
                            نوبت اول
                        </option>

                        <option
                            value="نوبت دوم"
                            <?php echo $termFilter === 'نوبت دوم' ? 'selected' : ''; ?>
                        >
                            نوبت دوم
                        </option>

                        <option
                            value="مستمر"
                            <?php echo $termFilter === 'مستمر' ? 'selected' : ''; ?>
                        >
                            مستمر
                        </option>
                    </select>
                </div>

            </div>

            <button type="submit" class="grades-submit">
                اعمال فیلتر
            </button>

            <a href="grades.php" class="grades-cancel">
                پاک کردن فیلترها
            </a>

        </form>

    </section>

    <!-- جدول نمرات -->

    <section class="grades-panel">

        <h2>لیست نمرات ثبت‌شده</h2>

        <div class="grades-table-wrap">

            <table class="grades-table">

                <thead>
                    <tr>
                        <th>دانش‌آموز</th>
                        <th>کلاس</th>
                        <th>درس</th>
                        <th>ارزیابی</th>
                        <th>نمره</th>
                        <th>نوبت</th>
                        <th>تاریخ ثبت</th>
                        <th>عملیات</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($grades) > 0): ?>

                        <?php foreach ($grades as $gradeRow): ?>

                            <tr>

                                <td>
                                    <?php echo gradesEscape($gradeRow['full_name']); ?>

                                    <small>
                                        شماره:
                                        <?php echo gradesEscape($gradeRow['student_number']); ?>
                                    </small>
                                </td>

                                <td>
                                    پایه <?php echo gradesEscape($gradeRow['class_grade']); ?>
                                    -
                                    <?php echo gradesEscape($gradeRow['class_name']); ?>
                                </td>

                                <td>
                                    <?php echo gradesEscape($gradeRow['subject_name']); ?>
                                </td>

                                <td>
                                    <?php echo gradesEscape($gradeRow['assessment_title']); ?>
                                </td>

                                <td>
                                    <span class="grade-value">
                                        <?php
                                        echo gradesEscape($gradeRow['grade']);
                                        ?>
                                        /
                                        <?php
                                        echo gradesEscape($gradeRow['max_grade']);
                                        ?>
                                    </span>
                                </td>

                                <td>
                                    <?php
                                    echo $gradeRow['term'] !== null &&
                                        $gradeRow['term'] !== ''
                                        ? gradesEscape($gradeRow['term'])
                                        : '—';
                                    ?>
                                </td>

                                <td>
                                    <?php echo gradesEscape($gradeRow['created_at']); ?>
                                </td>

                                <td>
                                    <a
                                        class="grades-action grades-edit"
                                        href="grades.php?edit=<?php
                                        echo (int) $gradeRow['id'];
                                        ?>"
                                    >
                                        ویرایش
                                    </a>

                                    <form
                                        method="post"
                                        action="grades.php"
                                        style="display:inline;"
                                        onsubmit="return confirm('آیا از حذف این نمره مطمئن هستید؟');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo gradesEscape($csrfToken); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="delete"
                                        >

                                        <input
                                            type="hidden"
                                            name="grade_id"
                                            value="<?php echo (int) $gradeRow['id']; ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="grades-action grades-delete"
                                        >
                                            حذف
                                        </button>

                                    </form>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" class="grades-empty">
                                نمره‌ای با این مشخصات پیدا نشد.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

        <!-- صفحه‌بندی -->

        <?php if ($totalPages > 1): ?>

            <div class="grades-pagination">

                <?php if ($page > 1): ?>
                    <a href="<?php
                    echo gradesEscape(
                        gradesPageUrl($page - 1, $queryParams)
                    );
                    ?>">
                        قبلی
                    </a>
                <?php endif; ?>

                <?php
                $startPage = max(1, $page - 2);
                $endPage = min($totalPages, $page + 2);
                ?>

                <?php for ($p = $startPage; $p <= $endPage; $p++): ?>

                    <?php if ($p === $page): ?>

                        <span class="current">
                            <?php echo number_format($p); ?>
                        </span>

                    <?php else: ?>

                        <a href="<?php
                        echo gradesEscape(
                            gradesPageUrl($p, $queryParams)
                        );
                        ?>">
                            <?php echo number_format($p); ?>
                        </a>

                    <?php endif; ?>

                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="<?php
                    echo gradesEscape(
                        gradesPageUrl($page + 1, $queryParams)
                    );
                    ?>">
                        بعدی
                    </a>
                <?php endif; ?>

            </div>

        <?php endif; ?>

    </section>

</main>

</body>
</html>

