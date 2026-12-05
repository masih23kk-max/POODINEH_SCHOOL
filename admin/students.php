<?php
date_default_timezone_set('Asia/Tehran');

$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/password_policy.php';

if (empty($_SESSION['students_csrf'])) {
    $_SESSION['students_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['students_csrf'];

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function studentPersianNumber($number)
{
    return str_replace(
        ['0','1','2','3','4','5','6','7','8','9'],
        ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'],
        (string) $number
    );
}

/* ساخت رمز تصادفی با حروف بزرگ، کوچک، عدد و نشانه */
function generateStudentPassword($length = 12)
{
    $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower = 'abcdefghijkmnopqrstuvwxyz';
    $digits = '23456789';
    $symbols = '!@#$%';

    $all = $upper . $lower . $digits . $symbols;

    $password = [
        $upper[random_int(0, strlen($upper) - 1)],
        $lower[random_int(0, strlen($lower) - 1)],
        $digits[random_int(0, strlen($digits) - 1)],
        $symbols[random_int(0, strlen($symbols) - 1)]
    ];

    for ($i = count($password); $i < $length; $i++) {
        $password[] = $all[random_int(0, strlen($all) - 1)];
    }

    /* مخلوط کردن کاراکترها */
    for ($i = count($password) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);

        $temp = $password[$i];
        $password[$i] = $password[$j];
        $password[$j] = $temp;
    }

    return implode('', $password);
}


/* تبدیل ارقام فارسی و عربی به انگلیسی */
function studentEnglishDigits($value)
{
    return str_replace(
        ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩'],
        ['0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9'],
        (string) $value
    );
}

/* تبدیل نام فارسی به پایه نام کاربری لاتین */
function studentUsernameBase($fullName)
{
    $map = [
        'ا'=>'a','آ'=>'a','أ'=>'a','إ'=>'e','ب'=>'b','پ'=>'p','ت'=>'t','ث'=>'s',
        'ج'=>'j','چ'=>'ch','ح'=>'h','خ'=>'kh','د'=>'d','ذ'=>'z','ر'=>'r','ز'=>'z',
        'ژ'=>'zh','س'=>'s','ش'=>'sh','ص'=>'s','ض'=>'z','ط'=>'t','ظ'=>'z','ع'=>'a',
        'غ'=>'gh','ف'=>'f','ق'=>'gh','ک'=>'k','ك'=>'k','گ'=>'g','ل'=>'l','م'=>'m',
        'ن'=>'n','و'=>'v','ؤ'=>'v','ه'=>'h','ۀ'=>'h','ة'=>'h','ی'=>'y','ي'=>'y','ئ'=>'y'
    ];

    $name = strtolower(strtr(trim($fullName), $map));
    $name = preg_replace('/[^a-z0-9]+/', '.', $name);
    $name = trim($name, '.');

    if ($name === '' || !preg_match('/[a-z]/', $name)) {
        $name = 'student';
    }

    return substr($name, 0, 40);
}

function studentUniqueUsername(PDO $pdo, $fullName)
{
    $base = studentUsernameBase($fullName);
    $candidate = $base;
    $counter = 2;
    $check = $pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");

    while (true) {
        $check->execute([$candidate]);
        if (!$check->fetch(PDO::FETCH_ASSOC)) {
            return $candidate;
        }

        $suffix = '.' . $counter;
        $candidate = substr($base, 0, 50 - strlen($suffix)) . $suffix;
        $counter++;
    }
}

$message = '';
$messageType = '';
$printCredentials = null;

/* دریافت اطلاعات چاپی فقط یک بار */
if (
    isset($_SESSION['student_created_credentials']) &&
    is_array($_SESSION['student_created_credentials'])
) {
    $printCredentials = $_SESSION['student_created_credentials'];

    unset($_SESSION['student_created_credentials']);

    $message = 'دانش‌آموز ثبت شد. برگه اطلاعات ورود را چاپ و تحویل دهید.';
    $messageType = 'success';
}

$bulkCredentials = null;
$bulkImportSummary = null;

if (isset($_SESSION['student_bulk_credentials']) && is_array($_SESSION['student_bulk_credentials'])) {
    $bulkCredentials = $_SESSION['student_bulk_credentials'];
    unset($_SESSION['student_bulk_credentials']);
}

if (isset($_SESSION['student_bulk_summary']) && is_array($_SESSION['student_bulk_summary'])) {
    $bulkImportSummary = $_SESSION['student_bulk_summary'];
    unset($_SESSION['student_bulk_summary']);
}

/* ثبت گروهی دانش‌آموزان */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'bulk_import') {
    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : '';

    if (!hash_equals($csrfToken, $token)) {
        $message = 'درخواست نامعتبر است. صفحه را تازه‌سازی کنید.';
        $messageType = 'error';
    } else {
        $bulkClassId = isset($_POST['bulk_class_id']) ? (int) $_POST['bulk_class_id'] : 0;
        $bulkText = isset($_POST['students_text']) && is_string($_POST['students_text']) ? trim($_POST['students_text']) : '';

        if ($bulkClassId <= 0 || $bulkText === '') {
            $message = 'کلاس را انتخاب کنید و فهرست دانش‌آموزان را وارد کنید.';
            $messageType = 'error';
        } else {
            try {
                $classCheck = $pdo->prepare("SELECT id, grade, class_name FROM classes WHERE id = ? AND is_active = 1 AND grade IN (7, 8, 9) LIMIT 1");
                $classCheck->execute([$bulkClassId]);
                $bulkClass = $classCheck->fetch(PDO::FETCH_ASSOC);

                if (!$bulkClass) {
                    $message = 'کلاس انتخاب‌شده معتبر یا فعال نیست.';
                    $messageType = 'error';
                } else {
                    $lines = preg_split('/\r\n|\r|\n/', $bulkText);
                    $credentials = [];
                    $errors = [];
                    $successCount = 0;
                    $seenNumbers = [];
                    $classLabel = 'پایه ' . studentPersianNumber($bulkClass['grade']) . ' - کلاس ' . $bulkClass['class_name'];

                    foreach ($lines as $lineIndex => $line) {
                        $lineNumber = $lineIndex + 1;
                        $line = trim($line);
                        if ($line === '') continue;

                        /* حذف ردیف عنوان احتمالی اکسل */
                        if ($lineNumber === 1 && (stripos($line, 'نام') !== false || stripos($line, 'کد ملی') !== false)) {
                            continue;
                        }

                        if (strpos($line, "\t") !== false) {
                            $parts = explode("\t", $line);
                            $fullName = trim(isset($parts[0]) ? $parts[0] : '');
                            $studentNumber = trim(isset($parts[1]) ? $parts[1] : '');
                        } elseif (preg_match('/^(.+?)\s+([0-9۰-۹٠-٩]{8,20})$/u', $line, $matches)) {
                            $fullName = trim($matches[1]);
                            $studentNumber = trim($matches[2]);
                        } else {
                            $parts = preg_split('/\s*[,;|]\s*/u', $line, 2);
                            $fullName = trim(isset($parts[0]) ? $parts[0] : '');
                            $studentNumber = trim(isset($parts[1]) ? $parts[1] : '');
                        }

                        $studentNumber = studentEnglishDigits($studentNumber);

                        if ($fullName === '' || !preg_match('/^[0-9]{8,20}$/', $studentNumber)) {
                            $errors[] = 'ردیف ' . $lineNumber . ': نام و کد ملی معتبر نیست.';
                            continue;
                        }

                        if (isset($seenNumbers[$studentNumber])) {
                            $errors[] = 'ردیف ' . $lineNumber . ': کد ملی در همین فهرست تکراری است.';
                            continue;
                        }
                        $seenNumbers[$studentNumber] = true;

                        $numberCheck = $pdo->prepare("SELECT id FROM students WHERE student_number = ? LIMIT 1");
                        $numberCheck->execute([$studentNumber]);
                        if ($numberCheck->fetch(PDO::FETCH_ASSOC)) {
                            $errors[] = 'ردیف ' . $lineNumber . ': این کد ملی قبلاً ثبت شده است.';
                            continue;
                        }

                        try {
                            $username = studentUniqueUsername($pdo, $fullName);
                            $password = generateStudentPassword(12);
                            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                            if ($passwordHash === false) throw new Exception('Password hashing failed');

                            $pdo->beginTransaction();

                            $userStmt = $pdo->prepare("INSERT INTO users (username, password_hash, full_name, role, is_active, must_change_password) VALUES (?, ?, ?, 'student', 1, 1)");
                            $userStmt->execute([$username, $passwordHash, $fullName]);
                            $userId = (int) $pdo->lastInsertId();

                            $historyStmt = $pdo->prepare("INSERT INTO password_history (user_id, password_hash) VALUES (?, ?)");
                            $historyStmt->execute([$userId, $passwordHash]);

                            $studentStmt = $pdo->prepare("INSERT INTO students (user_id, class_id, student_number, birth_date, gender) VALUES (?, ?, ?, NULL, NULL)");
                            $studentStmt->execute([$userId, $bulkClassId, $studentNumber]);

                            $pdo->commit();

                            $credentials[] = [
                                'full_name' => $fullName,
                                'username' => $username,
                                'password' => $password,
                                'class_label' => $classLabel
                            ];
                            $successCount++;
                        } catch (Exception $rowException) {
                            if ($pdo->inTransaction()) $pdo->rollBack();
                            error_log('Poodineh bulk student row ' . $lineNumber . ': ' . $rowException->getMessage());
                            $errors[] = 'ردیف ' . $lineNumber . ': ثبت انجام نشد؛ احتمالاً کد ملی تکراری است.';
                        }
                    }

                    $_SESSION['student_bulk_credentials'] = $credentials;
                    $_SESSION['student_bulk_summary'] = [
                        'success_count' => $successCount,
                        'errors' => $errors,
                        'class_label' => $classLabel
                    ];

                    header('Location: students.php?bulk_created=1');
                    exit;
                }
            } catch (Exception $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('Poodineh bulk import error: ' . $exception->getMessage());
                $message = 'واردکردن گروهی انجام نشد. تنظیمات دیتابیس را بررسی کنید.';
                $messageType = 'error';
            }
        }
    }
}

