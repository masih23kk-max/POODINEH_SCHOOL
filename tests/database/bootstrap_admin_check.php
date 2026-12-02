<?php
require_once __DIR__ . '/../../config/database.php';

$statement = $pdo->prepare(
    'SELECT username, password_hash, role, is_active, must_change_password
     FROM users WHERE username = ? LIMIT 1'
);
$statement->execute(['ci_bootstrap']);
$user = $statement->fetch(PDO::FETCH_ASSOC);

if (!$user
    || $user['role'] !== 'admin'
    || (int) $user['is_active'] !== 1
    || (int) $user['must_change_password'] !== 1
    || !password_verify('CI_bootstrap_local_only', $user['password_hash'])) {
    fwrite(STDERR, "Initial administrator CLI setup did not create the expected protected account.\n");
    exit(1);
}

fwrite(STDOUT, "Initial administrator CLI setup passed.\n");
