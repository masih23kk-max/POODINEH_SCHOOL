
<?php
date_default_timezone_set('Asia/Tehran');

$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth.php';

/* -------------------- توابع کمکی -------------------- */

function editStudentEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function editStudentPersianNumber($number)
{
    return str_replace(
        ['0','1','2','3','4','5','6','7','8','9'],
        ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'],
        (string) $number
    );
}

function editStudentLength($value)
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }

    return strlen($value);
}

/* -------------------- CSRF -------------------- */

if (empty($_SESSION['students_csrf'])) {
    $_SESSION['students_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['students_csrf'];

/* -------------------- شناسه دانش‌آموز -------------------- */

$studentId = isset($_GET['id'])
    ? (int) $_GET['id']
    : (int) ($_POST['student_id'] ?? 0);

if ($studentId <= 0) {
    header('Location: students.php?status=invalid');
    exit;
}

$message = '';
$messageType = '';

$student = null;
$classes = [];

/* -------------------- دریافت اطلاعات دانش‌آموز -------------------- */

try {

    $stmt = $pdo->prepare(
        "SELECT
            s.id,
            s.user_id,
            s.class_id,
            s.student_number,
            s.birth_date,
            s.gender,
            u.full_name,
            u.username,
            u.is_active,
            u.password_hash
         FROM students s
         INNER JOIN users u ON u.id = s.user_id
         WHERE s.id = ?
           AND u.role = 'student'
         LIMIT 1"
    );

    $stmt->execute([$studentId]);

    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        header('Location: students.php?status=notfound');
        exit;
    }

    /* دریافت کلاس‌های فعال پایه ۷، ۸ و ۹ */

    $classStmt = $pdo->query(
        "SELECT id, grade, class_name
         FROM classes
         WHERE is_active = 1
           AND grade IN (7, 8, 9)
         ORDER BY grade ASC, class_name ASC"
    );

    $classes = $classStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log(
        'Poodineh student edit load error: ' .
        $e->getMessage()
    );

    http_response_code(500);
    exit('خطا در دریافت اطلاعات دانش‌آموز.');
}

/* -------------------- مقادیر اولیه فرم -------------------- */

$form = [
    'full_name' => $student['full_name'],
    'username' => $student['username'],
    'student_number' => $student['student_number'],
    'class_id' => (int) $student['class_id'],
    'birth_date' => $student['birth_date'] ?? '',
    'gender' => $student['gender'] ?? ''
];

/* -------------------- ذخیره تغییرات -------------------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = isset($_POST['csrf_token']) &&
        is_string($_POST['csrf_token'])
            ? $_POST['csrf_token']
            : '';

    if (!hash_equals($csrfToken, $token)) {

        $message = 'درخواست نامعتبر است. صفحه را تازه‌سازی کنید.';
        $messageType = 'error';

    } else {

        /* دریافت امن اطلاعات فرم */

        $fullName = isset($_POST['full_name']) &&
            is_string($_POST['full_name'])
                ? trim($_POST['full_name'])
                : '';

        $username = isset($_POST['username']) &&
            is_string($_POST['username'])
                ? strtolower(trim($_POST['username']))
                : '';

        $studentNumber = isset($_POST['student_number']) &&
            is_string($_POST['student_number'])
                ? trim($_POST['student_number'])
                : '';

        $classId = isset($_POST['class_id'])
            ? (int) $_POST['class_id']
            : 0;

        $birthDate = isset($_POST['birth_date']) &&
            is_string($_POST['birth_date'])
                ? trim($_POST['birth_date'])
                : '';

        $gender = isset($_POST['gender']) &&
            is_string($_POST['gender'])
                ? $_POST['gender']
                : '';

        /*
         * رمز عبور را trim یا lowercase نمی‌کنیم.
         * رمز به بزرگی و کوچکی حروف حساس است.
         */

        $newPassword = isset($_POST['new_password']) &&
            is_string($_POST['new_password'])
                ? $_POST['new_password']
                : '';

        /* نگه داشتن مقادیر فرم در صورت خطا */

        $form = [
            'full_name' => $fullName,
            'username' => $username,
            'student_number' => $studentNumber,
            'class_id' => $classId,
            'birth_date' => $birthDate,
            'gender' => $gender
        ];

        /* -------------------- اعتبارسنجی -------------------- */

        if (
            $fullName === '' ||
            $username === '' ||
            $studentNumber === '' ||
            $classId <= 0
        ) {

            $message = 'لطفاً فیلدهای ضروری را تکمیل کنید.';
            $messageType = 'error';

        } elseif (
            editStudentLength($fullName) > 100
        ) {

            $message = 'نام و نام خانوادگی نباید بیشتر از ۱۰۰ کاراکتر باشد.';
            $messageType = 'error';

        } elseif (
            strlen($username) < 3 ||
            strlen($username) > 50
        ) {

            $message = 'نام کاربری باید بین ۳ تا ۵۰ کاراکتر باشد.';
            $messageType = 'error';

        } elseif (
            !preg_match('/^[a-zA-Z0-9._-]+$/', $username)
        ) {

            $message = 'نام کاربری فقط شامل حروف انگلیسی، عدد، نقطه، خط تیره و زیرخط باشد.';
            $messageType = 'error';

        } elseif (
            strlen($studentNumber) > 30
        ) {

            $message = 'شماره دانش‌آموزی بیش از حد طولانی است.';
            $messageType = 'error';

        } elseif (
            !in_array($gender, ['', 'male', 'female'], true)
        ) {

            $message = 'جنسیت انتخاب‌شده معتبر نیست.';
            $messageType = 'error';

        } elseif (
            $newPassword !== '' &&
            (
                strlen($newPassword) < 8 ||
                strlen($newPassword) > 100
            )
        ) {

            $message = 'رمز جدید باید بین ۸ تا ۱۰۰ کاراکتر باشد.';
            $messageType = 'error';
        }

        /* -------------------- بررسی تاریخ تولد -------------------- */

        $birthDateValue = null;

        if ($message === '') {

            if ($birthDate !== '') {

                $date = DateTime::createFromFormat(
                    '!Y-m-d',
                    $birthDate
                );

                if (
                    !$date ||
                    $date->format('Y-m-d') !== $birthDate
                ) {

                    $message = 'تاریخ تولد معتبر نیست.';
                    $messageType = 'error';

                } else {

                    $birthDateValue = $birthDate;
                }
            }
        }

        /* -------------------- بررسی رمز تکراری -------------------- */

        if (
            $message === '' &&
            $newPassword !== ''
        ) {

            $currentPasswordHash = (string) $student['password_hash'];

            if (
                $currentPasswordHash !== '' &&
                password_verify(
                    $newPassword,
                    $currentPasswordHash
                )
            ) {

                $message = 'رمز جدید نباید با رمز فعلی یکسان باشد.';
                $messageType = 'error';

            } else {

                try {

                    $historyCheck = $pdo->prepare(
                        "SELECT password_hash
                         FROM password_history
                         WHERE user_id = ?"
                    );

                    $historyCheck->execute([
                        (int) $student['user_id']
                    ]);

                    while (
                        $historyRow = $historyCheck->fetch(
                            PDO::FETCH_ASSOC
                        )
                    ) {

                        if (
                            password_verify(
                                $newPassword,
                                $historyRow['password_hash']
                            )
                        ) {

                            $message = 'این رمز قبلاً استفاده شده است. رمز دیگری انتخاب کنید.';
                            $messageType = 'error';
                            break;
                        }
                    }

                } catch (PDOException $e) {

                    error_log(
                        'Poodineh password history check error: ' .
                        $e->getMessage()
                    );

                    $message = 'بررسی تاریخچه رمز انجام نشد.';
                    $messageType = 'error';
                }
            }
        }

        /* -------------------- بررسی کلاس -------------------- */

        if ($message === '') {

            try {

                $classCheck = $pdo->prepare(
                    "SELECT id
                     FROM classes
                     WHERE id = ?
                       AND is_active = 1
                       AND grade IN (7, 8, 9)
                     LIMIT 1"
                );

                $classCheck->execute([$classId]);

                if (!$classCheck->fetch(PDO::FETCH_ASSOC)) {

                    $message = 'کلاس انتخاب‌شده معتبر یا فعال نیست.';
                    $messageType = 'error';
                }

            } catch (PDOException $e) {

                error_log(
                    'Poodineh class validation error: ' .
                    $e->getMessage()
                );

                $message = 'خطا در بررسی کلاس انتخاب‌شده.';
                $messageType = 'error';
            }
        }

        /* -------------------- بررسی تکراری نبودن اطلاعات -------------------- */

        if ($message === '') {

            try {

                $usernameCheck = $pdo->prepare(
                    "SELECT id
                     FROM users
                     WHERE username = ?
                       AND id <> ?
                     LIMIT 1"
                );

                $usernameCheck->execute([
                    $username,
                    (int) $student['user_id']
                ]);

                if ($usernameCheck->fetch(PDO::FETCH_ASSOC)) {

                    $message = 'این نام کاربری قبلاً ثبت شده است.';
                    $messageType = 'error';

                } else {

                    $numberCheck = $pdo->prepare(
                        "SELECT id
                         FROM students
                         WHERE student_number = ?
                           AND id <> ?
                         LIMIT 1"
                    );

                    $numberCheck->execute([
                        $studentNumber,
                        $studentId
                    ]);

                    if ($numberCheck->fetch(PDO::FETCH_ASSOC)) {

                        $message = 'این شماره دانش‌آموزی قبلاً ثبت شده است.';
                        $messageType = 'error';
                    }
                }

            } catch (PDOException $e) {

                error_log(
                    'Poodineh duplicate check error: ' .
                    $e->getMessage()
                );

                $message = 'خطا در بررسی اطلاعات دانش‌آموز.';
                $messageType = 'error';
            }
        }

        /* -------------------- ذخیره در دیتابیس -------------------- */

        if ($message === '') {

            try {

                $pdo->beginTransaction();

                /* تغییر اطلاعات حساب کاربری */

                if ($newPassword !== '') {

                    $passwordHash = password_hash(
                        $newPassword,
                        PASSWORD_DEFAULT
                    );

                    if ($passwordHash === false) {
                        throw new RuntimeException(
                            'Password hashing failed.'
                        );
                    }

                    $userUpdate = $pdo->prepare(
                        "UPDATE users
                         SET
                            full_name = ?,
                            username = ?,
                            password_hash = ?,
                            must_change_password = 1
                         WHERE id = ?
                           AND role = 'student'"
                    );

                    $userUpdate->execute([
                        $fullName,
                        $username,
                        $passwordHash,
                        (int) $student['user_id']
                    ]);

                    if ($userUpdate->rowCount() < 1) {

                        /*
                         * ممکن است اطلاعات تغییر نکرده باشد.
                         * وجود حساب را جداگانه بررسی می‌کنیم.
                         */

                        $userExists = $pdo->prepare(
                            "SELECT id
                             FROM users
                             WHERE id = ?
                               AND role = 'student'
                             LIMIT 1"
                        );

                        $userExists->execute([
                            (int) $student['user_id']
                        ]);

                        if (!$userExists->fetch(PDO::FETCH_ASSOC)) {
                            throw new RuntimeException(
                                'Student user account not found.'
                            );
                        }
                    }

                    /* ثبت رمز جدید در تاریخچه */

                    $historyInsert = $pdo->prepare(
                        "INSERT INTO password_history
                         (user_id, password_hash)
                         VALUES (?, ?)"
                    );

                    $historyInsert->execute([
                        (int) $student['user_id'],
                        $passwordHash
                    ]);

                } else {

                    $userUpdate = $pdo->prepare(
                        "UPDATE users
                         SET
                            full_name = ?,
                            username = ?
                         WHERE id = ?
                           AND role = 'student'"
                    );

                    $userUpdate->execute([
                        $fullName,
                        $username,
                        (int) $student['user_id']
                    ]);
                }

                /* تغییر پرونده دانش‌آموز */

                $studentUpdate = $pdo->prepare(
                    "UPDATE students
                     SET
                        class_id = ?,
                        student_number = ?,
                        birth_date = ?,
                        gender = ?
                     WHERE id = ?
                       AND user_id = ?"
                );

                $studentUpdate->execute([
                    $classId,
                    $studentNumber,
                    $birthDateValue,
                    $gender !== '' ? $gender : null,
                    $studentId,
                    (int) $student['user_id']
                ]);

                $pdo->commit();

                header('Location: students.php?status=updated');
                exit;

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    'Poodineh student edit error: ' .
                    $e->getMessage()
                );

                if (
                    $e instanceof PDOException &&
                    $e->getCode() === '23000'
                ) {

                    $message = 'نام کاربری یا شماره دانش‌آموزی تکراری است.';

                } else {

                    $message = 'ذخیره تغییرات انجام نشد. لطفاً دوباره بررسی کنید.';
                }

                $messageType = 'error';
            }
        }
    }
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

    <title>ویرایش دانش‌آموز | پودینه</title>

    <link
        rel="stylesheet"
        href="../assets/css/admin-dashboard.css"
    >

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/persian-datepicker@1.2.0/dist/css/persian-datepicker.min.css"
    >

    <style>
        .student-edit-panel {
            max-width: 720px;
            margin: 0 auto;
        }

        .student-edit-panel form {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .student-edit-panel label {
            margin-top: 8px;
        }

        .student-edit-panel input,
        .student-edit-panel select {
            width: 100%;
            box-sizing: border-box;
        }

        .student-edit-help {
            color: #aaa6c5;
            font-size: 12px;
            line-height: 1.8;
            margin-top: 3px;
        }

        .student-edit-panel button {
            margin-top: 20px;
        }
    </style>

<link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>

<body>

<div class="classes-page">

    <div class="classes-header">

        <div>
            <h1>ویرایش دانش‌آموز</h1>
            <p>تغییر اطلاعات حساب دانش‌آموز</p>
        </div>

        <a
            href="students.php"
            class="classes-back"
        >
            بازگشت به فهرست
        </a>

    </div>

    <?php if ($message !== ''): ?>

        <div class="classes-message <?php echo editStudentEscape($messageType); ?>">
            <?php echo editStudentEscape($message); ?>
        </div>

    <?php endif; ?>

    <section class="classes-panel student-edit-panel">

        <h2>
            <?php echo editStudentEscape($form['full_name']); ?>
        </h2>

        <form method="POST" autocomplete="off">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo editStudentEscape($csrfToken); ?>"
            >

            <input
                type="hidden"
                name="student_id"
                value="<?php echo (int) $student['id']; ?>"
            >

            <label for="full_name">
                نام و نام خانوادگی
            </label>

            <input
                type="text"
                id="full_name"
                name="full_name"
                maxlength="100"
                value="<?php echo editStudentEscape($form['full_name']); ?>"
                required
            >

            <label for="username">
                نام کاربری
            </label>

            <input
                type="text"
                id="username"
                name="username"
                maxlength="50"
                value="<?php echo editStudentEscape($form['username']); ?>"
                autocomplete="off"
                autocapitalize="off"
                spellcheck="false"
                required
            >

            <span class="student-edit-help">
                فقط حروف انگلیسی، عدد، نقطه، خط تیره و زیرخط مجاز است.
            </span>

            <label for="student_number">
                شماره دانش‌آموزی
            </label>

            <input
                type="text"
                id="student_number"
                name="student_number"
                maxlength="30"
                value="<?php echo editStudentEscape($form['student_number']); ?>"
                required
            >

            <label for="class_id">
                کلاس دانش‌آموز
            </label>

            <select
                id="class_id"
                name="class_id"
                required
            >

                <option value="">
                    انتخاب کلاس
                </option>

                <?php foreach ($classes as $class): ?>

                    <option
                        value="<?php echo (int) $class['id']; ?>"
                        <?php
                        echo (int) $class['id'] ===
                            (int) $form['class_id']
                            ? 'selected'
                            : '';
                        ?>
                    >

                        پایه
                        <?php
                        echo editStudentEscape(
                            editStudentPersianNumber($class['grade'])
                        );
                        ?>

                        - کلاس

                        <?php
                        echo editStudentEscape(
                            $class['class_name']
                        );
                        ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <label for="birth_date_display">
                تاریخ تولد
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
                value="<?php echo editStudentEscape($form['birth_date']); ?>"
            >

            <label for="gender">
                جنسیت
            </label>

            <select
                id="gender"
                name="gender"
            >

                <option
                    value=""
                    <?php echo $form['gender'] === '' ? 'selected' : ''; ?>
                >
                    انتخاب نشده
                </option>

                <option
                    value="male"
                    <?php echo $form['gender'] === 'male' ? 'selected' : ''; ?>
                >
                    پسر
                </option>

                <option
                    value="female"
                    <?php echo $form['gender'] === 'female' ? 'selected' : ''; ?>
                >
                    دختر
                </option>

            </select>

            <label for="new_password">
                رمز عبور جدید (اختیاری)
            </label>

            <input
                type="password"
                id="new_password"
                name="new_password"
                minlength="8"
                maxlength="100"
                autocomplete="new-password"
                placeholder="اگر تغییر نمی‌کنی خالی بگذار"
            >

            <span class="student-edit-help">
                اگر رمز جدید وارد کنی، دانش‌آموز در ورود بعدی مجبور به تغییر رمز می‌شود.
                رمز قبلی و رمزهای ثبت‌شده در تاریخچه قابل استفاده مجدد نیستند.
            </span>

            <button type="submit">
                ذخیره تغییرات
            </button>

        </form>

    </section>

</div>

<script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/persian-date@1.1.0/dist/persian-date.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/persian-datepicker@1.2.0/dist/js/persian-datepicker.min.js"></script>

<script>
$(document).ready(function () {

    var storedDate = $('#birth_date').val();

    /*
     * نمایش تاریخ میلادی ذخیره‌شده به‌صورت شمسی
     */
    if (storedDate) {

        var parts = storedDate.split('-');

        if (parts.length === 3) {

            var year = parseInt(parts[0], 10);
            var month = parseInt(parts[1], 10) - 1;
            var day = parseInt(parts[2], 10);

            var gregorianDate = new Date(
                year,
                month,
                day,
                12,
                0,
                0
            );

            var persianDateValue = new persianDate(gregorianDate)
                .toCalendar('persian')
                .toLocale('fa')
                .format('YYYY/MM/DD');

            $('#birth_date_display').val(persianDateValue);
        }
    }

    /*
     * تقویم شمسی
     */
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

        if (
            typeof start === 'number' &&
            typeof end === 'number'
        ) {
            this.setSelectionRange(start, end);
        }
    });
}
</script>

</body>
</html>
