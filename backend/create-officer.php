<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/includes/app.php';
if ($argc !== 3) {
  fwrite(STDERR, "Usage: php backend/create-officer.php <student-number> <officer-email>\n");
  exit(2);
}
$studentNumber = strtoupper(trim($argv[1]));
$email = strtolower(trim($argv[2]));
if (!valid_student_number($studentNumber) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
  fwrite(STDERR, "Enter a valid PUP student number and officer email.\n"); exit(2);
}
$stmt = app_db()->prepare('SELECT m.person_id FROM person p JOIN member m ON m.person_id=p.person_id JOIN role r ON r.role_id=m.role_id WHERE p.student_id=? AND m.is_active=1 AND r.can_approve=1 LIMIT 1');
$stmt->bind_param('s', $studentNumber); $stmt->execute(); $member = $stmt->get_result()->fetch_assoc(); $stmt->close();
if (!$member) { fwrite(STDERR, "No active approving member matches that student number.\n"); exit(1); }
$personId = (int)$member['person_id'];
$stmt = app_db()->prepare('SELECT person_id FROM officer_account WHERE person_id=? OR LOWER(email)=? LIMIT 1');
$stmt->bind_param('is', $personId, $email); $stmt->execute(); $exists = $stmt->get_result()->fetch_assoc(); $stmt->close();
if ($exists) { fwrite(STDERR, "An officer account already exists for that member or email.\n"); exit(1); }
$password = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = app_db()->prepare('INSERT INTO officer_account (person_id,email,password_hash) VALUES (?,?,?)');
$stmt->bind_param('iss', $personId, $email, $hash); $stmt->execute(); $stmt->close();
fwrite(STDOUT, "Officer account created. Save this initial password now; it is shown only once:\n$password\n");
