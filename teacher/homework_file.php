
<?php
$requiredRole = 'teacher';

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];

$submissionId = isset($_GET['submission_id'])
    ? (int) $_GET['submission_id']
    : 0;

if ($submissionId <= 0) {
    http_response_code(400);
    exit('شناسه ارسال معتبر نیست.');
}

try {

    /*
     * معلم فقط تصویر تکالیفی را می‌بیند
     * که خودش برای کلاس ثبت کرده است.
     */

    $stmt = $pdo->prepare("
        SELECT
            s.file_name
        FROM student_homework_submissions s

        INNER JOIN teacher_homework h
            ON h.id = s.homework_id

        WHERE s.id = ?
          AND h.teacher_id = ?

        LIMIT 1
    ");

    $stmt->execute([
        $submissionId,
        $userId
    ]);

    $submission = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $error) {

    http_response_code(500);
    exit('خطا در دریافت تصویر.');
}

if (
    !$submission ||
    empty($submission['file_name'])
) {
    http_response_code(404);
    exit('تصویری برای این ارسال پیدا نشد.');
}

/* فقط نام فایل ذخیره‌شده را قبول می‌کنیم */

$fileName = basename($submission['file_name']);

$uploadDirectory = realpath(
    __DIR__ . '/../uploads/homework_submissions'
);

if ($uploadDirectory === false) {
    http_response_code(404);
    exit('پوشه تصویر پیدا نشد.');
}

$filePath = realpath(
    $uploadDirectory . DIRECTORY_SEPARATOR . $fileName
);

/* اطمینان از قرار داشتن فایل در پوشه مجاز */

if (
    $filePath === false ||
    strpos(
        $filePath,
        $uploadDirectory . DIRECTORY_SEPARATOR
    ) !== 0 ||
    !is_file($filePath)
) {
    http_response_code(404);
    exit('فایل تصویر پیدا نشد.');
}

/* بررسی نوع واقعی فایل */

$fileInfo = finfo_open(FILEINFO_MIME_TYPE);

if ($fileInfo === false) {
    http_response_code(500);
    exit('بررسی نوع تصویر امکان‌پذیر نیست.');
}

$mimeType = finfo_file(
    $fileInfo,
    $filePath
);

finfo_close($fileInfo);

$allowedTypes = [
    'image/jpeg',
    'image/png',
    'image/webp'
];

if (!in_array($mimeType, $allowedTypes, true)) {
    http_response_code(403);
    exit('نوع فایل مجاز نیست.');
}

/* نمایش تصویر به مرورگر */

header('Content-Type: ' . $mimeType);
header('Content-Length: ' . filesize($filePath));
header('Content-Disposition: inline; filename="homework-image"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

readfile($filePath);
exit;
