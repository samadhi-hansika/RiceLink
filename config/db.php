<?php
mysqli_report(MYSQLI_REPORT_OFF);

$dbHost = getenv('RICELINK_DB_HOST');
$dbUser = getenv('RICELINK_DB_USER');
$dbPass = getenv('RICELINK_DB_PASS');
$dbName = getenv('RICELINK_DB_NAME');
if ($dbPass === false) {
    $dbPass = '';
}

if (
    $dbHost === false || $dbHost === '' ||
    $dbUser === false || $dbUser === '' ||
    $dbName === false || !preg_match('/\A[a-zA-Z0-9_]+\z/', $dbName)
) {
    http_response_code(500);
    die('Database configuration is missing or invalid. Set the RICELINK_DB_HOST, RICELINK_DB_USER, and RICELINK_DB_NAME environment variables.');
}

$conn = new mysqli($dbHost, $dbUser, $dbPass);
if ($conn->connect_error) {
    die('Database Connection Error: ' . htmlspecialchars($conn->connect_error));
}

$conn->set_charset('utf8mb4');
$conn->query("CREATE DATABASE IF NOT EXISTS `{$dbName}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
if (!$conn->select_db($dbName)) {
    die('Database Selection Error: ' . htmlspecialchars($conn->error));
}

require_once __DIR__ . '/init_schema.php';
ricelink_ensure_schema($conn);
