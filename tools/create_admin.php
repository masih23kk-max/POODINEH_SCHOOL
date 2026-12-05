<?php
/*
 * Create the first school administrator from the command line.
 * Run from the project root: php tools/create_admin.php
 * This script deliberately refuses web requests.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('این ابزار فقط از خط فرمان اجرا می‌شود.');
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/password_policy.php';

function adminSetupPrompt($label)
{
    fwrite(STDOUT, $label . ': ');
    $value = fgets(STDIN);

    return $value === false ? '' : trim($value);
}

$fullName = adminSetupPrompt('نام و نام خانوادگی مدیر');
$username = adminSetupPrompt('نام کاربری مدیر');
$password = adminSetupPrompt('رمز عبور (هنگام تایپ نمایش داده می‌شود)');

if ($fullName === '' || $username === '' || $password === '') {
    fwrite(STDERR, "تمام فیلدها الزامی هستند.\n");
    exit(1);
}

if (strlen($fullName) > 100) {
    fwrite(STDERR, "نام مدیر نباید بیش از ۱۰۰ کاراکتر باشد.\n");
    exit(1);
}

if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
    fwrite(STDERR, "نام کاربری باید ۳ تا ۵۰ کاراکتر انگلیسی، عدد یا _ . - باشد.\n");
    exit(1);
}

if (!poodinehPasswordMeetsMinimumLength($password)) {
    fwrite(STDERR, "رمز عبور باید حداقل ۸ کاراکتر باشد.\n");
    exit(1);
}

if (!poodinehPasswordWithinHashLimit($password)) {
    fwrite(STDERR, "رمز عبور نباید بیش از ۷۲ بایت باشد تا هنگام هش‌سازی کوتاه نشود.\\n");
    exit(1);
}

try {
    $check = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $check->execute([$username]);

    if ($check->fetch(PDO::FETCH_ASSOC)) {
        fwrite(STDERR, "این نام کاربری قبلاً ثبت شده است.\n");
        exit(1);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    if ($passwordHash === false) {
        throw new RuntimeException('Password hashing failed.');
    }

    $insert = $pdo->prepare(
        'INSERT INTO users
            (username, password_hash, full_name, role, is_active, must_change_password)
         VALUES (?, ?, ?, \'admin\', 1, 1)'
    );

    $insert->execute([$username, $passwordHash, $fullName]);

    fwrite(STDOUT, "حساب مدیر ساخته شد. در اولین ورود باید رمز را تغییر دهد.\n");
    fwrite(STDOUT, "شناسه مدیر: " . (int) $pdo->lastInsertId() . "\n");
} catch (PDOException $error) {
    fwrite(STDERR, "خطا در ساخت حساب مدیر؛ اتصال و ساختار دیتابیس را بررسی کنید.\n");
    exit(1);
} catch (RuntimeException $error) {
    fwrite(STDERR, "خطا در ساخت هش رمز عبور.\n");
    exit(1);
}
