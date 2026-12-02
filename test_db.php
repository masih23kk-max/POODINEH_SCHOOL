
<?php

ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "شروع تست اتصال...<br>";

require_once __DIR__ . '/config/database.php';

echo "فایل اتصال بارگذاری شد.<br>";

$stmt = $pdo->query("SELECT DATABASE()");
$databaseName = $stmt->fetchColumn();

echo "اتصال به دیتابیس موفق بود!<br>";
echo "نام دیتابیس: " .
    htmlspecialchars($databaseName, ENT_QUOTES, 'UTF-8');

?>