/* ثبت دانش‌آموز تکی */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (!isset($_POST['action']) || $_POST['action'] !== 'bulk_import')) {

    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (!hash_equals($csrfToken, $token)) {

        $message = 'درخواست نامعتبر است. صفحه را تازه‌سازی کنید.';
        $messageType = 'error';

    } else {

        $fullName = trim(
            isset($_POST['full_name']) && is_string($_POST['full_name'])
                ? $_POST['full_name']
                : ''
        );

        $username = strtolower(trim(
            isset($_POST['username']) && is_string($_POST['username'])
                ? $_POST['username']
                : ''
        ));

        $studentNumber = trim(
            isset($_POST['student_number']) && is_string($_POST['student_number'])
                ? $_POST['student_number']
                : ''
        );

        /*
         * مهم:
         * رمز عبور را lowercase یا trim نمی‌کنیم.
         * رمز به بزرگی و کوچکی حروف حساس است.
         */
        $password = isset($_POST['password']) && is_string($_POST['password'])
            ? $_POST['password']
            : '';

        $passwordWasGenerated = false;

        /* اگر رمز خالی باشد، خود سامانه رمز می‌سازد */
        if ($password === '') {
            $password = generateStudentPassword(12);
            $passwordWasGenerated = true;
        }

        $classId = isset($_POST['class_id'])
            ? (int) $_POST['class_id']
            : 0;

        $birthDate = trim(
            isset($_POST['birth_date']) && is_string($_POST['birth_date'])
                ? $_POST['birth_date']
                : ''
        );

        $gender = isset($_POST['gender']) && is_string($_POST['gender'])
            ? $_POST['gender']
            : '';

        if (
            $fullName === '' ||
            $username === '' ||
            $studentNumber === '' ||
            $classId <= 0
        ) {

            $message = 'لطفاً نام، نام کاربری، شماره دانش‌آموزی و کلاس را تکمیل کنید.';
            $messageType = 'error';

        } elseif (
            strlen($username) < 3 ||
            strlen($username) > 50
        ) {

            $message = 'نام کاربری باید بین ۳ تا ۵۰ کاراکتر باشد.';
            $messageType = 'error';

        } elseif (!preg_match('/^[a-zA-Z0-9._-]+$/', $username)) {

            $message = 'نام کاربری فقط شامل حروف انگلیسی، عدد، نقطه، خط تیره و زیرخط باشد.';
            $messageType = 'error';

        } elseif (strlen($fullName) > 300) {

            $message = 'نام و نام خانوادگی بیش از حد طولانی است.';
            $messageType = 'error';

        } elseif (strlen($studentNumber) > 30) {

            $message = 'شماره دانش‌آموزی بیش از حد طولانی است.';
            $messageType = 'error';

        } elseif (
            !poodinehPasswordMeetsMinimumLength($password) ||
            !poodinehPasswordWithinHashLimit($password)
        ) {

            $message = 'رمز عبور باید حداقل ۸ نویسه و حداکثر ۷۲ بایت باشد.';
            $messageType = 'error';

        } elseif (!in_array($gender, ['', 'male', 'female'], true)) {

            $message = 'جنسیت انتخاب‌شده معتبر نیست.';
            $messageType = 'error';

        } else {

            $birthDateValue = null;
            $dateValid = true;

            if ($birthDate !== '') {

                $date = DateTime::createFromFormat('!Y-m-d', $birthDate);

                if (!$date || $date->format('Y-m-d') !== $birthDate) {
                    $dateValid = false;
                } else {
                    $birthDateValue = $birthDate;
                }
            }

            if (!$dateValid) {

                $message = 'تاریخ تولد معتبر نیست.';
                $messageType = 'error';

            } else {

                try {

                    /* بررسی کلاس */
                    $classCheck = $pdo->prepare(
                        "SELECT id, grade, class_name
                         FROM classes
                         WHERE id = ?
                           AND is_active = 1
                           AND grade IN (7, 8, 9)
                         LIMIT 1"
                    );

                    $classCheck->execute([$classId]);
                    $classRow = $classCheck->fetch(PDO::FETCH_ASSOC);

                    if (!$classRow) {

                        $message = 'کلاس انتخاب‌شده معتبر یا فعال نیست.';
                        $messageType = 'error';

                    } else {

                        /* بررسی نام کاربری */
                        $usernameCheck = $pdo->prepare(
                            "SELECT id
                             FROM users
                             WHERE username = ?
                             LIMIT 1"
                        );

                        $usernameCheck->execute([$username]);

                        if ($usernameCheck->fetch(PDO::FETCH_ASSOC)) {

                            $message = 'این نام کاربری قبلاً ثبت شده است.';
                            $messageType = 'error';

                        } else {

                            /* بررسی شماره دانش‌آموزی */
                            $numberCheck = $pdo->prepare(
                                "SELECT id
                                 FROM students
                                 WHERE student_number = ?
                                 LIMIT 1"
                            );

                            $numberCheck->execute([$studentNumber]);

                            if ($numberCheck->fetch(PDO::FETCH_ASSOC)) {

                                $message = 'این شماره دانش‌آموزی قبلاً ثبت شده است.';
                                $messageType = 'error';

                            } else {

                                $pdo->beginTransaction();

                                /* هش کردن رمز بدون تغییر حروف بزرگ و کوچک */
                                $passwordHash = password_hash(
                                    $password,
                                    PASSWORD_DEFAULT
                                );

                                if ($passwordHash === false) {
                                    throw new Exception('Password hashing failed.');
                                }

                                /* ایجاد حساب کاربری */
                                $userStmt = $pdo->prepare(
                                    "INSERT INTO users
                                    (
                                        username,
                                        password_hash,
                                        full_name,
                                        role,
                                        is_active,
                                        must_change_password
                                    )
                                    VALUES (?, ?, ?, 'student', 1, 1)"
                                );

                                $userStmt->execute([
                                    $username,
                                    $passwordHash,
                                    $fullName
                                ]);

                                $userId = (int) $pdo->lastInsertId();

                                /* ثبت هش رمز اولیه در تاریخچه رمزها */
                                $historyStmt = $pdo->prepare(
                                    "INSERT INTO password_history (user_id, password_hash)
                                     VALUES (?, ?)"
                                );
                                
                                $historyStmt->execute([
                                    $userId,
                                    $passwordHash
                                ]);
                                
                                /* ایجاد پرونده دانش‌آموز */
                                $studentStmt = $pdo->prepare(
                                    "INSERT INTO students
                                    (
                                        user_id,
                                        class_id,
                                        student_number,
                                        birth_date,
                                        gender
                                    )
                                    VALUES (?, ?, ?, ?, ?)"
                                );

                                $studentStmt->execute([
                                    $userId,
                                    $classId,
                                    $studentNumber,
                                    $birthDateValue,
                                    $gender !== '' ? $gender : null
                                ]);

                                $pdo->commit();

                                /*
                                 * رمز خام فقط موقتاً در نشست ذخیره می‌شود
                                 * تا برگه ورود نمایش داده شود.
                                 * رمز خام در دیتابیس ذخیره نمی‌شود.
                                 */
                                $_SESSION['student_created_credentials'] = [
                                    'full_name' => $fullName,
                                    'username' => $username,
                                    'password' => $password,
                                    'student_number' => $studentNumber,
                                    'class_label' =>
                                        'پایه ' .
                                        studentPersianNumber($classRow['grade']) .
                                        ' - کلاس ' .
                                        $classRow['class_name'],
                                    'generated' => $passwordWasGenerated
                                ];

                                /* جلوگیری از ثبت مجدد هنگام Refresh */
                                header('Location: students.php?created=1');
                                exit;
                            }
                        }
                    }

                } catch (Exception $exception) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    error_log(
                        'Poodineh student registration error: ' .
                        $exception->getMessage()
                    );

                    if (
                        $exception instanceof PDOException &&
                        $exception->getCode() === '23000'
                    ) {

                        $message = 'نام کاربری یا شماره دانش‌آموزی تکراری است.';

                    } else {

                        $message = 'ثبت دانش‌آموز انجام نشد. لطفاً تنظیمات دیتابیس را بررسی کنید.';
                    }

                    $messageType = 'error';
                }
            }
        }
    }
}

