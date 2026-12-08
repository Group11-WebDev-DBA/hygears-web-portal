<?php
declare(strict_types=1);

/**
 * Handle attendance_session_open action.
 * Validates times, checks purpose exists, inserts a new attendance_session row with a random token.
 */
function handle_attendance_session_open(mysqli $db, array $officer, array $post): void {
  $eventTitle = trim((string)($post['event_title'] ?? ''));
  if (mb_strlen($eventTitle, 'UTF-8') > 80) throw new InvalidArgumentException('One of the form fields is too long.');
  $purposeId = filter_var($post['purpose_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  $opens = trim((string)($post['opens_at'] ?? ''));
  if (mb_strlen($opens, 'UTF-8') > 16) throw new InvalidArgumentException('One of the form fields is too long.');
  $closes = trim((string)($post['closes_at'] ?? ''));
  if (mb_strlen($closes, 'UTF-8') > 16) throw new InvalidArgumentException('One of the form fields is too long.');

  $openDate = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $opens); $openErrors = DateTimeImmutable::getLastErrors();
  $closeDate = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $closes); $closeErrors = DateTimeImmutable::getLastErrors();
  $openValid = $openDate && $openDate->format('Y-m-d\TH:i') === $opens && (!$openErrors || ($openErrors['warning_count'] === 0 && $openErrors['error_count'] === 0));
  $closeValid = $closeDate && $closeDate->format('Y-m-d\TH:i') === $closes && (!$closeErrors || ($closeErrors['warning_count'] === 0 && $closeErrors['error_count'] === 0));
  if ($eventTitle === '' || !$purposeId || !$openValid || !$closeValid || $closeDate <= $openDate) {
    throw new InvalidArgumentException('Enter an event label, choose a purpose, and set a closing time later than the opening time.');
  }

  $stmt = $db->prepare('SELECT purpose_id FROM purpose WHERE purpose_id=? LIMIT 1');
  $stmt->bind_param('i', $purposeId); $stmt->execute(); $purposeExists = $stmt->get_result()->fetch_row(); $stmt->close();
  if (!$purposeExists) throw new DomainException('Selected purpose does not exist.');

  $token = bin2hex(random_bytes(16));
  $personId = (int)$officer['person_id'];
  $openSql = $openDate->format('Y-m-d H:i:s');
  $closeSql = $closeDate->format('Y-m-d H:i:s');
  $stmt = $db->prepare('INSERT INTO attendance_session (event_title,purpose_id,token,opens_at,closes_at,created_by) VALUES (?,?,?,?,?,?)');
  $stmt->bind_param('sisssi', $eventTitle, $purposeId, $token, $openSql, $closeSql, $personId);
  $stmt->execute(); $stmt->close();
  flash('success', 'QR session "' . $eventTitle . '" is ready. Display it in the clubroom for members to scan.');
}

/**
 * Handle attendance_session_close action.
 * Sets closed_at on an open attendance_session row.
 */
function handle_attendance_session_close(mysqli $db, array $post): void {
  $sessionId = filter_var($post['session_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  if (!$sessionId) throw new InvalidArgumentException('Choose a valid QR session.');
  $stmt = $db->prepare('UPDATE attendance_session SET closed_at=NOW() WHERE session_id=? AND closed_at IS NULL');
  $stmt->bind_param('i', $sessionId); $stmt->execute(); $affected = $stmt->affected_rows; $stmt->close();
  if ($affected < 1) throw new DomainException('That QR session is already closed or could not be found.');
  flash('success', 'QR attendance session closed.');
}

/**
 * Handle attendance_sign_out action.
 * Records time_out on an open attendance row.
 */
function handle_attendance_sign_out(mysqli $db, array $post): void {
  $attendanceId = filter_var($post['attendance_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  if (!$attendanceId) throw new InvalidArgumentException('Choose a valid attendance record.');
  $stmt = $db->prepare('UPDATE attendance SET time_out=IF(NOW()>time_in,NOW(),DATE_ADD(time_in,INTERVAL 1 SECOND)) WHERE attendance_id=? AND time_out IS NULL');
  $stmt->bind_param('i', $attendanceId); $stmt->execute(); $affected = $stmt->affected_rows; $stmt->close();
  if ($affected < 1) throw new DomainException('That attendance record is already signed out or could not be found.');
  flash('success', 'Member marked as signed out.');
}

/**
 * Handle purpose_save action.
 */
function handle_purpose_save(mysqli $db, array $post): void {
  $name = trim((string)($post['purpose_name'] ?? ''));
  if (mb_strlen($name, 'UTF-8') > 50) throw new InvalidArgumentException('One of the form fields is too long.');
  if ($name === '') throw new InvalidArgumentException('Enter a purpose name.');
  $stmt = $db->prepare('INSERT INTO purpose (name) VALUES (?)');
  $stmt->bind_param('s', $name); $stmt->execute(); $stmt->close();
  flash('success', 'Purpose added.');
}

/**
 * Handle purpose_remove action.
 * Blocks removal when attendance, session, or request records reference the purpose.
 */
function handle_purpose_remove(mysqli $db, array $post): void {
  $purposeId = filter_var($post['purpose_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  if (!$purposeId) throw new InvalidArgumentException('Choose a valid purpose.');
  $check = $db->prepare('SELECT (SELECT COUNT(*) FROM attendance WHERE purpose_id=?) + (SELECT COUNT(*) FROM attendance_session WHERE purpose_id=?) + (SELECT COUNT(*) FROM item_request WHERE purpose_id=?) AS refs');
  $check->bind_param('iii', $purposeId, $purposeId, $purposeId); $check->execute(); $inUse = (int)$check->get_result()->fetch_assoc()['refs']; $check->close();
  if ($inUse > 0) throw new DomainException('This purpose cannot be removed because existing attendance, session, or request records reference it.');
  $stmt = $db->prepare('DELETE FROM purpose WHERE purpose_id=?');
  $stmt->bind_param('i', $purposeId); $stmt->execute(); $affected = $stmt->affected_rows; $stmt->close();
  if ($affected < 1) throw new DomainException('Purpose not found.');
  flash('success', 'Purpose removed.');
}
