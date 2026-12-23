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
loginRateLimitAssert(strlen(poodinehLoginClientKey('')) === 64, 'Client key must exist for an empty address.');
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

$clientKey = poodinehLoginClientKey('192.0.2.10');
loginRateLimitAssert(strlen($clientKey) === 64, 'Client key must be a SHA-256 digest.');
loginRateLimitAssert($clientKey === poodinehLoginClientKey('192.0.2.10'), 'Client key must be stable per address.');
loginRateLimitAssert($clientKey !== poodinehLoginClientKey('192.0.2.11'), 'Different clients must get different keys.');
loginRateLimitAssert($clientKey !== poodinehLoginRateLimitKey('anything', '192.0.2.10'), 'Client key must not collide with account keys.');

/* Password spraying from one address across many usernames */
$sprayClientKey = poodinehLoginClientKey('192.0.2.99');
for ($i = 1; $i <= 3; $i++) {
    /* The login form records one account key and one client key per failure. */
    poodinehLoginRecordFailure($pdo, poodinehLoginRateLimitKey('sprayed' . $i, '192.0.2.99'));
    poodinehLoginRecordFailure($pdo, $sprayClientKey);
}
loginRateLimitAssert(poodinehLoginIsLimited($pdo, $sprayClientKey, 3, 900), 'Client-wide limit must count failures across usernames.');
loginRateLimitAssert(!poodinehLoginIsLimited($pdo, poodinehLoginRateLimitKey('sprayed1', '192.0.2.99'), 3, 900), 'Account limit stays separate from the client limit.');
/* A successful account login must not reset failures accumulated by the whole client. */
$clientWideKey = poodinehLoginClientKey('192.0.2.77');
for ($i = 1; $i <= 3; $i++) {
    poodinehLoginRecordFailure($pdo, poodinehLoginRateLimitKey('client-user' . $i, '192.0.2.77'));
    poodinehLoginRecordFailure($pdo, $clientWideKey);
}
poodinehLoginClearFailures($pdo, poodinehLoginRateLimitKey('client-user1', '192.0.2.77'));
loginRateLimitAssert(poodinehLoginIsLimited($pdo, $clientWideKey, 3, 900), 'Successful account login must not clear client-wide password-spray failures.');

$oldKey = poodinehLoginRateLimitKey('olduser', '192.0.2.10');
$oldTime = date('Y-m-d H:i:s', time() - 1800);
$insert = $pdo->prepare('INSERT INTO login_attempts (attempt_key, attempted_at) VALUES (?, ?)');
$insert->execute([$oldKey, $oldTime]);
loginRateLimitAssert(!poodinehLoginIsLimited($pdo, $oldKey, 3, 900), 'Expired attempts must not cause a lockout.');
echo "Login rate limit contract passed." . PHP_EOL;