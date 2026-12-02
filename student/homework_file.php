<?php
session_start();

date_default_timezone_set('Asia/Tehran');

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'student'
) {
    http_response_code(403);
    exit('دسترسی غیرمجاز');
}

require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];

$submissionId = isset($_GET['submission_id'])
    ? (int) $_GET['submission_id']
    : 0;

if ($submissionId <= 0) {
    http_response_code(400);
    exit('شناسه ارسال معتبر نیست');
}

/* بررسی مالکیت تصویر */

try {
    $stmt = $pdo->prepare(
        "SELECT sub.file_name
         FROM student_homework_submissions sub
         INNER JOIN students stu
            ON stu.id = sub.student_id
         WHERE sub.id = ?
           AND stu.user_id = ?
         LIMIT 1"
    );

    $stmt->execute([
        $submissionId,
        $userId
    ]);

    $submission = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $error) {
    http_response_code(500);
    exit('خطا در دریافت تصویر');
}

if (
    !$submission ||
    empty($submission['file_name'])
) {
    http_response_code(404);
    exit('تصویر پیدا نشد');
}

/* فقط نام فایل مجاز است */

$fileName = basename($submission['file_name']);

$uploadDirectory = realpath(
    __DIR__ . '/../uploads/homework_submissions'
);

if ($uploadDirectory === false) {
    http_response_code(404);
    exit('مسیر فایل پیدا نشد');
}

$filePath = realpath(
    $uploadDirectory . DIRECTORY_SEPARATOR . $fileName
);

/* جلوگیری از دسترسی به فایل خارج از پوشه */

if (
    $filePath === false ||
    strpos(
        $filePath,
        $uploadDirectory . DIRECTORY_SEPARATOR
    ) !== 0 ||
    !is_file($filePath)
) {
    http_response_code(404);
    exit('فایل پیدا نشد');
}

/* بررسی نوع واقعی فایل */

$finfo = finfo_open(FILEINFO_MIME_TYPE);

$mimeType = finfo_file($finfo, $filePath);

finfo_close($finfo);

$allowedMimeTypes = [
    'image/jpeg',
    'image/png',
    'image/webp'
];

if (!in_array($mimeType, $allowedMimeTypes, true)) {
    http_response_code(403);
    exit('نوع فایل مجاز نیست');
}

/* ارسال امن تصویر */

header('Content-Type: ' . $mimeType);
header('Content-Length: ' . filesize($filePath));
header('Content-Disposition: inline');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

readfile($filePath);
exit;