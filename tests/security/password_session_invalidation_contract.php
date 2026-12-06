<?php
/**
 * Verify that changing or administratively resetting a password invalidates
 * all sessions carrying the previous password hash, without logging out the
 * session that performed its own password change.
 *
 * Run: php tests/security/password_session_invalidation_contract.php
 */

function passwordSessionAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$root = dirname(__DIR__, 2);
$login = file_get_contents($root . '/login.php');
$auth = file_get_contents($root . '/includes/auth.php');
$changePassword = file_get_contents($root . '/change_password.php');
$teacherAdmin = file_get_contents($root . '/admin/teachers.php');
$studentAdmin = file_get_contents($root . '/admin/student_edit.php');
$workflow = file_get_contents($root . '/.github/workflows/browser-smoke.yml');
$browserSmoke = file_get_contents($root . '/tests/browser/smoke.js');

passwordSessionAssert(
    $login !== false &&
    strpos($login, "\$_SESSION['auth_password_hash'] = (string) \$user['password_hash'];") !== false,
    'Successful login must bind the session to the password hash used for authentication.'
);

passwordSessionAssert(
    $auth !== false &&
    strpos($auth, 'password_hash,') !== false &&
    strpos($auth, "!hash_equals(\$_SESSION['auth_password_hash'], \$authUser['password_hash'])") !== false,
    'Protected role pages must reject sessions whose stored password hash is stale.'
);

passwordSessionAssert(
    $changePassword !== false &&
    strpos($changePassword, 'SELECT password_hash, role, is_active FROM users') !== false &&
    strpos($changePassword, "!hash_equals(\$_SESSION['auth_password_hash'], \$sessionAuthUser['password_hash'])") !== false &&
    strpos($changePassword, "header('Location: login.php?role=' . urlencode(\$role));") !== false,
    'The standalone password-change page must also reject stale sessions.'
);

passwordSessionAssert(
    strpos($changePassword, 'AND password_hash = ?') !== false &&
    strpos($changePassword, "\$_SESSION['auth_password_hash'] = \$newPasswordHash;") !== false,
    'Password updates must be conditional on the old hash and refresh only the current session.'
);

$commitPosition = strpos($changePassword, '$pdo->commit();');
$currentSessionPosition = strpos($changePassword, "\$_SESSION['auth_password_hash'] = \$newPasswordHash;");
$rotatePosition = strpos($changePassword, 'session_regenerate_id(true)');
passwordSessionAssert(
    $commitPosition !== false &&
    $currentSessionPosition > $commitPosition &&
    $rotatePosition > $currentSessionPosition,
    'The current session fingerprint must update after commit and before session rotation.'
);

passwordSessionAssert(
    $teacherAdmin !== false &&
    strpos($teacherAdmin, 'SET password_hash = ?,') !== false,
    'Administrative teacher password reset must replace the database hash.'
);

passwordSessionAssert(
    $studentAdmin !== false &&
    strpos($studentAdmin, "password_hash = ?,") !== false &&
    strpos($studentAdmin, "must_change_password = 1") !== false,
    'Administrative student password reset must replace the stored hash and require a new login password.'
);

passwordSessionAssert(
    $workflow !== false &&
    strpos($workflow, "SELECT password_hash FROM users WHERE id = ? LIMIT 1") !== false &&
    strpos($workflow, "\$_SESSION['auth_password_hash'] = is_string(\$sessionPasswordHash)") !== false,
    'Browser smoke sessions must be seeded with the matching password fingerprint.'
);

passwordSessionAssert(
    $browserSmoke !== false &&
    strpos($browserSmoke, '__ci_session.php?role=teacher&owner=1&stale_password=1') !== false &&
    strpos($browserSmoke, 'A session with a stale password fingerprint must be revoked') !== false,
    'Browser smoke must verify that a stale password session is redirected from a protected role page.'
);

/* Exercise the same fingerprint rule against a real SQLite row. */
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, password_hash TEXT NOT NULL)');
$oldHash = password_hash('OldPassword123!', PASSWORD_DEFAULT);
$newHash = password_hash('NewPassword456!', PASSWORD_DEFAULT);
$insert = $pdo->prepare('INSERT INTO users (id, password_hash) VALUES (1, ?)');
$insert->execute([$oldHash]);

$sessionHash = $oldHash;
$storedHash = $pdo->query('SELECT password_hash FROM users WHERE id = 1')->fetchColumn();
passwordSessionAssert(hash_equals($sessionHash, $storedHash), 'A newly authenticated session should initially match the stored password.');

$update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = 1');
$update->execute([$newHash]);
$storedHash = $pdo->query('SELECT password_hash FROM users WHERE id = 1')->fetchColumn();
passwordSessionAssert(!hash_equals($sessionHash, $storedHash), 'An older session must become invalid after an administrator password reset.');

$sessionHash = $newHash;
passwordSessionAssert(hash_equals($sessionHash, $storedHash), 'The session that completed its own password change must remain valid.');

echo "Password-change session invalidation contract passed." . PHP_EOL;
