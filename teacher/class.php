
<?php
session_start();

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'teacher'
) {
    header('Location: ../login.php?role=teacher');
    exit;
}

require_once __DIR__ . '/../config/database.php';

$teacherId = (int) $_SESSION['user_id'];
$fullName = isset($_SESSION['full_name'])
    ? $_SESSION['full_name']
    : 'معلم';

$classId = isset($_GET['class_id'])
    ? (int) $_GET['class_id']
    : 0;

if ($classId <= 0) {
    die('کلاس موردنظر معتبر نیست.');
}

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function persianNumber($number)
{
    return str_replace(
        range(0, 9),
        ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'],
        (string) $number
    );
}

try {

    // بررسی اینکه این کلاس واقعاً به معلم اختصاص داده شده باشد
    $classStmt = $pdo->prepare(
        "SELECT
            c.id,
            c.grade,
            c.class_name
         FROM classes c
         INNER JOIN teacher_assignments ta
            ON ta.class_id = c.id
         WHERE
            c.id = ?
            AND ta.teacher_id = ?
            AND c.is_active = 1
         LIMIT 1"
    );

    $classStmt->execute([
        $classId,
        $teacherId
    ]);

    $classInfo = $classStmt->fetch(PDO::FETCH_ASSOC);

    if (!$classInfo) {
        die('این کلاس به حساب معلم شما اختصاص داده نشده است.');
    }

    // دریافت درس‌های معلم در همین کلاس
    $subjectStmt = $pdo->prepare(
        "SELECT DISTINCT subject_name
         FROM teacher_assignments
         WHERE teacher_id = ?
           AND class_id = ?
         ORDER BY subject_name"
    );

    $subjectStmt->execute([
        $teacherId,
        $classId
    ]);

    $subjects = $subjectStmt->fetchAll(PDO::FETCH_COLUMN);

    // جست‌وجوی دانش‌آموز
    $search = isset($_GET['search'])
        ? trim($_GET['search'])
        : '';

    // صفحه‌بندی
    $perPage = 30;

    $page = isset($_GET['page'])
        ? max(1, (int) $_GET['page'])
        : 1;

    // تعداد دانش‌آموزان کلاس
    $countSql =
        "SELECT COUNT(*)
         FROM students s
         INNER JOIN users u
            ON u.id = s.user_id
         WHERE s.class_id = ?
           AND u.role = 'student'";

    $countParams = [$classId];

    if ($search !== '') {
        $countSql .=
            " AND (
                u.full_name LIKE ?
                OR u.username LIKE ?
                OR s.student_number LIKE ?
            )";

        $searchValue = '%' . $search . '%';

        $countParams[] = $searchValue;
        $countParams[] = $searchValue;
        $countParams[] = $searchValue;
    }

    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($countParams);

    $totalStudents = (int) $countStmt->fetchColumn();

    $totalPages = max(
        1,
        (int) ceil($totalStudents / $perPage)
    );

    if ($page > $totalPages) {
        $page = $totalPages;
    }

    $offset = ($page - 1) * $perPage;

    // دریافت فهرست دانش‌آموزان
    $studentsSql =
        "SELECT
            s.id,
            s.student_number,
            u.full_name,
            u.username,
            u.is_active
         FROM students s
         INNER JOIN users u
            ON u.id = s.user_id
         WHERE s.class_id = ?
           AND u.role = 'student'";

    $studentParams = [$classId];

    if ($search !== '') {
        $studentsSql .=
            " AND (
                u.full_name LIKE ?
                OR u.username LIKE ?
                OR s.student_number LIKE ?
            )";

        $searchValue = '%' . $search . '%';

        $studentParams[] = $searchValue;
        $studentParams[] = $searchValue;
        $studentParams[] = $searchValue;
    }

    $studentsSql .=
        " ORDER BY u.full_name ASC
          LIMIT " . (int) $perPage .
        " OFFSET " . (int) $offset;

    $studentsStmt = $pdo->prepare($studentsSql);
    $studentsStmt->execute($studentParams);

    $students = $studentsStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    die('خطا در دریافت اطلاعات کلاس. لطفاً ساختار دیتابیس را بررسی کنید.');
}

