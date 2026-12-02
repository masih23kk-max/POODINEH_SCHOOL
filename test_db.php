<?php

// This diagnostic is intended for local command-line use only.
// Never expose database connection details through a public HTTP endpoint.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

ini_set('display_errors', '0');
error_reporting(E_ALL);

try {
    require_once __DIR__ . '/config/database.php';
    $pdo->query('SELECT 1');
    fwrite(STDOUT, "Database connection OK.\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Database connection failed. Check the local database configuration.\n");
    exit(1);
}
