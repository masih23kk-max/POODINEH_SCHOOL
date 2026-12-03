<?php

$requiredRole = 'admin';

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

date_default_timezone_set('Asia/Tehran');


function import_e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}


function import_english_numbers($value)
{
    return str_replace(
        array(
            '۰','۱','۲','۳','۴','۵','۶','۷','۸','۹',
            '٠','١','٢','٣','٤','٥','٦','٧','٨','٩'
        ),
        array(
            '0','1','2','3','4','5','6','7','8','9',
            '0','1','2','3','4','5','6','7','8','9'
        ),
        (string) $value
    );
}


/* ساخت رمز تصادفی */

function import_generate_password($length = 12)
{
    $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower = 'abcdefghijkmnopqrstuvwxyz';
    $digits = '23456789';
    $symbols = '!@#$%';

    $all = $upper . $lower . $digits . $symbols;

    $password = array(
        $upper[random_int(0, strlen($upper) - 1)],
        $lower[random_int(0, strlen($lower) - 1)],
        $digits[random_int(0, strlen($digits) - 1)],
        $symbols[random_int(0, strlen($symbols) - 1)]
    );

    for ($i = count($password); $i < $length; $i++) {
        $password[] = $all[
            random_int(0, strlen($all) - 1)
        ];
    }

    for ($i = count($password) - 1; $i > 0; $i--) {

        $j = random_int(0, $i);

        $temp = $password[$i];

        $password[$i] = $password[$j];

        $password[$j] = $temp;
    }

    return implode('', $password);
}


/* تبدیل نام فارسی به نام کاربری انگلیسی */

function import_username_base($fullName)
{
    $map = array(
        'ا'=>'a','آ'=>'a','أ'=>'a','إ'=>'e',
        'ب'=>'b','پ'=>'p','ت'=>'t','ث'=>'s',
        'ج'=>'j','چ'=>'ch','ح'=>'h','خ'=>'kh',
        'د'=>'d','ذ'=>'z','ر'=>'r','ز'=>'z',
        'ژ'=>'zh','س'=>'s','ش'=>'sh','ص'=>'s',
        'ض'=>'z','ط'=>'t','ظ'=>'z','ع'=>'a',
        'غ'=>'gh','ف'=>'f','ق'=>'q','ک'=>'k',
        'ك'=>'k','گ'=>'g','ل'=>'l','م'=>'m',
        'ن'=>'n','و'=>'v','ؤ'=>'u','ه'=>'h',
        'ة'=>'h','ی'=>'i','ي'=>'i','ئ'=>'i'
    );

    $name = trim((string) $fullName);

    $name = strtr($name, $map);

    $name = strtolower($name);

    $name = preg_replace(
        '/[^a-z0-9]+/',
        '.',
        $name
    );

    $name = trim($name, '.');

    if ($name === '') {
        $name = 'student';
    }

    return substr($name, 0, 40);
}


/* توکن امنیتی فرم */

if (empty($_SESSION['students_import_token'])) {

    $_SESSION['students_import_token'] =
        bin2hex(random_bytes(32));
}

$importToken = $_SESSION['students_import_token'];


/* متغیرهای صفحه */

$message = '';

$error = '';

$importErrors = array();

$studentsRows = array();

$printCredentials = array();


/* دریافت اطلاعات چاپی پس از ثبت */

if (
    isset($_SESSION['students_import_credentials']) &&
    is_array($_SESSION['students_import_credentials'])
) {

    $printCredentials =
        $_SESSION['students_import_credentials'];

    unset($_SESSION['students_import_credentials']);

    $message =
        'دانش‌آموزها ثبت شدند. برگه‌های اطلاعات ورود را چاپ و تحویل دهید.';
}


/* دریافت کلاس‌های فعال */

