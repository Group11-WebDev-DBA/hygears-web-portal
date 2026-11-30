<?php
declare(strict_types=1);

// Shared mysqli connection. Keep detailed connection errors in the PHP log.
$configPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';
if (!is_file($configPath)) {
  http_response_code(503);
  exit('The site is not configured yet. Copy config.example.php to config.php and set the local database connection.');
}

require $configPath;
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
  $conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME, (int)$DB_PORT);
  $conn->set_charset('utf8mb4');
  // MySQL/MariaDB on this XAMPP install uses UTC at the server level while
  // the app displays and schedules dates in Manila local time.
  $conn->query("SET time_zone = '+08:00'");
} catch (mysqli_sql_exception $exception) {
  error_log('Hygears database connection error: ' . $exception->getMessage());
  http_response_code(503);
  exit('The database is unavailable. Check the local XAMPP database settings and try again.');
}