$pageTitle =
    'کلاس ' .
    $classInfo['class_name'] .
    ' | پودینه';
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title><?php echo e($pageTitle); ?></title>

    <link rel="stylesheet" href="../assets/css/main.css">
    <link rel="stylesheet" href="../assets/css/teacher-dashboard.css">

    <style>
        .teacher-class-page {
            padding: 30px;
            color: #f5f3ff;
        }

        .class-back-link {
            display: inline-flex;
            margin-bottom: 25px;
            color: #a99aff;
            text-decoration: none;
        }

        .class-header {
            background: #1c1a2a;
            border: 1px solid rgba(169, 154, 255, .18);
            border-radius: 22px;
            padding: 25px;
            margin-bottom: 25px;
        }

        .class-header h1 {
            margin: 0 0 12px;
            font-size: 25px;
        }

        .class-header p {
            color: #aaa6c5;
            margin: 8px 0;
        }

        .class-subjects {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 18px;
        }

        .class-subject {
            background: rgba(169, 154, 255, .12);
            color: #c9c0ff;
            border: 1px solid rgba(169, 154, 255, .2);
            border-radius: 12px;
            padding: 8px 14px;
        }

        .students-panel {
            background: #1c1a2a;
            border: 1px solid rgba(169, 154, 255, .15);
            border-radius: 22px;
            padding: 25px;
        }

        .students-panel h2 {
            margin-top: 0;
            font-size: 20px;
        }

        .students-toolbar {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin: 20px 0;
        }

        .students-search {
            flex: 1;
            min-width: 220px;
            padding: 12px 15px;
            border-radius: 12px;
            border: 1px solid #37334c;
            background: #11101b;
            color: #fff;
            font-family: inherit;
        }

        .students-search-button {
            padding: 12px 22px;
            border: 0;
            border-radius: 12px;
            background: #a99aff;
            color: #171326;
            font-family: inherit;
            font-weight: bold;
            cursor: pointer;
        }

        .students-table-wrapper {
            overflow-x: auto;
        }

        .students-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 550px;
        }

        .students-table th,
        .students-table td {
            padding: 15px 12px;
            text-align: right;
            border-bottom: 1px solid #302c40;
        }

        .students-table th {
            color: #aaa6c5;
            font-size: 13px;
            font-weight: normal;
        }

        .students-table td {
            color: #f1efff;
        }

        .student-status {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 8px;
            font-size: 12px;
        }

        .student-active {
            background: rgba(125, 224, 192, .12);
            color: #7de0c0;
        }

        .student-inactive {
            background: rgba(255, 177, 125, .12);
            color: #ffb17d;
        }

        .students-empty {
            padding: 35px 10px;
            text-align: center;
            color: #aaa6c5;
        }

        .students-pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 15px;
            margin-top: 25px;
        }

        .students-pagination a {
            color: #c9c0ff;
            text-decoration: none;
            background: #302c40;
            padding: 9px 15px;
            border-radius: 10px;
        }

        .students-pagination span {
            color: #aaa6c5;
        }

        @media (max-width: 700px) {
            .teacher-class-page {
                padding: 15px;
            }

            .class-header,
            .students-panel {
                padding: 18px;
            }
        }
        /* اصلاح پس‌زمینه صفحه کلاس معلم */

html {
    min-height: 100%;
    background: #11101b;
}

body {
    margin: 0;
    min-height: 100vh;
    background: #11101b !important;
    color: #f5f3ff;
}

.teacher-class-page {
    min-height: 100vh;
    box-sizing: border-box;
    background: #11101b;
    color: #f5f3ff;
}

