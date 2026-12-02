<?php
require_once __DIR__ . '/../../includes/login_rate_limit.php';

function loginRateLimitAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE login_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, attempt_key CHAR(64) NOT NULL, attempted_at DATETIME NOT NULL)');
$pdo->exec('CREATE INDEX idx_login_attempt_key_time ON login_attempts (attempt_key, attempted_at)');

$key = poodinehLoginRateLimitKey('TestUser', '192.0.2.10');
loginRateLimitAssert(strlen($key) === 64, 'Attempt key must be a SHA-256 digest.');
loginRateLimitAssert($key === poodinehLoginRateLimitKey(' testuser ', '192.0.2.10'), 'Username key should normalize case and whitespace.');
loginRateLimitAssert($key !== poodinehLoginRateLimitKey('testuser', '192.0.2.11'), 'Different client IP should produce a different key.');
loginRateLimitAssert(!poodinehLoginIsLimited($pdo, $key, 3, 900), 'No attempts should not be limited.');
poodinehLoginRecordFailure($pdo, $key);
poodinehLoginRecordFailure($pdo, $key);
loginRateLimitAssert(!poodinehLoginIsLimited($pdo, $key, 3, 900), 'Attempts below threshold should remain allowed.');
poodinehLoginRecordFailure($pdo, $key);
loginRateLimitAssert(poodinehLoginIsLimited($pdo, $key, 3, 900), 'Threshold attempts should trigger rate limit.');
poodinehLoginClearFailures($pdo, $key);
loginRateLimitAssert(!poodinehLoginIsLimited($pdo, $key, 3, 900), 'Successful login reset should clear failures.');

$oldKey = poodinehLoginRateLimitKey('olduser', '192.0.2.10');
$oldTime = date('Y-m-d H:i:s', time() - 1800);
$insert = $pdo->prepare('INSERT INTO login_attempts (attempt_key, attempted_at) VALUES (?, ?)');
$insert->execute([$oldKey, $oldTime]);
loginRateLimitAssert(!poodinehLoginIsLimited($pdo, $oldKey, 3, 900), 'Expired attempts must not cause a lockout.');
echo "Login rate limit contract passed." . PHP_EOL;
