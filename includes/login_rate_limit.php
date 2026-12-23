<?php
/**
 * Per-account and per-client login throttling.
 * Keys are one-way hashes; raw usernames and IP addresses are not stored.
 */

function poodinehLoginRateLimitKey($username, $ipAddress)
{
    $username = is_string($username) ? strtolower(trim($username)) : '';
    $ipAddress = is_string($ipAddress) ? $ipAddress : '';
    return hash('sha256', $username . "\0" . $ipAddress);
}

/**
 * Client-only key: slows down password spraying across many usernames
 * from one address.
 */
function poodinehLoginClientKey($ipAddress)
{
    $ipAddress = is_string($ipAddress) ? $ipAddress : '';
    return hash('sha256', "client\0" . $ipAddress);
}

function poodinehLoginIsLimited(PDO $pdo, $key, $limit = 10, $windowSeconds = 900)
{
    $key = is_string($key) ? $key : '';
    if (!preg_match('/^[a-f0-9]{64}$/D', $key)) {
        return true;
    }

    $cutoff = date('Y-m-d H:i:s', time() - max(1, (int) $windowSeconds));
    $cleanup = $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < ?');
    $cleanup->execute([$cutoff]);

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE attempt_key = ? AND attempted_at >= ?');
    $stmt->execute([$key, $cutoff]);
    return (int) $stmt->fetchColumn() >= max(1, (int) $limit);
}

function poodinehLoginRecordFailure(PDO $pdo, $key)
{
    if (!is_string($key) || !preg_match('/^[a-f0-9]{64}$/D', $key)) {
        return false;
    }

    $stmt = $pdo->prepare('INSERT INTO login_attempts (attempt_key, attempted_at) VALUES (?, ?)');
    return $stmt->execute([$key, date('Y-m-d H:i:s')]);
}

function poodinehLoginClearFailures(PDO $pdo, $key)
{
    if (!is_string($key) || !preg_match('/^[a-f0-9]{64}$/D', $key)) {
        return false;
    }

    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE attempt_key = ?');
    return $stmt->execute([$key]);
}