.class-header,
.students-panel {
    background: #1c1a2a !important;
    color: #f5f3ff;
}
    </style>
</head>

<body>

<main class="teacher-class-page">

    <a
        href="dashboard.php"
        class="class-back-link"
    >
        ← بازگشت به داشبورد معلم
    </a>

    <section class="class-header">

        <h1>
            پایه <?php echo e(persianNumber($classInfo['grade'])); ?>
            -
            کلاس <?php echo e($classInfo['class_name']); ?>
        </h1>

        <p>
            معلم:
            <?php echo e($fullName); ?>
        </p>

        <p>
            تعداد دانش‌آموزان:
            <?php echo e(persianNumber($totalStudents)); ?>
            نفر
        </p>

        <div class="class-subjects">

            <?php if (!empty($subjects)): ?>

                <?php foreach ($subjects as $subject): ?>

                    <span class="class-subject">
                        <?php echo e($subject); ?>
                    </span>

                <?php endforeach; ?>

            <?php else: ?>

                <span class="class-subject">
                    درسی ثبت نشده است
                </span>

            <?php endif; ?>

        </div>

    </section>

    <section class="students-panel">

        <h2>دانش‌آموزان کلاس</h2>

        <form
            method="get"
            action="class.php"
            class="students-toolbar"
        >

            <input
                type="hidden"
                name="class_id"
                value="<?php echo $classId; ?>"
            >

            <input
                type="text"
                name="search"
                class="students-search"
                placeholder="جست‌وجوی نام، نام کاربری یا شماره دانش‌آموزی"
                value="<?php echo e($search); ?>"
            >

            <button
                type="submit"
                class="students-search-button"
            >
                جست‌وجو
            </button>

        </form>

        <div class="students-table-wrapper">

            <table class="students-table">

                <thead>
                    <tr>
                        <th>ردیف</th>
                        <th>نام دانش‌آموز</th>
                        <th>نام کاربری</th>
                        <th>شماره دانش‌آموزی</th>
                        <th>وضعیت</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!empty($students)): ?>

                    <?php foreach ($students as $index => $student): ?>

                        <tr>

                            <td>
                                <?php
                                echo e(
                                    persianNumber(
                                        $offset + $index + 1
                                    )
                                );
                                ?>
                            </td>

                            <td>
                              <a
                                href="student.php?student_id=<?php echo (int) $student['id']; ?>&class_id=<?php echo $classId; ?>"
                                style="
                                      color: #c9c0ff;
                                      text-decoration: none;
                                      font-weight: bold;
                                      "
                                      >
                                        <?php echo e($student['full_name']); ?>
                                </a>
                            </td>

                            <td>
                                <?php echo e($student['username']); ?>
                            </td>

                            <td>
                                <?php
                                echo e(
                                    $student['student_number'] !== null
                                        ? $student['student_number']
                                        : '—'
                                );
                                ?>
                            </td>

                            <td>

                                <?php if ((int) $student['is_active'] === 1): ?>

                                    <span class="student-status student-active">
                                        فعال
                                    </span>

                                <?php else: ?>

                                    <span class="student-status student-inactive">
                                        غیرفعال
                                    </span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" class="students-empty">
                            دانش‌آموزی برای نمایش پیدا نشد.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <?php if ($totalPages > 1): ?>

            <div class="students-pagination">

                <?php if ($page > 1): ?>

                    <a
                        href="?class_id=<?php echo $classId; ?>&page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>"
                    >
                        قبلی
                    </a>

                <?php endif; ?>

                <span>
                    صفحه
                    <?php echo e(persianNumber($page)); ?>
                    از
                    <?php echo e(persianNumber($totalPages)); ?>
                </span>

                <?php if ($page < $totalPages): ?>

                    <a
                        href="?class_id=<?php echo $classId; ?>&page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>"
                    >
                        بعدی
                    </a>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