/* پیام عملیات */
$status = isset($_GET['status']) && is_string($_GET['status'])
    ? $_GET['status']
    : '';

$statusMessages = [
    'updated' => 'اطلاعات دانش‌آموز ویرایش شد.',
    'activated' => 'حساب دانش‌آموز فعال شد.',
    'deactivated' => 'حساب دانش‌آموز غیرفعال شد.',
    'deleted' => 'دانش‌آموز حذف شد.',
    'invalid' => 'درخواست نامعتبر است.',
    'notfound' => 'دانش‌آموز پیدا نشد.',
    'history_protected' => 'این دانش‌آموز سوابق آموزشی یا ارتباطی دارد؛ برای حفظ نمره‌ها، تکالیف، آزمون‌ها و پیام‌ها حذف دائمی ممکن نیست. حساب را غیرفعال کنید.',
    'delete_error' => 'حذف انجام نشد؛ ممکن است اطلاعات در بخش‌های دیگر استفاده شده باشد.'
];

if ($message === '' && isset($statusMessages[$status])) {

    $message = $statusMessages[$status];

    $messageType = in_array(
        $status,
        ['updated', 'activated', 'deleted'],
        true
    ) ? 'success' : 'error';
}

/* دریافت کلاس‌ها */
$classes = [];

try {

    $classStmt = $pdo->query(
        "SELECT id, grade, class_name
         FROM classes
         WHERE is_active = 1
           AND grade IN (7, 8, 9)
         ORDER BY grade ASC, class_name ASC"
    );

    $classes = $classStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $exception) {

    error_log($exception->getMessage());

    $message = 'خطا در دریافت فهرست کلاس‌ها.';
    $messageType = 'error';
}