$classQuery = $pdo->query("
    SELECT id, grade, class_name
    FROM classes
    WHERE is_active = 1
      AND grade IN (7, 8, 9)
    ORDER BY grade, class_name
");

$allClasses = $classQuery->fetchAll(PDO::FETCH_ASSOC);


/* مقادیر فرم */

$selectedGrade = '';

$selectedClassId = '';

$studentsData = '';


/* پردازش فرم */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $postedToken =
        isset($_POST['import_token']) &&
        is_string($_POST['import_token'])
            ? $_POST['import_token']
            : '';

    if (!hash_equals($importToken, $postedToken)) {

        $importErrors[] =
            'درخواست نامعتبر است. صفحه را تازه‌سازی و دوباره امتحان کن.';

    } else {

        $selectedGrade =
            isset($_POST['grade'])
                ? (string) (int) $_POST['grade']
                : '';

        $selectedClassId =
            isset($_POST['class_id'])
                ? (string) (int) $_POST['class_id']
                : '';

        $studentsData =
            isset($_POST['students_data']) &&
            is_string($_POST['students_data'])
                ? trim($_POST['students_data'])
                : '';

        $grade = (int) $selectedGrade;

        $classId = (int) $selectedClassId;


        /* بررسی پایه */

        if (!in_array($grade, array(7, 8, 9), true)) {

            $importErrors[] =
                'پایه انتخاب‌شده معتبر نیست.';
        }


        /* بررسی کلاس */

        if ($classId <= 0) {

            $importErrors[] =
                'لطفاً کلاس را انتخاب کن.';
        }


        /* بررسی خالی نبودن اطلاعات */

        if ($studentsData === '') {

            $importErrors[] =
                'اطلاعات دانش‌آموزها خالی است.';
        }


        /* اطمینان از تعلق کلاس به پایه */

        $classRow = null;

        if (empty($importErrors)) {

            foreach ($allClasses as $class) {

                if (
                    (int) $class['id'] === $classId &&
                    (int) $class['grade'] === $grade
                ) {

                    $classRow = $class;

                    break;
                }
            }

            if ($classRow === null) {

                $importErrors[] =
                    'کلاس انتخاب‌شده متعلق به این پایه نیست یا فعال نیست.';
            }
        }


        /* بررسی ردیف‌های دانش‌آموز */

        if (empty($importErrors)) {

            $lines = preg_split(
                '/\r\n|\r|\n/',
                $studentsData
            );

            $seenNationalIds = array();

            foreach ($lines as $lineIndex => $line) {

                $line = trim($line);

                if ($line === '') {
                    continue;
                }

                $columns = explode("\t", $line);

                if (count($columns) < 2) {

                    $importErrors[] =
                        'خط ' . ($lineIndex + 1) .
                        ': نام و کد ملی باید با Tab جدا شوند.';

                    continue;
                }

                $fullName = trim($columns[0]);

                $nationalId = import_english_numbers(
                    trim($columns[1])
                );


                if ($fullName === '') {

                    $importErrors[] =
                        'خط ' . ($lineIndex + 1) .
                        ': نام دانش‌آموز خالی است.';

                    continue;
                }


                if (mb_strlen($fullName, 'UTF-8') > 100) {

                    $importErrors[] =
                        'خط ' . ($lineIndex + 1) .
                        ': نام بیش از حد طولانی است (حداکثر ۱۰۰ نویسه).';

                    continue;
                }


                if (!preg_match('/^[0-9]{10}$/', $nationalId)) {

                    $importErrors[] =
                        'خط ' . ($lineIndex + 1) .
                        ': کد ملی باید دقیقاً ۱۰ رقم باشد.';

                    continue;
                }


                if (isset($seenNationalIds[$nationalId])) {

                    $importErrors[] =
                        'خط ' . ($lineIndex + 1) .
                        ': کد ملی در همین فهرست تکراری است.';

                    continue;
                }


                $seenNationalIds[$nationalId] = true;


                $studentsRows[] = array(
                    'full_name' => $fullName,
                    'national_id' => $nationalId
                );
            }


            if (count($studentsRows) > 100) {

                $importErrors[] =
                    'در هر بار ورود حداکثر ۱۰۰ دانش‌آموز وارد کن.';
            }


            if (
                count($studentsRows) === 0 &&
                empty($importErrors)
            ) {

                $importErrors[] =
                    'هیچ ردیف معتبر برای ثبت پیدا نشد.';
            }
        }


        /* ثبت دانش‌آموزها در دیتابیس */

        if (empty($importErrors)) {

            try {

                $pdo->beginTransaction();


                /* بررسی شماره دانش‌آموزی تکراری */

                $numberCheck = $pdo->prepare("
                    SELECT id
                    FROM students
                    WHERE student_number = ?
                    LIMIT 1
                ");


                /* بررسی نام کاربری تکراری */

                $usernameCheck = $pdo->prepare("
                    SELECT id
                    FROM users
                    WHERE username = ?
                    LIMIT 1
                ");


                /* ساخت حساب کاربری */

                $userInsert = $pdo->prepare("
                    INSERT INTO users
                    (
                        username,
                        password_hash,
                        full_name,
                        role,
                        is_active,
                        must_change_password
                    )
                    VALUES (?, ?, ?, 'student', 1, 1)
                ");


                /* ثبت تاریخچه رمز */

                $historyInsert = $pdo->prepare("
                    INSERT INTO password_history
                    (
                        user_id,
                        password_hash
                    )
                    VALUES (?, ?)
                ");


                /* ساخت پرونده دانش‌آموز */

                $studentInsert = $pdo->prepare("
                    INSERT INTO students
                    (
                        user_id,
                        class_id,
                        student_number,
                        birth_date,
                        gender
                    )
                    VALUES (?, ?, ?, NULL, NULL)
                ");


                $createdCredentials = array();

                $reservedUsernames = array();


                foreach ($studentsRows as $studentRow) {

                    $nationalId =
                        $studentRow['national_id'];

                    $fullName =
                        $studentRow['full_name'];


                    /* بررسی شماره دانش‌آموزی */

                    $numberCheck->execute(
                        array($nationalId)
                    );

                    if ($numberCheck->fetch(PDO::FETCH_ASSOC)) {

                        throw new Exception(
                            'شماره دانش‌آموزی ' .
                            $nationalId .
                            ' قبلاً در سامانه ثبت شده است.'
                        );
                    }


                    /* ساخت نام کاربری یکتا */

                    $base = import_username_base($fullName);

                    $suffix = 1;

                    while (true) {

                        $candidate =
                            $base .
                            ($suffix > 1 ? $suffix : '');

                        $username = substr(
                            $candidate,
                            0,
                            50
                        );


                        if (
                            isset(
                                $reservedUsernames[$username]
                            )
                        ) {

                            $suffix++;

                            continue;
                        }


                        $usernameCheck->execute(
                            array($username)
                        );

                        if (
                            !$usernameCheck->fetch(
                                PDO::FETCH_ASSOC
                            )
                        ) {

                            break;
                        }

                        $suffix++;
                    }


                    $reservedUsernames[$username] = true;


                    /* ساخت رمز اولیه */

                    $password =
                        import_generate_password(12);


                    /* هش کردن رمز */

                    $passwordHash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );


                    if ($passwordHash === false) {

                        throw new Exception(
                            'Password hashing failed.'
                        );
                    }


                    /* ثبت کاربر */

                    $userInsert->execute(
                        array(
                            $username,
                            $passwordHash,
                            $fullName
                        )
                    );


                    $userId = (int) $pdo->lastInsertId();


                    /* ثبت رمز در تاریخچه */

                    $historyInsert->execute(
                        array(
                            $userId,
                            $passwordHash
                        )
                    );


                    /* ثبت پرونده دانش‌آموز */

                    $studentInsert->execute(
                        array(
                            $userId,
                            $classId,
                            $nationalId
                        )
                    );


                    /* آماده‌سازی برگه اطلاعات ورود */

                    $createdCredentials[] = array(
                        'full_name' => $fullName,
                        'username' => $username,
                        'password' => $password,
                        'class_label' =>
                            'پایه ' .
                            $grade .
                            ' - کلاس ' .
                            $classRow['class_name']
                    );
                }


                /* نهایی کردن ثبت */

                $pdo->commit();


                /* ذخیره موقت اطلاعات چاپ */

                $_SESSION['students_import_credentials'] =
                    $createdCredentials;


                /* تولید توکن جدید */

                $_SESSION['students_import_token'] =
                    bin2hex(random_bytes(32));


                /* جلوگیری از ثبت مجدد با Refresh */

                header(
                    'Location: students_import.php?created=1'
                );

                exit;


            } catch (Exception $exception) {

                if ($pdo->inTransaction()) {

                    $pdo->rollBack();
                }


                error_log(
                    'Poodineh bulk student import error: ' .
                    $exception->getMessage()
                );


                if (
                    strpos(
                        $exception->getMessage(),
                        'قبلاً در سامانه ثبت شده'
                    ) !== false
                ) {

                    $importErrors[] =
                        $exception->getMessage();

                } else {

                    $importErrors[] =
                        'ثبت گروهی انجام نشد. احتمالاً اطلاعات تکراری است یا ساختار دیتابیس نیاز به بررسی دارد.';
                }
            }
        }
    }
}


/* تبدیل اعداد به فارسی */

function import_persian_number($number)
{
    return str_replace(
        array(
            '0','1','2','3','4','5','6','7','8','9'
        ),
        array(
            '۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'
        ),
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

<title>ورود گروهی دانش‌آموزان | پودینه</title>

<link
    rel="stylesheet"
    href="../assets/css/admin-dashboard.css"
>

<style>

body {
    background: #11101b;
    color: #f5f3ff;
}

.import-wrap {
    max-width: 1000px;
    margin: 30px auto;
    padding: 20px;
}

.import-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.import-head h1 {
    margin: 0;
    color: #f5f3ff;
    font-size: 25px;
}

.import-head p {
    color: #aaa6c5;
    line-height: 1.9;
}

.import-back {
    color: #c9c0ff;
    text-decoration: none;
    background: #1c1a2a;
    padding: 11px 16px;
    border-radius: 12px;
}

.import-panel {
    background: #1c1a2a;
    border: 1px solid #302c40;
    border-radius: 18px;
    padding: 24px;
    margin-bottom: 20px;
}

.import-panel label {
    display: block;
    margin: 14px 0 8px;
    color: #d9d4f4;
}

.import-panel select,
.import-panel textarea {
    width: 100%;
    box-sizing: border-box;
    background: #11101b;
    color: #fff;
    border: 1px solid #343047;
    border-radius: 11px;
    padding: 13px;
    font: inherit;
}

.import-panel select {
    height: 48px;
}

.import-panel textarea {
    resize: vertical;
    min-height: 230px;
    line-height: 1.9;
    direction: rtl;
}

.import-help {
    color: #aaa6c5;
    font-size: 13px;
    line-height: 2;
}

.import-button {
    border: 0;
    border-radius: 11px;
    padding: 13px 22px;
    background: #a99aff;
    color: #171326;
    font: inherit;
    font-weight: bold;
    cursor: pointer;
    margin-top: 18px;
}

.import-message {
    padding: 14px 18px;
    border-radius: 12px;
    margin: 16px 0;
    background: rgba(125,224,192,.1);
    color: #7de0c0;
}

.import-errors {
    padding: 14px 18px;
    border-radius: 12px;
    margin: 16px 0;
    background: rgba(255,177,125,.1);
    color: #ffb17d;
    line-height: 2;
}

.import-errors ul {
    margin: 8px 0;
}

.credential-sheet {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 8px;
}

.credential-card {
    border: 1px solid #c9c9c9;
    border-radius: 8px;
    background: #fff;
    color: #111;
    padding: 10px;
    min-height: 120px;
    box-sizing: border-box;
    break-inside: avoid;
}

.credential-card h3 {
    font-size: 13px;
    text-align: center;
    margin: 0 0 8px;
    color: #111;
}

.credential-card p {
    font-size: 11px;
    margin: 4px 0;
    line-height: 1.6;
    color: #111;
    overflow-wrap: anywhere;
}

.credential-card b {
    font-weight: bold;
}

.print-btn {
    display: block;
    margin: 18px auto;
    background: #7de0c0;
    color: #111;
    border: 0;
    border-radius: 10px;
    padding: 12px 20px;
    font: inherit;
    cursor: pointer;
}

@media (max-width: 700px) {

    .credential-sheet {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .import-wrap {
        padding: 12px;
    }

    .import-panel {
        padding: 16px;
    }
}

@media print {

    body {
        background: #fff !important;
        color: #000 !important;
    }

    body * {
        visibility: hidden !important;
    }

    #credentials-print,
    #credentials-print * {
        visibility: visible !important;
    }

    #credentials-print {
        position: absolute;
        top: 0;
        right: 0;
        width: 100%;
        margin: 0;
        padding: 0;
        background: #fff;
        color: #000;
    }

    .credential-sheet {
        grid-template-columns: repeat(4, 1fr);
        gap: 5mm;
    }

    .credential-card {
        height: 48mm;
        min-height: 0;
        border: 1px solid #777;
        border-radius: 3mm;
        padding: 3mm;
    }

    .credential-card h3 {
        font-size: 10pt;
    }

    .credential-card p {
        font-size: 8pt;
    }

    .print-btn {
        display: none !important;
    }

    .credential-card:nth-child(20n) {
        break-after: page;
        page-break-after: always;
    }

    @page {
        size: A4 portrait;
        margin: 8mm;
    }
}

</style>

<link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>

<body>

<div class="import-wrap">

    <div class="import-head">

        <div>

            <h1>ورود گروهی دانش‌آموزان</h1>

            <p>
                انتخاب پایه و کلاس، سپس واردکردن فهرست دانش‌آموزان از Excel
            </p>

        </div>

        <a
            class="import-back"
            href="students.php"
        >
            بازگشت به مدیریت دانش‌آموزان
        </a>

    </div>


    <?php if ($message !== ''): ?>

        <div class="import-message">
            <?php echo import_e($message); ?>
        </div>

    <?php endif; ?>


    <?php if (!empty($printCredentials)): ?>

        <section
            class="import-panel"
            id="credentials-print"
        >

            <h2>برگه‌های اطلاعات ورود</h2>

            <p class="import-help">
                این برگه‌ها را چاپ و به دانش‌آموزان تحویل بده.
                کد ملی در برگه چاپی نمایش داده نمی‌شود.
            </p>

            <div class="credential-sheet">

                <?php foreach ($printCredentials as $credential): ?>

                    <div class="credential-card">

                        <h3>اطلاعات ورود پودینه</h3>

                        <p>
                            نام:
                            <b>
                                <?php
                                echo import_e(
                                    $credential['full_name']
                                );
                                ?>
                            </b>
                        </p>

                        <p>
                            کلاس:
                            <?php
                            echo import_e(
                                $credential['class_label']
                            );
                            ?>
                        </p>

                        <p>
                            نام کاربری:
                            <b dir="ltr">
                                <?php
                                echo import_e(
                                    $credential['username']
                                );
                                ?>
                            </b>
                        </p>

                        <p>
                            رمز اولیه:
                            <b dir="ltr">
                                <?php
                                echo import_e(
                                    $credential['password']
                                );
                                ?>
                            </b>
                        </p>

                        <p>
                            پس از ورود، رمز را تغییر دهید.
                        </p>

                    </div>

                <?php endforeach; ?>

            </div>

            <button
                type="button"
                class="print-btn"
                onclick="window.print()"
            >
                چاپ برگه‌ها
            </button>

        </section>

    <?php endif; ?>


    <section class="import-panel">

        <h2>انتخاب کلاس و اطلاعات دانش‌آموزان</h2>

        <p class="import-help">
            از Excel دو ستون نام و نام خانوادگی و کد ملی را انتخاب و کپی کن.
            هر دانش‌آموز باید در یک ردیف باشد و بین دو ستون Tab قرار بگیرد.
            حداکثر ۱۰۰ دانش‌آموز در هر بار؛ پیشنهاد می‌شود هر بار حدود ۴۰ نفر وارد کنی.
        </p>


        <form
            method="POST"
            autocomplete="off"
        >

            <input
                type="hidden"
                name="import_token"
                value="<?php echo import_e($importToken); ?>"
            >


            <label for="grade">
                انتخاب پایه
            </label>

            <select
                name="grade"
                id="grade"
                required
            >

                <option value="">
                    انتخاب پایه
                </option>

                <option
                    value="7"
                    <?php
                    echo $selectedGrade === '7'
                        ? 'selected'
                        : '';
                    ?>
                >
                    پایه هفتم
                </option>

                <option
                    value="8"
                    <?php
                    echo $selectedGrade === '8'
                        ? 'selected'
                        : '';
                    ?>
                >
                    پایه هشتم
                </option>

                <option
                    value="9"
                    <?php
                    echo $selectedGrade === '9'
                        ? 'selected'
                        : '';
                    ?>
                >
                    پایه نهم
                </option>

            </select>


            <label for="class_id">
                انتخاب کلاس
            </label>

            <select
                name="class_id"
                id="class_id"
                required
            >

                <option value="">
                    ابتدا پایه را انتخاب کن
                </option>

            </select>


            <label for="students_data">
                اطلاعات دانش‌آموزها
            </label>

            <textarea
                name="students_data"
                id="students_data"
                rows="15"
                placeholder="نام و نام خانوادگی [Tab] کد ملی"
            ><?php echo import_e($studentsData); ?></textarea>


            <button
                class="import-button"
                type="submit"
            >
                بررسی و ثبت دانش‌آموزها
            </button>

        </form>


        <?php if (
            $_SERVER['REQUEST_METHOD'] === 'POST' &&
            !empty($importErrors)
        ): ?>

            <div class="import-errors">

                <strong>
                    بررسی انجام نشد یا ثبت با خطا روبه‌رو شد:
                </strong>

                <ul>

                    <?php foreach ($importErrors as $importError): ?>

                        <li>
                            <?php
                            echo import_e($importError);
                            ?>
                        </li>

                    <?php endforeach; ?>

                </ul>

                <?php if (!empty($studentsRows)): ?>

                    ردیف‌های دارای قالب درست:
                    <?php echo count($studentsRows); ?>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </section>

</div>


<script>

var allClasses = <?php
echo json_encode(
    $allClasses,
    JSON_UNESCAPED_UNICODE
);
?>;

var gradeSelect =
    document.getElementById('grade');

var classSelect =
    document.getElementById('class_id');

var previousClassId = <?php
echo json_encode($selectedClassId);
?>;


function fillClasses()
{
    var selectedGrade = gradeSelect.value;

    classSelect.innerHTML =
        '<option value="">انتخاب کلاس</option>';

    for (var i = 0; i < allClasses.length; i++) {

        if (
            String(allClasses[i].grade) ===
            selectedGrade
        ) {

            var option =
                document.createElement('option');

            option.value =
                allClasses[i].id;

            option.textContent =
                allClasses[i].class_name;

            if (
                String(allClasses[i].id) ===
                String(previousClassId)
            ) {

                option.selected = true;
            }

            classSelect.appendChild(option);
        }
    }
}


gradeSelect.addEventListener(
    'change',
    function () {

        previousClassId = '';

        fillClasses();
    }
);


fillClasses();

</script>

</body>
</html>