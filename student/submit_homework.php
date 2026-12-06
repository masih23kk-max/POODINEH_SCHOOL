
<?php
$requiredRole = 'student';

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

date_default_timezone_set('Asia/Tehran');

$userId = (int) $_SESSION['user_id'];

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

$message = '';
$homework = null;
$submission = null;
$student = null;
$studentId = 0;
$classId = 0;

$homeworkId = isset($_POST['homework_id'])
    ? (int) $_POST['homework_id']
    : (isset($_GET['homework_id']) ? (int) $_GET['homework_id'] : 0);

if ($homeworkId <= 0) {
    exit('شناسه تکلیف معتبر نیست.');
}

/* توکن امنیتی فرم */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

try {
    /* دریافت اطلاعات دانش‌آموز */

    $stmt = $pdo->prepare("
        SELECT id, class_id
        FROM students
        WHERE user_id = ?
        LIMIT 1
    ");

    $stmt->execute([$userId]);

    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        exit('اطلاعات دانش‌آموز پیدا نشد.');
    }

    if (empty($student['class_id'])) {
        exit('برای حساب شما کلاسی تعیین نشده است.');
    }

    $studentId = (int) $student['id'];
    $classId = (int) $student['class_id'];

    /* بررسی تعلق تکلیف به کلاس دانش‌آموز */

    $stmt = $pdo->prepare("
        SELECT
            h.id,
            h.title,
            h.description,
            h.subject_name,
            h.due_at
        FROM teacher_homework h
        INNER JOIN classes active_class
            ON active_class.id = h.class_id
           AND active_class.is_active = 1
        WHERE h.id = ?
          AND h.class_id = ?
          AND h.is_active = 1
        LIMIT 1
    ");

    $stmt->execute([
        $homeworkId,
        $classId
    ]);

    $homework = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$homework) {
        exit('این تکلیف برای کلاس شما وجود ندارد یا غیرفعال شده است.');
    }

    /* دریافت ارسال قبلی */

    $stmt = $pdo->prepare("
        SELECT
            id,
            answer_text,
            file_name,
            status,
            teacher_feedback,
            grade,
            submitted_at
        FROM student_homework_submissions
        WHERE homework_id = ?
          AND student_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $homeworkId,
        $studentId
    ]);

    $submission = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $error) {
    exit('خطا در دریافت اطلاعات تکلیف. لطفاً دیتابیس را بررسی کنید.');
}

/*
 * فقط ارسال اولیه یا ارسال نیازمند اصلاح
 * قابل ویرایش است.
 */

$canEdit = !$submission ||
    $submission['status'] === 'needs_revision';