/* جست‌وجو */
$search = isset($_GET['q']) && is_string($_GET['q'])
    ? trim($_GET['q'])
    : '';

    if (function_exists('mb_substr')) {
        $search = mb_substr($search, 0, 100, 'UTF-8');
    } else {
        $search = substr($search, 0, 100);
    }

/* صفحه‌بندی */
$perPage = 50;

$page = isset($_GET['page'])
    ? (int) $_GET['page']
    : 1;

if ($page < 1) {
    $page = 1;
}

$totalStudents = 0;
$totalPages = 1;
$students = [];
$offset = 0;

try {

    $where = "WHERE u.role = 'student' AND c.is_active = 1 AND c.grade IN (7, 8, 9)";
    $params = [];

    if ($search !== '') {

        $where .= " AND (
            u.full_name LIKE ?
            OR u.username LIKE ?
            OR s.student_number LIKE ?
        )";

        $searchLike = '%' . $search . '%';

        $params[] = $searchLike;
        $params[] = $searchLike;
        $params[] = $searchLike;
    }

    $countStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM students s
         INNER JOIN users u ON u.id = s.user_id
         INNER JOIN classes c ON c.id = s.class_id
         $where"
    );

    $countStmt->execute($params);
    $totalStudents = (int) $countStmt->fetchColumn();

    $totalPages = max(
        1,
        (int) ceil($totalStudents / $perPage)
    );

    if ($page > $totalPages) {
        $page = $totalPages;
    }

    $offset = ($page - 1) * $perPage;

    $studentsStmt = $pdo->prepare(
        "SELECT
            s.id,
            s.student_number,
            u.full_name,
            u.username,
            u.is_active,
            c.grade,
            c.class_name
         FROM students s
         INNER JOIN users u ON u.id = s.user_id
         INNER JOIN classes c ON c.id = s.class_id
         $where
         ORDER BY
            c.grade ASC,
            c.class_name ASC,
            u.full_name ASC
         LIMIT $perPage OFFSET $offset"
    );

    $studentsStmt->execute($params);
    $students = $studentsStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $exception) {

    error_log($exception->getMessage());

    $message = 'خطا در دریافت فهرست دانش‌آموزان.';
    $messageType = 'error';
}

$firstStudent = $totalStudents > 0 ? $offset + 1 : 0;
$lastStudent = min($offset + $perPage, $totalStudents);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>مدیریت دانش‌آموزان | پودینه</title>

<link rel="stylesheet" href="../assets/css/admin-dashboard.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/persian-datepicker@1.2.0/dist/css/persian-datepicker.min.css">

