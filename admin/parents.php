
<?php
date_default_timezone_set('Asia/Tehran');

$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/password_policy.php';

/* =====================================================
   تنظیمات و توابع
===================================================== */

if (empty($_SESSION['parents_csrf']) || !is_string($_SESSION['parents_csrf'])) {
    $_SESSION['parents_csrf'] = bin2hex(random_bytes(32));
}

function parentEsc($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function parentPersianNumber($number)
{
    return strtr((string) $number, [
        '0' => '۰', '1' => '۱', '2' => '۲',
        '3' => '۳', '4' => '۴', '5' => '۵',
        '6' => '۶', '7' => '۷', '8' => '۸',
        '9' => '۹'
    ]);
}

function parentRedirect($status)
{
    header('Location: parents.php?status=' . urlencode($status));
    exit;
}

function parentGetById($pdo, $parentId)
{
    $stmt = $pdo->prepare(
        "SELECT p.id, p.user_id, p.phone,
                u.full_name, u.username, u.is_active
         FROM parents p
         INNER JOIN users u ON u.id = p.user_id
         WHERE p.id = :id AND u.role = 'parent'
         LIMIT 1"
    );

    $stmt->execute([':id' => $parentId]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

$message = '';
$messageType = '';

/* =====================================================
   پیام‌های بازگشتی
===================================================== */

$statusMessages = [
    'created' => 'حساب والد با موفقیت ساخته شد.',
    'updated' => 'اطلاعات والد با موفقیت ویرایش شد.',
    'activated' => 'حساب والد فعال شد.',
    'deactivated' => 'حساب والد غیرفعال شد.',
    'linked' => 'دانش‌آموز با موفقیت به والد متصل شد.',
    'unlinked' => 'اتصال والد و دانش‌آموز حذف شد.'
];

$status = isset($_GET['status']) && is_string($_GET['status'])
    ? $_GET['status']
    : '';

if (isset($statusMessages[$status])) {
    $message = $statusMessages[$status];
    $messageType = 'success';
}

/* =====================================================
   پردازش فرم‌ها
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (
        $csrfToken === '' ||
        !hash_equals($_SESSION['parents_csrf'], $csrfToken)
    ) {
        $message = 'درخواست نامعتبر است. صفحه را تازه‌سازی کنید.';
        $messageType = 'error';

    } else {

        $action = isset($_POST['action']) && is_string($_POST['action'])
            ? $_POST['action']
            : '';

        try {

            /* ---------------------------------------------
               ساخت حساب والد
            --------------------------------------------- */

            if ($action === 'create') {

                $fullName = (isset($_POST['full_name']) && is_string($_POST['full_name']) ? trim($_POST['full_name']) : '');
                $username = strtolower((isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : ''));
                $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
                $phone = (isset($_POST['phone']) && is_string($_POST['phone']) ? trim($_POST['phone']) : '');
                $studentId = (isset($_POST['student_id']) && is_scalar($_POST['student_id']) ? (int) $_POST['student_id'] : 0);
                $relationship = (isset($_POST['relationship']) && is_string($_POST['relationship']) ? trim($_POST['relationship']) : '');

                if (
                    $fullName === '' ||
                    $username === '' ||
                    $password === '' ||
                    $studentId <= 0
                ) {
                    throw new Exception('فیلدهای ضروری را تکمیل کنید.');
                }

                if (strlen($fullName) > 100) {
                    throw new Exception('نام والد بیش از حد طولانی است.');
                }

                if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
                    throw new Exception(
                        'نام کاربری باید ۳ تا ۵۰ کاراکتر انگلیسی، عدد یا _ . - باشد.'
                    );
                }

                if (!poodinehPasswordMeetsMinimumLength($password)) {
                    throw new Exception('رمز عبور باید حداقل ۸ کاراکتر باشد.');
                }

                if (!poodinehPasswordWithinHashLimit($password)) {
                    throw new Exception('رمز عبور نباید بیش از ۷۲ بایت باشد تا هنگام هش‌سازی کوتاه نشود.');
                }

                if (strlen($phone) > 20) {
                    throw new Exception('شماره تماس بیش از حد طولانی است.');
                }

                $studentCheck = $pdo->prepare(
                    "SELECT s.id
                     FROM students s
                     INNER JOIN users u ON u.id = s.user_id
                     INNER JOIN classes c
                        ON c.id = s.class_id
                       AND c.is_active = 1
                       AND c.grade IN (7, 8, 9)
                     WHERE s.id = :id
                       AND u.role = 'student'
                       AND u.is_active = 1
                     LIMIT 1"
                );

                $studentCheck->execute([':id' => $studentId]);

                if (!$studentCheck->fetch()) {
                    throw new Exception('دانش‌آموز انتخاب‌شده معتبر یا فعال نیست.');
                }

                $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                $pdo->beginTransaction();

                $userStmt = $pdo->prepare(
                    "INSERT INTO users
                     (username, password_hash, full_name, role, is_active, must_change_password)
                     VALUES
                     (:username, :password_hash, :full_name, 'parent', 1, 1)"
                );

                $userStmt->execute([
                    ':username' => $username,
                    ':password_hash' => $passwordHash,
                    ':full_name' => $fullName
                ]);

                $userId = (int) $pdo->lastInsertId();

                $parentStmt = $pdo->prepare(
                    "INSERT INTO parents (user_id, phone)
                     VALUES (:user_id, :phone)"
                );

                $parentStmt->execute([
                    ':user_id' => $userId,
                    ':phone' => $phone !== '' ? $phone : null
                ]);

                $parentId = (int) $pdo->lastInsertId();

                $linkStmt = $pdo->prepare(
                    "INSERT INTO student_parents
                     (student_id, parent_id, relationship)
                     VALUES (:student_id, :parent_id, :relationship)"
                );

                $linkStmt->execute([
                    ':student_id' => $studentId,
                    ':parent_id' => $parentId,
                    ':relationship' => $relationship !== '' ? $relationship : null
                ]);

                $historyStmt = $pdo->prepare(
                    "INSERT INTO password_history (user_id, password_hash)
                     VALUES (:user_id, :password_hash)"
                );

                $historyStmt->execute([
                    ':user_id' => $userId,
                    ':password_hash' => $passwordHash
                ]);

                $pdo->commit();

                parentRedirect('created');
            }

            /* ---------------------------------------------
               ویرایش اطلاعات والد
            --------------------------------------------- */

            elseif ($action === 'update') {

                $parentId = (isset($_POST['parent_id']) && is_scalar($_POST['parent_id']) ? (int) $_POST['parent_id'] : 0);
                $fullName = (isset($_POST['full_name']) && is_string($_POST['full_name']) ? trim($_POST['full_name']) : '');
                $username = strtolower((isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : ''));
                $phone = (isset($_POST['phone']) && is_string($_POST['phone']) ? trim($_POST['phone']) : '');

                if ($parentId <= 0 || $fullName === '' || $username === '') {
                    throw new Exception('اطلاعات ویرایش کامل نیست.');
                }

                if (strlen($fullName) > 100 || strlen($phone) > 20) {
                    throw new Exception('طول یکی از فیلدها بیش از حد مجاز است.');
                }

                if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
                    throw new Exception(
                        'نام کاربری باید ۳ تا ۵۰ کاراکتر انگلیسی، عدد یا _ . - باشد.'
                    );
                }

                $parent = parentGetById($pdo, $parentId);

                if (!$parent) {
                    throw new Exception('حساب والد پیدا نشد.');
                }

                $duplicateStmt = $pdo->prepare(
                    "SELECT id
                     FROM users
                     WHERE username = :username
                       AND id <> :user_id
                     LIMIT 1"
                );

                $duplicateStmt->execute([
                    ':username' => $username,
                    ':user_id' => $parent['user_id']
                ]);

                if ($duplicateStmt->fetch()) {
                    throw new Exception('این نام کاربری قبلاً استفاده شده است.');
                }

                $pdo->beginTransaction();

                $userUpdate = $pdo->prepare(
                    "UPDATE users
                     SET full_name = :full_name,
                         username = :username
                     WHERE id = :user_id AND role = 'parent'"
                );

                $userUpdate->execute([
                    ':full_name' => $fullName,
                    ':username' => $username,
                    ':user_id' => $parent['user_id']
                ]);

                $phoneUpdate = $pdo->prepare(
                    "UPDATE parents
                     SET phone = :phone
                     WHERE id = :parent_id"
                );

                $phoneUpdate->execute([
                    ':phone' => $phone !== '' ? $phone : null,
                    ':parent_id' => $parentId
                ]);

                $pdo->commit();

                parentRedirect('updated');
            }

            /* ---------------------------------------------
               فعال / غیرفعال کردن حساب
            --------------------------------------------- */

            elseif ($action === 'toggle') {

                $parentId = (isset($_POST['parent_id']) && is_scalar($_POST['parent_id']) ? (int) $_POST['parent_id'] : 0);
                $parent = parentGetById($pdo, $parentId);

                if (!$parent) {
                    throw new Exception('حساب والد پیدا نشد.');
                }

                $newStatus = (int) $parent['is_active'] === 1 ? 0 : 1;

                $toggleStmt = $pdo->prepare(
                    "UPDATE users
                     SET is_active = :status
                     WHERE id = :user_id AND role = 'parent'"
                );

                $toggleStmt->execute([
                    ':status' => $newStatus,
                    ':user_id' => $parent['user_id']
                ]);

                parentRedirect($newStatus ? 'activated' : 'deactivated');
            }

            /* ---------------------------------------------
               اتصال فرزند جدید به والد
            --------------------------------------------- */

            elseif ($action === 'link') {

                $parentId = (isset($_POST['parent_id']) && is_scalar($_POST['parent_id']) ? (int) $_POST['parent_id'] : 0);
                $studentId = (isset($_POST['student_id']) && is_scalar($_POST['student_id']) ? (int) $_POST['student_id'] : 0);
                $relationship = (isset($_POST['relationship']) && is_string($_POST['relationship']) ? trim($_POST['relationship']) : '');

                $parent = parentGetById($pdo, $parentId);

                if (!$parent || $studentId <= 0) {
                    throw new Exception('والد یا دانش‌آموز معتبر نیست.');
                }

                $studentCheck = $pdo->prepare(
                    "SELECT s.id
                     FROM students s
                     INNER JOIN users u ON u.id = s.user_id
                     INNER JOIN classes c
                        ON c.id = s.class_id
                       AND c.is_active = 1
                       AND c.grade IN (7, 8, 9)
                     WHERE s.id = :id
                       AND u.role = 'student'
                       AND u.is_active = 1
                     LIMIT 1"
                );

                $studentCheck->execute([':id' => $studentId]);

                if (!$studentCheck->fetch()) {
                    throw new Exception('دانش‌آموز انتخاب‌شده معتبر یا فعال نیست.');
                }

                $existingLink = $pdo->prepare(
                    "SELECT id
                     FROM student_parents
                     WHERE parent_id = :parent_id
                       AND student_id = :student_id
                     LIMIT 1"
                );

                $existingLink->execute([
                    ':parent_id' => $parentId,
                    ':student_id' => $studentId
                ]);

                if ($existingLink->fetch()) {
                    throw new Exception('این دانش‌آموز قبلاً به این والد متصل شده است.');
                }

                $linkStmt = $pdo->prepare(
                    "INSERT INTO student_parents
                     (student_id, parent_id, relationship)
                     VALUES (:student_id, :parent_id, :relationship)"
                );

                $linkStmt->execute([
                    ':student_id' => $studentId,
                    ':parent_id' => $parentId,
                    ':relationship' => $relationship !== '' ? $relationship : null
                ]);

                parentRedirect('linked');
            }

            /* ---------------------------------------------
               قطع اتصال والد و دانش‌آموز
            --------------------------------------------- */

            elseif ($action === 'unlink') {

                $parentId = (isset($_POST['parent_id']) && is_scalar($_POST['parent_id']) ? (int) $_POST['parent_id'] : 0);
                $studentId = (isset($_POST['student_id']) && is_scalar($_POST['student_id']) ? (int) $_POST['student_id'] : 0);

                $parent = parentGetById($pdo, $parentId);

                if (!$parent || $studentId <= 0) {
                    throw new Exception('اطلاعات اتصال معتبر نیست.');
                }

                $unlinkStmt = $pdo->prepare(
                    "DELETE FROM student_parents
                     WHERE parent_id = :parent_id
                       AND student_id = :student_id"
                );

                $unlinkStmt->execute([
                    ':parent_id' => $parentId,
                    ':student_id' => $studentId
                ]);

                parentRedirect('unlinked');
            }

            else {
                throw new Exception('عملیات درخواست‌شده معتبر نیست.');
            }

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($e->getCode() === '23000') {
                $message = 'این اطلاعات تکراری است یا اتصال قبلاً ثبت شده است.';
            } else {
                $message = 'خطای دیتابیس رخ داد. اطلاعات ثبت نشد.';
            }

            $messageType = 'error';

        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $message = $e->getMessage();
            $messageType = 'error';
        }
    }
}

