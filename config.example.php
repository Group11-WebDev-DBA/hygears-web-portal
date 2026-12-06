<?php
// Copy this file to config.php and fill in your own details.
// config.php is ignored by git, so your password stays on your laptop.

$DB_HOST = "localhost";
$DB_USER = "root";
$DB_PASS = "";            // XAMPP's default root password is empty
$DB_NAME = "hygears_db";
$DB_PORT = 3307;          // XAMPP's configured MariaDB port in this installation

// Optional officer invitation email settings. Keep real credentials in the
// ignored config.php (or an external HYGEARS_CONFIG_PATH file), never in Git.
$APP_PUBLIC_URL = "";                 // Example: https://club.example.org
$SMTP_HOST = "";
$SMTP_PORT = 587;
$SMTP_ENCRYPTION = "tls";             // tls, ssl, or blank for a trusted relay
$SMTP_USERNAME = "";
$SMTP_PASSWORD = "";
$SMTP_FROM_ADDRESS = "";
$SMTP_FROM_NAME = "PUP Hygears";