<style>
.students-search {
    display: grid !important;
    grid-template-columns: minmax(0, 1fr) auto auto;
    gap: 10px;
    width: 100%;
    margin-bottom: 20px;
    align-items: stretch;
}

.students-search input[type="text"] {
    display: block !important;
    width: 100% !important;
    min-width: 0 !important;
    height: 48px;
    box-sizing: border-box !important;
    padding: 12px 15px !important;
    border-radius: 12px;
    border: 1px solid rgba(169,154,255,.25);
    background: #11101b;
    color: #f5f3ff;
    font: inherit;
    text-transform: none !important;
}

.students-search input::placeholder {
    color: #8e89a8;
    opacity: 1;
    font-size: 13px;
}

.students-search button {
    display: inline-flex !important;
    width: auto !important;
    min-width: 100px;
    height: 48px;
    padding: 0 18px !important;
    align-items: center;
    justify-content: center;
    border: none;
    border-radius: 12px;
    background: #a99aff;
    color: #171326;
    font: inherit;
    white-space: nowrap;
    cursor: pointer;
}

.students-search a {
    display: inline-flex;
    width: auto !important;
    height: 48px;
    box-sizing: border-box;
    padding: 0 15px;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    background: rgba(169,154,255,.12);
    color: #c9c0ff;
    text-decoration: none;
    white-space: nowrap;
}

.students-summary {
    margin-bottom: 18px;
    color: #aaa6c5;
    font-size: 13px;
    line-height: 2;
}

.students-pagination {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 8px;
    margin-top: 25px;
}

.students-pagination a,
.students-pagination span {
    padding: 9px 13px;
    border-radius: 10px;
    background: #11101b;
    color: #c9c0ff;
    text-decoration: none;
    border: 1px solid #302c40;
}

.students-pagination .current {
    background: #a99aff;
    color: #171326;
    border-color: #a99aff;
}

.student-info {
    min-width: 0;
}

.student-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 12px;
}

.student-actions form {
    margin: 0;
}

.student-action {
    display: inline-block;
    padding: 8px 12px;
    border: none;
    border-radius: 9px;
    font: inherit;
    font-size: 12px;
    text-decoration: none;
    cursor: pointer;
}

.student-action.edit {
    background: rgba(130,201,255,.12);
    color: #82c9ff;
}

.student-action.toggle {
    background: rgba(255,177,125,.12);
    color: #ffb17d;
}

.student-action.delete {
    background: rgba(255,100,120,.12);
    color: #ff8b9b;
}

.student-number {
    margin-top: 5px;
    color: #aaa6c5;
    font-size: 12px;
    overflow-wrap: anywhere;
}

.student-status {
    display: inline-block;
    margin-top: 8px;
    font-size: 12px;
}

.student-status.active {
    color: #7de0c0;
}

.student-status.inactive {
    color: #ffb17d;
}

.username-help,
.password-help {
    display: block;
    margin-top: 6px;
    margin-bottom: 12px;
    color: #aaa6c5;
    font-size: 12px;
    line-height: 1.8;
}

/* برگه چاپ اطلاعات ورود */
.credential-print {
    margin: 20px 0;
    padding: 25px;
    background: #fff;
    color: #222;
    border: 2px dashed #888;
    border-radius: 14px;
    max-width: 600px;
}

.credential-print h2 {
    color: #222;
    text-align: center;
    margin-bottom: 20px;
}

.credential-print p {
    color: #333;
    font-size: 15px;
    line-height: 2;
}

.credential-value {
    direction: ltr;
    text-align: left;
    display: inline-block;
    font-family: monospace;
    font-size: 17px;
    font-weight: bold;
    padding: 5px 10px;
    background: #f1f1f1;
    border-radius: 6px;
    color: #111;
    user-select: all;
    unicode-bidi: plaintext;
}

.credential-print-button {
    display: block;
    margin: 20px auto 0;
    padding: 12px 25px;
    border: none;
    border-radius: 10px;
    background: #a99aff;
    color: #171326;
    font: inherit;
    cursor: pointer;
}


.bulk-import-panel, .bulk-summary-panel { margin: 20px 0; }
.bulk-help { color: #aaa6c5; font-size: 13px; line-height: 2; }
.bulk-import-panel textarea { display:block; width:100%; min-height:220px; box-sizing:border-box; margin:8px 0 15px; padding:14px; border:1px solid rgba(169,154,255,.25); border-radius:12px; background:#11101b; color:#f5f3ff; font:inherit; line-height:1.9; direction:rtl; }
.bulk-errors { color:#ffb17d; line-height:2; overflow-wrap:anywhere; }
.bulk-credential-print { margin:20px 0; padding:15px; background:#fff; color:#111; }
.bulk-credential-print h2 { color:#111; text-align:center; }
.bulk-credential-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:5mm; }
.bulk-credential-card { height:48mm; box-sizing:border-box; padding:7px; border:1px dashed #777; color:#111; overflow:hidden; break-inside:avoid; }
.bulk-credential-card h3 { margin:0 0 5px; color:#222; font-size:11px; text-align:center; }
.bulk-credential-card p { margin:4px 0; color:#222; font-size:10px; line-height:1.5; overflow-wrap:anywhere; }
.bulk-credential-card bdi { direction:ltr; unicode-bidi:isolate; font-family:monospace; font-weight:bold; overflow-wrap:anywhere; }
.bulk-credential-card small { display:block; margin-top:4px; font-size:9px; color:#444; }
@media (max-width: 600px) {
    .students-search {
        grid-template-columns: minmax(0, 1fr);
    }

    .students-search button,
    .students-search a {
        width: 100% !important;
    }
}

@media print {
    body * {
        visibility: hidden !important;
    }

    #credential-print,
    #credential-print *,
    #bulk-credential-print,
    #bulk-credential-print * {
        visibility: visible !important;
    }

    #credential-print {
        position: absolute !important;
        top: 0 !important;
        right: 0 !important;
        width: 100% !important;
        max-width: none !important;
        box-sizing: border-box !important;
        margin: 0 !important;
        border: 2px dashed #555 !important;
        background: #fff !important;
        color: #000 !important;
    }

    #credential-print h2,
    #credential-print p {
        color: #000 !important;
    }

    .credential-print-button {
        display: none !important;
    }

    #bulk-credential-print {
        position: absolute !important;
        top: 0 !important;
        right: 0 !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
        background: #fff !important;
        color: #000 !important;
    }
    #bulk-credential-print .bulk-credential-grid {
        display: grid !important;
        grid-template-columns: repeat(4, 1fr) !important;
        gap: 4mm !important;
    }
    #bulk-credential-print .bulk-credential-card {
        height: 48mm !important;
        min-height: 0 !important;
        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }
    #bulk-credential-print .bulk-credential-card:nth-child(20n + 1) {
        break-before: page !important;
        page-break-before: always !important;
    }
    #bulk-credential-print .bulk-credential-card:first-child {
        break-before: auto !important;
        page-break-before: auto !important;
    }
    #bulk-credential-print h2 { display:none !important; }
    @page {
        size: A4 portrait;
        margin: 8mm;
    }
}
</style>
    <link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>