/* =====================================================
   دانش‌آموزان فعال برای فرم‌ها
===================================================== */

$studentsStmt = $pdo->query(
    "SELECT
        s.id,
        s.student_number,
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

/* =====================================================
   جست‌وجو و صفحه‌بندی والدین
===================================================== */

$search = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';

$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$perPage = 20;
$offset = ($page - 1) * $perPage;

$whereSql = '';
$params = [];

if ($search !== '') {
    $whereSql = "WHERE (
        u.full_name LIKE :search1
        OR u.username LIKE :search2
        OR p.phone LIKE :search3
    )";

    $searchLike = '%' . $search . '%';

    $params = [
        ':search1' => $searchLike,
        ':search2' => $searchLike,
        ':search3' => $searchLike
    ];
}

$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM parents p
     INNER JOIN users u ON u.id = p.user_id
     $whereSql"
);

$countStmt->execute($params);
$totalParents = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalParents / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$listStmt = $pdo->prepare(
    "SELECT
        p.id,
        p.phone,
        u.full_name,
        u.username,
        u.is_active,
        GROUP_CONCAT(
            DISTINCT CONCAT(
                su.full_name,
                ' (پایه ',
                c.grade,
                ' - ',
                c.class_name,
                ')'
            )
            SEPARATOR '، '
        ) AS children
     FROM parents p
     INNER JOIN users u ON u.id = p.user_id
     LEFT JOIN student_parents sp ON sp.parent_id = p.id
     LEFT JOIN students s ON s.id = sp.student_id
     LEFT JOIN users su
        ON su.id = s.user_id
       AND su.role = 'student'
       AND su.is_active = 1
      LEFT JOIN classes c
        ON c.id = s.class_id
       AND c.is_active = 1
       AND c.grade IN (7, 8, 9)
     $whereSql
     GROUP BY
        p.id,
        p.phone,
        u.full_name,
        u.username,
        u.is_active
     ORDER BY u.full_name
     LIMIT $perPage OFFSET $offset"
);