/* پردازش فرم */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $postedToken = isset($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (
        !is_string($postedToken) ||
        !hash_equals($csrfToken, $postedToken)
    ) {
        $message = 'درخواست معتبر نیست. صفحه را تازه‌سازی کنید.';

    } elseif (!$canEdit) {

        $message = 'این تکلیف قبلاً ارسال شده و در حال بررسی یا بررسی‌شده است. امکان ویرایش وجود ندارد.';

    } else {

        $answerText = isset($_POST['answer_text']) && is_string($_POST['answer_text'])
            ? trim($_POST['answer_text'])
            : '';

        $oldFileName = $submission &&
            !empty($submission['file_name'])
                ? basename($submission['file_name'])
                : null;

        $fileName = $oldFileName;
        $newUploadedFile = null;
        $uploadError = '';

        /* بررسی تصویر */

        if (
            isset($_FILES['homework_image']) &&
            $_FILES['homework_image']['error'] !== UPLOAD_ERR_NO_FILE
        ) {

            $file = $_FILES['homework_image'];

            if ($file['error'] !== UPLOAD_ERR_OK) {

                if (
                    $file['error'] === UPLOAD_ERR_INI_SIZE ||
                    $file['error'] === UPLOAD_ERR_FORM_SIZE
                ) {
                    $uploadError = 'حجم تصویر بیش از حد مجاز است.';
                } else {
                    $uploadError = 'هنگام بارگذاری تصویر خطا رخ داد.';
                }

            } elseif ($file['size'] > 5 * 1024 * 1024) {

                $uploadError = 'حجم تصویر نباید بیشتر از ۵ مگابایت باشد.';

            } elseif (!is_uploaded_file($file['tmp_name'])) {

                $uploadError = 'فایل بارگذاری‌شده معتبر نیست.';

            } else {

                $allowedTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp'
                ];

                $fileInfo = finfo_open(FILEINFO_MIME_TYPE);

                if ($fileInfo === false) {

                    $uploadError = 'بررسی نوع تصویر امکان‌پذیر نیست.';

                } else {

                    $mimeType = finfo_file(
                        $fileInfo,
                        $file['tmp_name']
                    );

                    finfo_close($fileInfo);

                    $imageInfo = @getimagesize($file['tmp_name']);

                    if (
                        !isset($allowedTypes[$mimeType]) ||
                        $imageInfo === false ||
                        !isset($imageInfo['mime']) ||
                        $imageInfo['mime'] !== $mimeType
                    ) {

                        $uploadError = 'فقط تصویر معتبر JPG، PNG یا WEBP مجاز است.';

                    } else {

                        $uploadDirectory = __DIR__
                            . '/../uploads/homework_submissions/';

                        if (
                            !is_dir($uploadDirectory) &&
                            !mkdir($uploadDirectory, 0755, true)
                        ) {

                            $uploadError = 'ساخت پوشه ذخیره تصویر ناموفق بود.';

                        } elseif (!is_writable($uploadDirectory)) {

                            $uploadError = 'پوشه ذخیره تصویر قابل نوشتن نیست.';

                        } else {

                            /*
                             * جلوگیری از دسترسی مستقیم به فایل‌ها
                             * در سرور Apache
                             */

                            $htaccessPath = $uploadDirectory . '.htaccess';
                            $htaccessContent = "# Uploaded homework files are served only through ownership-checked PHP endpoints.\n"
                                . "<IfModule mod_authz_core.c>\n"
                                . "    Require all denied\n"
                                . "</IfModule>\n"
                                . "<IfModule !mod_authz_core.c>\n"
                                . "    Order allow,deny\n"
                                . "    Deny from all\n"
                                . "</IfModule>\n";
                            $existingProtection = is_file($htaccessPath)
                                ? @file_get_contents($htaccessPath)
                                : false;

                            if ($existingProtection !== $htaccessContent) {
                                $protectionWrite = @file_put_contents(
                                    $htaccessPath,
                                    $htaccessContent,
                                    LOCK_EX
                                );

                                if (
                                    $protectionWrite === false ||
                                    @file_get_contents($htaccessPath) !== $htaccessContent
                                ) {
                                    $uploadError = 'ایمن‌سازی پوشه ذخیره تصویر ناموفق بود.';
                                }
                            }

                            if ($uploadError === '') {
                                $newFileName = bin2hex(random_bytes(16))
                                    . '.'
                                    . $allowedTypes[$mimeType];

                                $destination = $uploadDirectory . $newFileName;

                                if (move_uploaded_file($file['tmp_name'], $destination)) {
                                    $fileName = $newFileName;
                                    $newUploadedFile = $destination;
                                } else {
                                    $uploadError = 'ذخیره تصویر ناموفق بود.';
                                }
                            }
                        }
                    }
                }
            }
        }

        if ($uploadError !== '') {

            $message = $uploadError;

        } elseif ($answerText === '' && !$fileName) {

            $message = 'لطفاً پاسخ متنی یا تصویر تکلیف را وارد کنید.';

        } else {

            try {

                $pdo->beginTransaction();

                /*
                 * بررسی مجدد ارسال قبلی داخل تراکنش
                 * برای جلوگیری از تغییر وضعیت هم‌زمان
                 */

                $lockClause = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                    ? ''
                    : ' FOR UPDATE';

                $stmt = $pdo->prepare("
                    SELECT id, status, file_name
                    FROM student_homework_submissions
                    WHERE homework_id = ?
                      AND student_id = ?
                    LIMIT 1
                " . $lockClause);

                $stmt->execute([
                    $homeworkId,
                    $studentId
                ]);

                $currentSubmission = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($currentSubmission) {

                    if (
                        $currentSubmission['status'] !== 'needs_revision'
                    ) {
                        throw new Exception(
                            'این تکلیف دیگر قابل ویرایش نیست.'
                        );
                    }

                    $currentOldFileName = !empty(
                        $currentSubmission['file_name']
                    )
                        ? basename($currentSubmission['file_name'])
                        : null;

                    $stmt = $pdo->prepare("
                        UPDATE student_homework_submissions
                        SET
                            answer_text = ?,
                            file_name = ?,
                            status = 'submitted',
                            teacher_feedback = NULL,
                            grade = NULL,
                            submitted_at = CURRENT_TIMESTAMP
                        WHERE id = ?
                          AND student_id = ?
                          AND homework_id = ?
                    ");

                    $stmt->execute([
                        $answerText,
                        $fileName,
                        (int) $currentSubmission['id'],
                        $studentId,
                        $homeworkId
                    ]);

                    $oldFileName = $currentOldFileName;

                } else {

                    $stmt = $pdo->prepare("
                        INSERT INTO student_homework_submissions
                        (
                            homework_id,
                            student_id,
                            answer_text,
                            file_name,
                            status,
                            submitted_at
                        )
                        VALUES (?, ?, ?, ?, 'submitted', CURRENT_TIMESTAMP)
                    ");

                    $stmt->execute([
                        $homeworkId,
                        $studentId,
                        $answerText,
                        $fileName
                    ]);
                }

                $pdo->commit();

                /*
                 * حذف فایل قبلی فقط پس از ثبت موفق
                 * و در صورت جایگزینی با فایل جدید
                 */

                if (
                    $newUploadedFile &&
                    $oldFileName &&
                    $oldFileName !== $fileName
                ) {

                    $oldFilePath = __DIR__
                        . '/../uploads/homework_submissions/'
                        . basename($oldFileName);

                    if (is_file($oldFilePath)) {
                        @unlink($oldFilePath);
                    }
                }

                header('Location: homework.php?submitted=1');
                exit;

            } catch (Exception $error) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                /* حذف فایل جدید در صورت شکست ثبت */

                if (
                    $newUploadedFile &&
                    is_file($newUploadedFile)
                ) {
                    @unlink($newUploadedFile);
                }

                if ($error instanceof PDOException) {
                    // Never expose SQL, table names, or driver details to students.
                    $message = 'ثبت پاسخ ناموفق بود. لطفاً دوباره تلاش کنید.';
                } else {
                    $message = $error->getMessage();

                    if ($message === '') {
                        $message = 'ثبت پاسخ ناموفق بود. لطفاً دوباره تلاش کنید.';
                    }
                }
            }
        }
    }
}

/* وضعیت قابل نمایش */

$statusLabels = [
    'submitted'      => 'ارسال شده؛ در انتظار بررسی معلم',
    'reviewed'       => 'بررسی شده',
    'needs_revision' => 'نیازمند اصلاح'
];

$currentStatus = $submission
    ? $submission['status']
    : '';

?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>ارسال تکلیف | پودینه</title>

    <link
        rel="stylesheet"
        href="../assets/css/student-dashboard.css"
    >

    <style>
        body {
            background: #11101b;
            color: #f5f2ff;
            font-family: Tahoma, Arial, sans-serif;
        }

        .submission-page {
            max-width: 850px;
            margin: 35px auto;
            padding: 20px;
        }

        .submission-panel {
            background: #1c1a2a;
            border: 1px solid rgba(169,154,255,.2);
            border-radius: 22px;
            padding: 28px;
            box-shadow: 0 15px 40px rgba(0,0,0,.2);
        }

        .submission-panel h1 {
            color: #a99aff;
            font-size: 24px;
        }

        .homework-description {
            color: #c9c4dc;
            line-height: 2;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .form-group {
            margin-top: 22px;
        }

        .form-group label {
            display: block;
            margin-bottom: 10px;
            color: #ded9f3;
        }

        .form-group textarea {
            width: 100%;
            min-height: 150px;
            box-sizing: border-box;
            background: #11101b;
            border: 1px solid #39344f;
            border-radius: 14px;
            padding: 15px;
            color: #fff;
            font: inherit;
            resize: vertical;
        }

        .form-group input[type="file"] {
            width: 100%;
            box-sizing: border-box;
            background: #11101b;
            border: 1px solid #39344f;
            border-radius: 14px;
            padding: 14px;
            color: #ddd;
        }

        .submit-button {
            margin-top: 25px;
            border: none;
            border-radius: 13px;
            padding: 13px 25px;
            background: #a99aff;
            color: #171326;
            font: inherit;
            font-weight: bold;
            cursor: pointer;
        }

        .submit-button:hover {
            background: #c1b6ff;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #7de0c0;
            text-decoration: none;
        }

        .message {
            padding: 13px;
            border-radius: 12px;
            margin: 15px 0;
            background: rgba(255,177,125,.12);
            color: #ffb17d;
            line-height: 1.8;
        }

        .status-box {
            padding: 14px;
            border-radius: 12px;
            margin: 18px 0;
            background: rgba(169,154,255,.10);
            border: 1px solid rgba(169,154,255,.2);
            color: #c9c0ff;
            line-height: 1.9;
        }

        .feedback-box {
            margin-top: 15px;
            padding: 14px;
            border-radius: 12px;
            background: rgba(255,177,125,.10);
            color: #ffb17d;
            line-height: 1.9;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .existing-file {
            margin-top: 12px;
            color: #7de0c0;
            font-size: 13px;
            line-height: 1.8;
        }

        .locked-form {
            opacity: .75;
        }

        @media (max-width: 600px) {
            .submission-page {
                margin: 15px auto;
                padding: 12px;
            }

            .submission-panel {
                padding: 20px;
            }
        }
    </style>
<link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>

<body>

<div class="submission-page">

    <a href="homework.php" class="back-link">
        ← بازگشت به تکالیف
    </a>

    <div class="submission-panel">

        <h1><?php echo e($homework['title']); ?></h1>

        <p>
            درس:
            <?php echo e($homework['subject_name']); ?>
        </p>

        <div class="homework-description">
            <?php echo e($homework['description']); ?>
        </div>

        <?php if ($submission): ?>

            <div class="status-box">
                وضعیت ارسال:
                <strong>
                    <?php
                    echo e(
                        isset($statusLabels[$currentStatus])
                            ? $statusLabels[$currentStatus]
                            : 'ثبت شده'
                    );
                    ?>
                </strong>

                <?php if ($submission['grade'] !== null && $submission['grade'] !== ''): ?>
                    <br>
                    نمره:
                    <?php echo e($submission['grade']); ?>
                    از ۲۰
                <?php endif; ?>
            </div>

            <?php if (!empty($submission['teacher_feedback'])): ?>

                <div class="feedback-box">
                    <strong>بازخورد معلم:</strong>
                    <br>
                    <?php echo e($submission['teacher_feedback']); ?>
                </div>

            <?php endif; ?>

        <?php endif; ?>

        <?php if ($message !== ''): ?>

            <div class="message">
                <?php echo e($message); ?>
            </div>

        <?php endif; ?>

        <?php if ($canEdit): ?>

            <form
                method="POST"
                enctype="multipart/form-data"
            >

                <input
                    type="hidden"
                    name="homework_id"
                    value="<?php echo (int) $homeworkId; ?>"
                >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo e($csrfToken); ?>"
                >

                <div class="form-group">

                    <label for="answer_text">
                        پاسخ متنی
                    </label>

                    <textarea
                        name="answer_text"
                        id="answer_text"
                        placeholder="پاسخ تکلیف را اینجا بنویس..."
                    ><?php
                        echo e(
                            isset($_POST['answer_text'])
                                ? $_POST['answer_text']
                                : ($submission['answer_text'] ?? '')
                        );
                    ?></textarea>

                </div>

                <div class="form-group">

                    <label for="homework_image">
                        تصویر انجام تکلیف
                    </label>

                    <input
                        type="file"
                        name="homework_image"
                        id="homework_image"
                        accept=".jpg,.jpeg,.png,.webp"
                    >

                    <small>
                        حداکثر حجم تصویر: ۵ مگابایت
                    </small>

                    <?php if ($submission && !empty($submission['file_name'])): ?>

                        <div class="existing-file">
                            قبلاً تصویری برای این تکلیف ارسال کرده‌اید.
                            اگر تصویر جدید انتخاب نکنید، تصویر قبلی حفظ می‌شود.
                        </div>

                    <?php endif; ?>

                </div>

                <button
                    type="submit"
                    class="submit-button"
                >
                    <?php
                    echo $submission
                        ? 'ارسال اصلاح‌شده'
                        : 'ارسال تکلیف';
                    ?>
                </button>

            </form>

        <?php else: ?>

            <div class="status-box">
                پاسخ شما ثبت شده است.
                <?php if ($currentStatus === 'reviewed'): ?>
                    معلم تکلیف شما را بررسی کرده است؛ ویرایش ارسال‌شده امکان‌پذیر نیست.
                <?php else: ?>
                    تا زمان بررسی معلم، امکان تغییر پاسخ وجود ندارد.
                <?php endif; ?>
            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