<body>

<div class="classes-page">

    <div class="classes-header">
        <div>
            <h1>مدیریت دانش‌آموزان</h1>
            <p>ثبت، جست‌وجو، ویرایش و مدیریت حساب دانش‌آموزان</p>
        </div>

        <a href="dashboard.php" class="classes-back">
            بازگشت به داشبورد
        </a>
    </div>

    <?php if ($message !== ''): ?>
        <div class="classes-message <?php echo e($messageType); ?>">
            <?php echo e($message); ?>
        </div>
    <?php endif; ?>

    <?php if ($printCredentials !== null): ?>

        <section id="credential-print" class="credential-print">

            <h2>برگه اطلاعات ورود به پودینه</h2>

            <p>
                نام دانش‌آموز:
                <strong><?php echo e($printCredentials['full_name']); ?></strong>
            </p>

            <p>
                کلاس:
                <strong><?php echo e($printCredentials['class_label']); ?></strong>
            </p>

            <p>
                شماره دانش‌آموزی:
                <span class="credential-value">
                    <?php echo e($printCredentials['student_number']); ?>
                </span>
            </p>

            <p>
                نام کاربری:
                <span class="credential-value">
                    <?php echo e($printCredentials['username']); ?>
                </span>
            </p>

            <p>
                رمز عبور اولیه:
                <span class="credential-value">
                    <?php echo e($printCredentials['password']); ?>
                </span>
            </p>

            <?php if (!empty($printCredentials['generated'])): ?>
                <p>
                    <strong>این رمز به‌صورت خودکار توسط سامانه ساخته شده است.</strong>
                </p>
            <?php endif; ?>

            <p>
                پس از اولین ورود، رمز عبور خود را تغییر دهید.
            </p>

            <button
                type="button"
                class="credential-print-button"
                onclick="window.print();"
            >
                چاپ برگه اطلاعات ورود
            </button>

        </section>

    <?php endif; ?>

    <?php if ($bulkImportSummary !== null): ?>
        <section class="classes-panel bulk-summary-panel">
            <h2>نتیجه واردکردن گروهی</h2>
            <p>کلاس: <?php echo e($bulkImportSummary['class_label']); ?></p>
            <p>تعداد ثبت موفق: <strong><?php echo e(studentPersianNumber($bulkImportSummary['success_count'])); ?></strong></p>
            <?php if (!empty($bulkImportSummary['errors'])): ?>
                <div class="bulk-errors"><strong>ردیف‌های ثبت‌نشده:</strong><ul>
                    <?php foreach ($bulkImportSummary['errors'] as $bulkError): ?>
                        <li><?php echo e($bulkError); ?></li>
                    <?php endforeach; ?>
                </ul></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if (is_array($bulkCredentials) && count($bulkCredentials) > 0): ?>
        <section id="bulk-credential-print" class="bulk-credential-print">
            <h2>کارت‌های اطلاعات ورود پودینه</h2>
            <div class="bulk-credential-grid">
                <?php foreach ($bulkCredentials as $credential): ?>
                    <article class="bulk-credential-card">
                        <h3>پودینه | اطلاعات ورود</h3>
                        <p>نام: <strong><?php echo e($credential['full_name']); ?></strong></p>
                        <p>کلاس: <?php echo e($credential['class_label']); ?></p>
                        <p>نام کاربری: <bdi><?php echo e($credential['username']); ?></bdi></p>
                        <p>رمز اولیه: <bdi><?php echo e($credential['password']); ?></bdi></p>
                        <small>پس از ورود رمز را تغییر دهید.</small>
                    </article>
                <?php endforeach; ?>
            </div>
            <button type="button" class="credential-print-button" onclick="window.print();">چاپ کارت‌های ورود</button>
        </section>
    <?php endif; ?>

    <section class="classes-panel bulk-import-panel">
        <h2>ثبت گروهی دانش‌آموزان</h2>
        <p class="bulk-help">ابتدا پایه و سپس کلاس را انتخاب کن. از اکسل ستون نام و نام خانوادگی و کد ملی را کپی کن و در کادر بچسبان. هر دانش‌آموز یک ردیف؛ دو ستون با Tab جدا شوند. برای هر نفر نام کاربری و رمز اولیه ساخته می‌شود.</p>
        <form method="POST" autocomplete="off">
            <input type="hidden" name="action" value="bulk_import">
            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
            <label for="bulk_grade">پایه</label>
            <select id="bulk_grade" required>
                <option value="">انتخاب پایه</option>
                <option value="7">هفتم</option>
                <option value="8">هشتم</option>
                <option value="9">نهم</option>
            </select>
            <label for="bulk_class_id">کلاس</label>
            <select id="bulk_class_id" name="bulk_class_id" required disabled>
                <option value="">ابتدا پایه را انتخاب کن</option>
                <?php foreach ($classes as $class): ?>
                    <option value="<?php echo (int) $class['id']; ?>" data-grade="<?php echo (int) $class['grade']; ?>">
                        <?php echo e($class['class_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <label for="students_text">فهرست دانش‌آموزان (نام و کد ملی)</label>
            <textarea id="students_text" name="students_text" rows="12" required placeholder="علی رضایی&#9;1234567890&#10;سارا محمدی&#9;0987654321"></textarea>
            <p class="bulk-help">حدود ۴۰ نفر را در هر بار وارد کن. کد ملی به‌عنوان شماره دانش‌آموزی ذخیره می‌شود. کد ملی روی کارت چاپ نخواهد شد.</p>
            <button type="submit" onclick="return confirm('دانش‌آموزان این فهرست در کلاس انتخاب‌شده ثبت شوند؟');">ثبت گروهی دانش‌آموزان</button>
        </form>
    </section>

    <div class="classes-layout">

        <!-- فرم ثبت دانش‌آموز -->

        <section class="classes-panel">

            <h2>ثبت دانش‌آموز جدید</h2>

            <form method="POST" autocomplete="off">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo e($csrfToken); ?>"
                >

                <label for="full_name">نام و نام خانوادگی</label>

                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    maxlength="100"
                    required
                >

                <label for="username">نام کاربری ورود</label>

                <input
                    type="text"
                    id="username"
                    name="username"
                    maxlength="50"
                    required
                    autocomplete="off"
                    autocapitalize="off"
                    spellcheck="false"
                    style="text-transform: lowercase;"
                >

                <span class="username-help">
                    نام کاربری فقط شامل حروف انگلیسی، عدد، نقطه، خط تیره و زیرخط است.
                </span>

                <label for="student_number">شماره دانش‌آموزی</label>

                <input
                    type="text"
                    id="student_number"
                    name="student_number"
                    maxlength="30"
                    required
                >

                <label for="password">رمز عبور اولیه</label>

                <input
                    type="text"
                    id="password"
                    name="password"
                    minlength="8"
                    maxlength="72"
                    autocomplete="off"
                    autocapitalize="off"
                    spellcheck="false"
                    placeholder="خالی بگذار تا رمز خودکار ساخته شود"
                >

                <span class="password-help">
                    رمز دلخواه وارد کن یا خالی بگذار تا سامانه رمز ۱۲ کاراکتری بسازد.
                    رمز شامل حروف بزرگ، کوچک، عدد و نشانه است.
                    رمز به بزرگی و کوچکی حروف حساس است.
                </span>

                <label for="class_id">کلاس دانش‌آموز</label>

                <select id="class_id" name="class_id" required>
                    <option value="">انتخاب کلاس</option>

                    <?php foreach ($classes as $class): ?>
                        <option value="<?php echo (int) $class['id']; ?>">
                            پایه <?php echo e(studentPersianNumber($class['grade'])); ?>
                            - کلاس <?php echo e($class['class_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="birth_date_display">
                    تاریخ تولد (اختیاری)
                </label>

                <input
                    type="text"
                    id="birth_date_display"
                    placeholder="انتخاب تاریخ تولد شمسی"
                    autocomplete="off"
                    readonly
                >

                <input
                    type="hidden"
                    id="birth_date"
                    name="birth_date"
                    value=""
                >

                <label for="gender">جنسیت (اختیاری)</label>

                <select id="gender" name="gender">
                    <option value="">انتخاب نشده</option>
                    <option value="male">پسر</option>
                    <option value="female">دختر</option>
                </select>

                <button type="submit">
                    ثبت دانش‌آموز
                </button>

            </form>

        </section>

        <!-- فهرست دانش‌آموزان -->

        <section class="classes-panel" id="students-list">

            <h2>دانش‌آموزان ثبت‌شده</h2>

            <div class="students-summary">
                تعداد نتایج:
                <?php echo e(studentPersianNumber($totalStudents)); ?>
                <br>
                نمایش
                <?php echo e(studentPersianNumber($firstStudent)); ?>
                تا
                <?php echo e(studentPersianNumber($lastStudent)); ?>
            </div>

            <form method="GET" class="students-search">

                <input
                    type="text"
                    name="q"
                    value="<?php echo e($search); ?>"
                    placeholder="نام، نام کاربری یا شماره دانش‌آموزی..."
                    aria-label="جست‌وجو بر اساس نام، نام کاربری یا شماره دانش‌آموزی"
                >

                <button type="submit">جست‌وجو</button>

                <?php if ($search !== ''): ?>
                    <a href="students.php">پاک کردن</a>
                <?php endif; ?>

            </form>

            <?php if (count($students) > 0): ?>

                <div class="classes-list">

                    <?php foreach ($students as $student): ?>

                        <div class="class-item">

                            <div class="student-info">

                                <strong>
                                    <?php echo e($student['full_name']); ?>
                                </strong>

                                <span>
                                    پایه
                                    <?php echo e(studentPersianNumber($student['grade'])); ?>
                                    - کلاس
                                    <?php echo e($student['class_name']); ?>
                                </span>

                                <div class="student-number">
                                    شماره دانش‌آموزی:
                                    <?php echo e($student['student_number']); ?>
                                </div>

                                <div class="student-number">
                                    نام کاربری:
                                    <?php echo e($student['username']); ?>
                                </div>

                                <?php if ($student['is_active']): ?>
                                    <span class="student-status active">
                                        حساب فعال
                                    </span>
                                <?php else: ?>
                                    <span class="student-status inactive">
                                        حساب غیرفعال
                                    </span>
                                <?php endif; ?>

                            </div>

                            <div class="student-actions">

                                <a
                                    class="student-action edit"
                                    href="student_edit.php?id=<?php echo (int) $student['id']; ?>"
                                >
                                    ویرایش
                                </a>

                                <form method="POST" action="student_action.php">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo e($csrfToken); ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="student_id"
                                        value="<?php echo (int) $student['id']; ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="toggle"
                                    >

                                    <button
                                        type="submit"
                                        class="student-action toggle"
                                    >
                                        <?php echo $student['is_active'] ? 'غیرفعال کردن' : 'فعال کردن'; ?>
                                    </button>

                                </form>

                                <form
                                    method="POST"
                                    action="student_action.php"
                                    onsubmit="return confirm('آیا از حذف دائمی این دانش‌آموز مطمئن هستید؟');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo e($csrfToken); ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="student_id"
                                        value="<?php echo (int) $student['id']; ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="delete"
                                    >

                                    <button
                                        type="submit"
                                        class="student-action delete"
                                    >
                                        حذف
                                    </button>

                                </form>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

                <?php if ($totalPages > 1): ?>

                    <div class="students-pagination">

                        <?php if ($page > 1): ?>
                            <a href="?q=<?php echo urlencode($search); ?>&page=<?php echo $page - 1; ?>">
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
                                    <?php echo e(studentPersianNumber($p)); ?>
                                </span>
                            <?php else: ?>
                                <a href="?q=<?php echo urlencode($search); ?>&page=<?php echo $p; ?>">
                                    <?php echo e(studentPersianNumber($p)); ?>
                                </a>
                            <?php endif; ?>

                        <?php endfor; ?>

                        <?php if ($page < $totalPages): ?>
                            <a href="?q=<?php echo urlencode($search); ?>&page=<?php echo $page + 1; ?>">
                                بعدی
                            </a>
                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            <?php else: ?>

                <p class="classes-empty">
                    <?php if ($search !== ''): ?>
                        دانش‌آموزی با این مشخصات پیدا نشد.
                    <?php else: ?>
                        هنوز دانش‌آموزی ثبت نشده است.
                    <?php endif; ?>
                </p>

            <?php endif; ?>

        </section>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/persian-date@1.1.0/dist/persian-date.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/persian-datepicker@1.2.0/dist/js/persian-datepicker.min.js"></script>

<script>
$(document).ready(function () {

    $('#birth_date_display').pDatepicker({
        format: 'YYYY/MM/DD',
        initialValue: false,
        calendarType: 'persian',
        persianDigit: true,
        autoClose: true,

        onSelect: function (unixDate) {
            var gregorianDate = new persianDate(unixDate)
                .toCalendar('gregorian')
                .toLocale('en')
                .format('YYYY-MM-DD');

            $('#birth_date').val(gregorianDate);
        }
    });

});

/* lowercase فقط برای نام کاربری */
var usernameInput = document.getElementById('username');

if (usernameInput) {
    usernameInput.addEventListener('input', function () {
        var start = this.selectionStart;
        var end = this.selectionEnd;

        this.value = this.value.toLowerCase();

        if (typeof start === 'number' && typeof end === 'number') {
            this.setSelectionRange(start, end);
        }
    });
}

/* فیلتر کلاس بر اساس پایه */
var bulkGrade = document.getElementById('bulk_grade');
var bulkClass = document.getElementById('bulk_class_id');

if (bulkGrade && bulkClass) {
    var bulkClassOptions = Array.prototype.slice.call(bulkClass.options);

    bulkGrade.addEventListener('change', function () {
        var selectedGrade = this.value;
        bulkClass.innerHTML = '';

        var firstOption = document.createElement('option');
        firstOption.value = '';
        firstOption.textContent = selectedGrade ? 'انتخاب کلاس' : 'ابتدا پایه را انتخاب کن';
        bulkClass.appendChild(firstOption);

        bulkClassOptions.forEach(function (option) {
            if (option.getAttribute('data-grade') === selectedGrade) {
                bulkClass.appendChild(option.cloneNode(true));
            }
        });

        bulkClass.disabled = selectedGrade === '';
    });
}

/* رمز عبور را تغییر نده؛ حروف بزرگ و کوچک مهم هستند */
</script>
<script>
(function () {
    var storageKey = 'poodineh_students_scroll';

    /* جلوگیری از بازیابی خودکار و تداخل مرورگر */
    if ('scrollRestoration' in history) {
        history.scrollRestoration = 'manual';
    }

    /* بازیابی موقعیت قبلی بعد از بارگذاری صفحه */
    var savedScroll = sessionStorage.getItem(storageKey);

    if (savedScroll !== null) {
        sessionStorage.removeItem(storageKey);

        var scrollPosition = parseInt(savedScroll, 10);

        if (!isNaN(scrollPosition)) {
            window.addEventListener('load', function () {
                window.requestAnimationFrame(function () {
                    window.scrollTo(0, scrollPosition);
                });
            });
        }
    }

    /* ذخیره موقعیت هنگام کلیک روی صفحه‌بندی */
    document.addEventListener('click', function (event) {
        var link = event.target;

        while (link && link.tagName !== 'A') {
            link = link.parentNode;
        }

        if (
            link &&
            link.closest &&
            link.closest('.students-pagination')
        ) {
            var currentPosition =
                window.pageYOffset ||
                document.documentElement.scrollTop ||
                0;

            sessionStorage.setItem(
                storageKey,
                String(currentPosition)
            );
        }
    });
})();
</script>
</body>
</html>