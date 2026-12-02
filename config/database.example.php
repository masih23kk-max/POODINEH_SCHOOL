<?php
/*
 * Copy this file to config/database.php and update the credentials.
 * Keep database.php out of Git; it is intentionally ignored.
 */

$host = '127.0.0.1';
$dbname = 'poodineh_school';
$username = 'root';
$password = '';
$charset = 'utf8mb4';

$dsn = 'mysql:host=' . $host . ';dbname=' . $dbname . ';charset=' . $charset;

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

$pdo = new PDO($dsn, $username, $password, $options);