$listStmt->execute($params);
$parents = $listStmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   والد انتخاب‌شده برای ویرایش
===================================================== */

$editParent = null;
$editParentId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;

if ($editParentId > 0) {
    $editParent = parentGetById($pdo, $editParentId);
}

/* =====================================================
   فرزندان والد در حال ویرایش
===================================================== */

$parentChildren = [];

if ($editParent) {
    $childrenStmt = $pdo->prepare(
        "SELECT
            s.id,
            u.full_name,
            s.student_number,
            c.grade,
            c.class_name,
            sp.relationship
         FROM student_parents sp
         INNER JOIN students s ON s.id = sp.student_id
         INNER JOIN users u
             ON u.id = s.user_id
            AND u.role = 'student'
            AND u.is_active = 1
          INNER JOIN classes c
             ON c.id = s.class_id
            AND c.is_active = 1
            AND c.grade IN (7, 8, 9)
          WHERE sp.parent_id = :parent_id
         ORDER BY u.full_name"
    );

    $childrenStmt->execute([
        ':parent_id' => $editParent['id']
    ]);

    $parentChildren = $childrenStmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>مدیریت والدین | پودینه</title>

    <link rel="stylesheet" href="../assets/css/main.css">
    <link rel="stylesheet" href="../assets/css/admin-dashboard.css">

    <style>
        .parents-page {
            max-width: 1500px;
            margin: 0 auto;
            padding: 28px;
            color: #f4f1ff;
        }

        .parents-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
            margin-bottom: 24px;
        }

        .parents-header h1 {
            margin: 0 0 8px;
        }

        .parents-header p {
            margin: 0;
            color: #aaa6c2;
        }

        .parents-back,
        .parents-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 10px 16px;
            border: 0;
            border-radius: 12px;
            text-decoration: none;
            cursor: pointer;
            font: inherit;
            color: #fff;
            background: #514783;
        }

        .parents-btn.secondary,
        .parents-back {
            background: #302d43;
        }

        .parents-btn.success {
            background: #267c68;
        }

        .parents-btn.danger {
            background: #8b4055;
        }

        .parents-btn.warning {
            background: #8b6737;
        }

        .parents-btn.small {
            padding: 7px 10px;
            font-size: 13px;
        }

        .parents-message {
            padding: 14px 18px;
            border-radius: 13px;
            margin-bottom: 20px;
        }

        .parents-message.success {
            background: rgba(57, 153, 121, .16);
            border: 1px solid rgba(125, 224, 192, .35);
            color: #a4f0d7;
        }

        .parents-message.error {
            background: rgba(181, 65, 87, .15);
            border: 1px solid rgba(255, 130, 150, .35);
            color: #ffb7c4;
        }

        .parents-layout {
            display: grid;
            grid-template-columns: minmax(280px, 360px) minmax(0, 1fr);
            gap: 22px;
            align-items: start;
        }

        .parents-panel {
            background: #1c1a2a;
            border: 1px solid rgba(169, 154, 255, .13);
            border-radius: 20px;
            padding: 22px;
            min-width: 0;
        }

        .parents-panel h2 {
            margin: 0 0 20px;
            font-size: 20px;
        }

        .parents-form label {
            display: block;
            margin: 14px 0 7px;
            color: #c8c3dc;
            font-size: 14px;
        }

        .parents-form input,
        .parents-form select,
        .parents-search input {
            width: 100%;
            box-sizing: border-box;
            background: #11101b;
            color: #f4f1ff;
            border: 1px solid #39354f;
            border-radius: 11px;
            padding: 12px;
            font: inherit;
            outline: none;
        }

        .parents-form input:focus,
        .parents-form select:focus,
        .parents-search input:focus {
            border-color: #a99aff;
        }

        .parents-form button {
            width: 100%;
            margin-top: 20px;
        }

        .parents-search {
            display: flex;
            gap: 10px;
            margin-bottom: 18px;
        }

        .parents-search button {
            flex-shrink: 0;
        }

        .parents-count {
            color: #aaa6c2;
            font-size: 14px;
            margin-bottom: 15px;
        }

        .parents-list {
            display: flex;
            flex-direction: column;
            gap: 13px;
        }

        .parent-card {
            background: #151321;
            border: 1px solid #302d43;
            border-radius: 15px;
            padding: 16px;
        }

        .parent-card.inactive {
            opacity: .7;
        }

        .parent-card-head {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            align-items: center;
        }

        .parent-card strong {
            font-size: 16px;
        }

        .parent-meta {
            display: flex;
            flex-direction: column;
            gap: 6px;
            color: #aaa6c2;
            font-size: 13px;
            margin-top: 10px;
            overflow-wrap: anywhere;
        }

        .parent-children {
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px solid #302d43;
            color: #c9c4df;
            font-size: 13px;
            line-height: 1.9;
        }

        .parent-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 7px;
            margin-top: 14px;
        }

        .parent-actions form {
            margin: 0;
        }

        .parent-link-form {
            display: grid;
            grid-template-columns: minmax(130px, 1fr) minmax(100px, .7fr) auto;
            gap: 8px;
            margin-top: 13px;
            align-items: center;
        }

        .parent-link-form select {
            min-width: 0;
            background: #11101b;
            color: #f4f1ff;
            border: 1px solid #39354f;
            border-radius: 9px;
            padding: 9px;
            font: inherit;
            font-size: 13px;
        }

        .parents-empty {
            color: #aaa6c2;
            padding: 20px 0;
            text-align: center;
        }

        .parents-pagination {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 8px;
            margin-top: 20px;
        }

        .parents-pagination a,
        .parents-pagination span {
            padding: 8px 12px;
            border-radius: 9px;
            background: #302d43;
            color: #fff;
            text-decoration: none;
        }

        .parents-pagination .current {
            background: #7162b7;
        }

        .parents-note {
            font-size: 12px;
            color: #aaa6c2;
            line-height: 1.8;
            margin-top: 12px;
        }

        @media (max-width: 950px) {
            .parents-layout {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 600px) {
            .parents-page {
                padding: 14px;
            }

            .parent-link-form {
                grid-template-columns: 1fr;
            }

            .parents-search {
                flex-direction: column;
            }
        }
    </style>
    <link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>

<body>

<div class="parents-page">

    <header class="parents-header">
        <div>
            <h1>مدیریت والدین</h1>
            <p>ساخت حساب، ویرایش اطلاعات و مدیریت ارتباط با فرزندان</p>
        </div>

        <a href="dashboard.php" class="parents-back">
            بازگشت به داشبورد
        </a>
    </header>

    <?php if ($message !== ''): ?>
        <div class="parents-message <?php echo parentEsc($messageType); ?>">
            <?php echo parentEsc($message); ?>
        </div>
    <?php endif; ?>

    <div class="parents-layout">

        <!-- فرم ایجاد یا ویرایش -->

        <section class="parents-panel">

            <?php if ($editParent): ?>

                <h2>ویرایش اطلاعات والد</h2>

                <form method="POST" class="parents-form">
                    <input type="hidden" name="csrf_token"
                           value="<?php echo parentEsc($_SESSION['parents_csrf']); ?>">

                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="parent_id"
                           value="<?php echo (int) $editParent['id']; ?>">

                    <label for="edit_full_name">نام و نام خانوادگی</label>
                    <input type="text" id="edit_full_name" name="full_name"
                           maxlength="100" required
                           value="<?php echo parentEsc($editParent['full_name']); ?>">

                    <label for="edit_username">نام کاربری</label>
                    <input type="text" id="edit_username" name="username"
                           maxlength="50" required
                           value="<?php echo parentEsc($editParent['username']); ?>">

                    <label for="edit_phone">شماره تماس</label>
                    <input type="text" id="edit_phone" name="phone"
                           maxlength="20"
                           value="<?php echo parentEsc($editParent['phone']); ?>">

                    <button type="submit" class="parents-btn">
                        ذخیره تغییرات
                    </button>

                    <a href="parents.php" class="parents-btn secondary"
                       style="width:100%;box-sizing:border-box;margin-top:10px;">
                        انصراف از ویرایش
                    </a>
                </form>

                <div class="parent-children">
                    <strong>فرزندان متصل</strong>

                    <?php if (count($parentChildren) > 0): ?>

                        <?php foreach ($parentChildren as $child): ?>
                            <div>
                                <?php echo parentEsc($child['full_name']); ?>
                                — پایه <?php echo parentPersianNumber($child['grade']); ?>
                                — <?php echo parentEsc($child['class_name']); ?>

                                <?php if (!empty($child['relationship'])): ?>
                                    (<?php echo parentEsc($child['relationship']); ?>)
                                <?php endif; ?>

                                <form method="POST" style="display:inline;margin-right:8px;"
                                      onsubmit="return confirm('اتصال این دانش‌آموز به والد قطع شود؟');">

                                    <input type="hidden" name="csrf_token"
                                           value="<?php echo parentEsc($_SESSION['parents_csrf']); ?>">

                                    <input type="hidden" name="action" value="unlink">
                                    <input type="hidden" name="parent_id"
                                           value="<?php echo (int) $editParent['id']; ?>">
                                    <input type="hidden" name="student_id"
                                           value="<?php echo (int) $child['id']; ?>">

                                    <button type="submit" class="parents-btn danger small">
                                        قطع اتصال
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>

                    <?php else: ?>

                        <p>هنوز دانش‌آموزی به این والد متصل نیست.</p>

                    <?php endif; ?>
                </div>

                <div class="parent-children">
                    <strong>اتصال فرزند دیگر</strong>

                    <?php if (count($students) > 0): ?>

                        <form method="POST" class="parents-form">
                            <input type="hidden" name="csrf_token"
                                   value="<?php echo parentEsc($_SESSION['parents_csrf']); ?>">

                            <input type="hidden" name="action" value="link">
                            <input type="hidden" name="parent_id"
                                   value="<?php echo (int) $editParent['id']; ?>">

                            <label for="link_student_id">انتخاب دانش‌آموز</label>

                            <select id="link_student_id" name="student_id" required>
                                <option value="">انتخاب دانش‌آموز</option>

                                <?php foreach ($students as $student): ?>
                                    <option value="<?php echo (int) $student['id']; ?>">
                                        <?php echo parentEsc($student['full_name']); ?>
                                        — پایه <?php echo parentPersianNumber($student['grade']); ?>
                                        — <?php echo parentEsc($student['class_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <label for="link_relationship">نسبت</label>

                            <select id="link_relationship" name="relationship">
                                <option value="">انتخاب نسبت</option>
                                <option value="پدر">پدر</option>
                                <option value="مادر">مادر</option>
                                <option value="سرپرست">سرپرست</option>
                            </select>

                            <button type="submit" class="parents-btn success">
                                اتصال دانش‌آموز
                            </button>
                        </form>

                    <?php else: ?>

                        <p>دانش‌آموز فعالی برای اتصال وجود ندارد.</p>

                    <?php endif; ?>
                </div>

            <?php else: ?>

                <h2>ساخت حساب والد</h2>

                <?php if (count($students) > 0): ?>

                    <form method="POST" class="parents-form">

                        <input type="hidden" name="csrf_token"
                               value="<?php echo parentEsc($_SESSION['parents_csrf']); ?>">

                        <input type="hidden" name="action" value="create">

                        <label for="full_name">نام و نام خانوادگی والد</label>
                        <input type="text" id="full_name" name="full_name"
                               maxlength="100" required>

                        <label for="username">نام کاربری ورود</label>
                        <input type="text" id="username" name="username"
                               maxlength="50" required
                               pattern="[A-Za-z0-9_.-]{3,50}">

                        <label for="password">رمز عبور اولیه</label>
                        <input type="password" id="password" name="password"
                               minlength="8" maxlength="72" required>

                        <label for="phone">شماره تماس (اختیاری)</label>
                        <input type="text" id="phone" name="phone" maxlength="20">

                        <label for="student_id">انتخاب فرزند</label>
                        <select id="student_id" name="student_id" required>
                            <option value="">انتخاب دانش‌آموز</option>

                            <?php foreach ($students as $student): ?>
                                <option value="<?php echo (int) $student['id']; ?>">
                                    <?php echo parentEsc($student['full_name']); ?>
                                    — پایه <?php echo parentPersianNumber($student['grade']); ?>
                                    — <?php echo parentEsc($student['class_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <label for="relationship">نسبت با دانش‌آموز</label>
                        <select id="relationship" name="relationship">
                            <option value="">انتخاب نسبت</option>
                            <option value="پدر">پدر</option>
                            <option value="مادر">مادر</option>
                            <option value="سرپرست">سرپرست</option>
                        </select>

                        <button type="submit" class="parents-btn success">
                            ساخت حساب والد
                        </button>

                        <p class="parents-note">
                            پس از ساخت حساب، والد باید در اولین ورود رمز عبور خود را تغییر دهد.
                        </p>
                    </form>

                <?php else: ?>

                    <p class="parents-empty">
                        ابتدا باید حداقل یک دانش‌آموز فعال ثبت کنید.
                    </p>

                <?php endif; ?>

            <?php endif; ?>

        </section>

        <!-- فهرست والدین -->

        <section class="parents-panel">

            <h2>والدین ثبت‌شده</h2>

            <form method="GET" class="parents-search">
                <input type="text" name="search"
                       placeholder="جست‌وجو نام، نام کاربری یا شماره تماس..."
                       value="<?php echo parentEsc($search); ?>">

                <button type="submit" class="parents-btn">
                    جست‌وجو
                </button>

                <?php if ($search !== ''): ?>
                    <a href="parents.php" class="parents-btn secondary">
                        پاک کردن
                    </a>
                <?php endif; ?>
            </form>

            <div class="parents-count">
                تعداد والدین یافت‌شده:
                <?php echo parentPersianNumber($totalParents); ?>
            </div>

            <?php if (count($parents) > 0): ?>

                <div class="parents-list">

                    <?php foreach ($parents as $parent): ?>

                        <article class="parent-card <?php echo (int) $parent['is_active'] === 1 ? '' : 'inactive'; ?>">

                            <div class="parent-card-head">

                                <strong>
                                    <?php echo parentEsc($parent['full_name']); ?>
                                </strong>

                                <?php if ((int) $parent['is_active'] === 1): ?>
                                    <span style="color:#7de0c0;">● فعال</span>
                                <?php else: ?>
                                    <span style="color:#ffb17d;">● غیرفعال</span>
                                <?php endif; ?>

                            </div>

                            <div class="parent-meta">
                                <span>
                                    نام کاربری:
                                    <?php echo parentEsc($parent['username']); ?>
                                </span>

                                <span>
                                    شماره تماس:
                                    <?php echo parentEsc($parent['phone'] ?: 'ثبت نشده'); ?>
                                </span>
                            </div>

                            <div class="parent-children">
                                <strong>فرزندان:</strong><br>
                                <?php
                                echo parentEsc(
                                    $parent['children'] ?: 'هنوز دانش‌آموزی متصل نشده'
                                );
                                ?>
                            </div>

                            <div class="parent-actions">

                                <a class="parents-btn small"
                                   href="parents.php?edit=<?php echo (int) $parent['id']; ?>">
                                    ویرایش / مدیریت فرزندان
                                </a>

                                <form method="POST"
                                      onsubmit="return confirm('وضعیت حساب والد تغییر کند؟');">

                                    <input type="hidden" name="csrf_token"
                                           value="<?php echo parentEsc($_SESSION['parents_csrf']); ?>">

                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="parent_id"
                                           value="<?php echo (int) $parent['id']; ?>">

                                    <?php if ((int) $parent['is_active'] === 1): ?>
                                        <button type="submit" class="parents-btn warning small">
                                            غیرفعال کردن
                                        </button>
                                    <?php else: ?>
                                        <button type="submit" class="parents-btn success small">
                                            فعال کردن
                                        </button>
                                    <?php endif; ?>

                                </form>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

                <!-- صفحه‌بندی -->

                <?php if ($totalPages > 1): ?>

                    <div class="parents-pagination">

                        <?php if ($page > 1): ?>
                            <a href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>">
                                قبلی
                            </a>
                        <?php endif; ?>

                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>

                            <?php if ($i === $page): ?>
                                <span class="current">
                                    <?php echo parentPersianNumber($i); ?>
                                </span>
                            <?php else: ?>
                                <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>">
                                    <?php echo parentPersianNumber($i); ?>
                                </a>
                            <?php endif; ?>

                        <?php endfor; ?>

                        <?php if ($page < $totalPages): ?>
                            <a href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>">
                                بعدی
                            </a>
                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            <?php else: ?>

                <p class="parents-empty">
                    والدی با این مشخصات پیدا نشد.
                </p>

            <?php endif; ?>

        </section>

    </div>

</div>

</body>
</html>
