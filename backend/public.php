<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/app.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  header('Allow: POST');
  exit('Method not allowed.');
}
require_csrf();
$action = (string)($_POST['action'] ?? '');

// ---------------------------------------------------------------------------
// Action handlers
// Each function throws InvalidArgumentException or DomainException on error.
// On success it returns void; session writes (clear_form_input, created_request)
// happen inside the function because they belong to the success path.
// flash() and redirect() stay in the dispatcher below.
// ---------------------------------------------------------------------------

function handle_reserve(mysqli $db, array $post): void {
  $studentNumber = strtoupper(trim((string)($post['student_number'] ?? '')));
  if (mb_strlen($studentNumber, 'UTF-8') > 20) throw new InvalidArgumentException('One of the form fields is too long.');
  $email = strtolower(trim((string)($post['email'] ?? '')));
  if (mb_strlen($email, 'UTF-8') > 100) throw new InvalidArgumentException('One of the form fields is too long.');
  $itemId = filter_var($post['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  $quantity = filter_var($post['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999]]);
  $pickup = trim((string)($post['pickup_date'] ?? ''));
  if (mb_strlen($pickup, 'UTF-8') > 10) throw new InvalidArgumentException('One of the form fields is too long.');
  $returnDate = trim((string)($post['return_date'] ?? ''));
  if (mb_strlen($returnDate, 'UTF-8') > 10) throw new InvalidArgumentException('One of the form fields is too long.');
  $purpose = trim((string)($post['purpose'] ?? ''));
  if (mb_strlen($purpose, 'UTF-8') > 300) throw new InvalidArgumentException('One of the form fields is too long.');

  if (!valid_student_number($studentNumber) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    throw new InvalidArgumentException('Enter the student number and email on your active member record.');
  }
  if (!$itemId || !$quantity || !valid_date($pickup) || $pickup < date('Y-m-d')) {
    throw new InvalidArgumentException('Choose an item, a valid quantity, and a pickup date from today onward.');
  }
  if ($purpose === '') throw new InvalidArgumentException('Tell us what the item is for.');

  $db->begin_transaction();
  $memberStmt = $db->prepare('SELECT m.person_id FROM person p JOIN member m ON m.person_id=p.person_id WHERE p.student_id=? AND LOWER(m.email)=? AND m.is_active=1 FOR UPDATE');
  $memberStmt->bind_param('ss', $studentNumber, $email);
  $memberStmt->execute(); $member = $memberStmt->get_result()->fetch_assoc(); $memberStmt->close();
  if (!$member) throw new DomainException('We could not verify an active member with those details. Check the student number and registered email.');

  $itemStmt = $db->prepare('SELECT item_type FROM item WHERE item_id=? AND is_active=1 LIMIT 1');
  $itemStmt->bind_param('i', $itemId); $itemStmt->execute(); $item = $itemStmt->get_result()->fetch_assoc(); $itemStmt->close();
  if (!$item) throw new DomainException('That item is not available for reservation.');
  $dueDate = null;
  if ($item['item_type'] === 'tool') {
    if (!valid_date($returnDate) || $returnDate < $pickup) throw new InvalidArgumentException('Choose a return date on or after the pickup date.');
    $dueDate = $returnDate;
  }
  $available = available_stock((int)$itemId, true);
  if ($available === null || $available < $quantity) throw new DomainException('That quantity is no longer available. Please refresh the inventory and try again.');

  $reference = request_reference();
  $personId = (int)$member['person_id'];
  $requestStmt = $db->prepare("INSERT INTO item_request (request_code,requested_by,purpose_details,pickup_date,status) VALUES (?,?,?,?,'pending')");
  $requestStmt->bind_param('siss', $reference, $personId, $purpose, $pickup);
  $requestStmt->execute(); $requestId = (int)$requestStmt->insert_id; $requestStmt->close();
  $lineStmt = $db->prepare('INSERT INTO request_line (request_id,item_id,quantity,due_date) VALUES (?,?,?,?)');
  $lineStmt->bind_param('iiis', $requestId, $itemId, $quantity, $dueDate);
  $lineStmt->execute(); $lineStmt->close();
  $db->commit();

  clear_form_input('reserve');
  $_SESSION['created_request'] = ['reference' => $reference, 'item' => (string)$item['item_type'], 'pickup' => $pickup];
}

function handle_application(mysqli $db, array $post): void {
  $settings = active_recruitment_settings();
  $now = new DateTimeImmutable('now');
  if (!$settings || !(bool)$settings['is_enabled'] || $now < new DateTimeImmutable($settings['opens_at']) || $now > new DateTimeImmutable($settings['closes_at'])) {
    throw new DomainException('Applications are currently closed.');
  }
  $studentNumber = strtoupper(trim((string)($post['student_number'] ?? '')));
  if (mb_strlen($studentNumber, 'UTF-8') > 20) throw new InvalidArgumentException('One of the form fields is too long.');
  $firstName = trim((string)($post['first_name'] ?? ''));
  if (mb_strlen($firstName, 'UTF-8') > 50) throw new InvalidArgumentException('One of the form fields is too long.');
  $lastName = trim((string)($post['last_name'] ?? ''));
  if (mb_strlen($lastName, 'UTF-8') > 50) throw new InvalidArgumentException('One of the form fields is too long.');
  $fullName = trim($firstName . ' ' . $lastName);
  $email = strtolower(trim((string)($post['email'] ?? '')));
  if (mb_strlen($email, 'UTF-8') > 100) throw new InvalidArgumentException('One of the form fields is too long.');
  $contactNumber = trim((string)($post['contact_number'] ?? ''));
  if (mb_strlen($contactNumber, 'UTF-8') > 20) throw new InvalidArgumentException('One of the form fields is too long.');
  $contactNumber = $contactNumber === '' ? null : $contactNumber;
  $facebookUrl = trim((string)($post['facebook_url'] ?? ''));
  if (mb_strlen($facebookUrl, 'UTF-8') > 255) throw new InvalidArgumentException('One of the form fields is too long.');
  $course = trim((string)($post['course'] ?? ''));
  if (mb_strlen($course, 'UTF-8') > 100) throw new InvalidArgumentException('One of the form fields is too long.');
  $yearSection = trim((string)($post['year_section'] ?? ''));
  if (mb_strlen($yearSection, 'UTF-8') > 30) throw new InvalidArgumentException('One of the form fields is too long.');
  $committee = trim((string)($post['committee'] ?? ''));
  if (mb_strlen($committee, 'UTF-8') > 100) throw new InvalidArgumentException('One of the form fields is too long.');
  $reason = trim((string)($post['reason'] ?? ''));
  if (mb_strlen($reason, 'UTF-8') > 3000) throw new InvalidArgumentException('One of the form fields is too long.');

  $committees = ['Finance and Operations','Internal Affairs','Innovation and Research','External Affairs','Creative Media and Design'];
  if (!valid_student_number($studentNumber) || $firstName === '' || $lastName === '' || mb_strlen($fullName, 'UTF-8') > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) || ($contactNumber !== null && !preg_match('/^[0-9+().\s-]{7,20}$/', $contactNumber)) || $course === '' || $yearSection === '' || !in_array($committee, $committees, true) || mb_strlen($reason) < 30) {
    throw new InvalidArgumentException('Check each required field and include at least 30 characters about why you want to join.');
  }
  if ($facebookUrl !== '') {
    $parts = parse_url($facebookUrl);
    $host = strtolower((string)($parts['host'] ?? ''));
    if (!filter_var($facebookUrl, FILTER_VALIDATE_URL) || strtolower((string)($parts['scheme'] ?? '')) !== 'https' || !in_array($host, ['facebook.com', 'www.facebook.com', 'm.facebook.com'], true)) {
      throw new InvalidArgumentException('Enter an HTTPS Facebook profile link, or leave it blank.');
    }
  } else $facebookUrl = null;

  $stmt = $db->prepare('INSERT INTO application (student_id,full_name,applicant_first_name,applicant_last_name,email,contact_number,facebook_url,course,year_section,preferred_committee,reason,recruitment_cycle) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
  $stmt->bind_param('ssssssssssss', $studentNumber, $fullName, $firstName, $lastName, $email, $contactNumber, $facebookUrl, $course, $yearSection, $committee, $reason, $settings['cycle_key']);
  try { $stmt->execute(); } catch (mysqli_sql_exception $exception) {
    if ($exception->getCode() === 1062) throw new DomainException('An application with this student number is already on file for this recruitment cycle.');
    throw $exception;
  }
  $stmt->close();
  clear_form_input('join');
}

function handle_attendance_checkin(mysqli $db, array $post): void {
  $token = strtolower(trim((string)($post['token'] ?? '')));
  if (mb_strlen($token, 'UTF-8') > 32) throw new InvalidArgumentException('One of the form fields is too long.');
  $studentNumber = strtoupper(trim((string)($post['student_number'] ?? '')));
  if (mb_strlen($studentNumber, 'UTF-8') > 20) throw new InvalidArgumentException('One of the form fields is too long.');
  $email = strtolower(trim((string)($post['email'] ?? '')));
  if (mb_strlen($email, 'UTF-8') > 100) throw new InvalidArgumentException('One of the form fields is too long.');
  $notes = trim((string)($post['notes'] ?? ''));
  if (mb_strlen($notes, 'UTF-8') > 255) throw new InvalidArgumentException('One of the form fields is too long.');

  if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
    throw new InvalidArgumentException('This attendance QR link is invalid.');
  }
  if (!valid_student_number($studentNumber) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    throw new InvalidArgumentException('Enter the student number and email on your active member record.');
  }

  $db->begin_transaction();
  $sesStmt = $db->prepare(
    'SELECT session_id, event_title, purpose_id, opens_at, closes_at, closed_at
       FROM attendance_session
      WHERE token = ?
      LIMIT 1 FOR UPDATE'
  );
  $sesStmt->bind_param('s', $token);
  $sesStmt->execute();
  $session = $sesStmt->get_result()->fetch_assoc();
  $sesStmt->close();
  if (!$session) throw new DomainException('This attendance session could not be found.');
  if ($session['closed_at'] !== null) throw new DomainException('This attendance session has been closed by an officer.');
  $now = new DateTimeImmutable('now');
  if ($now < new DateTimeImmutable($session['opens_at'])) throw new DomainException('This attendance session is not open yet.');
  if ($now > new DateTimeImmutable($session['closes_at'])) throw new DomainException('This attendance session has already ended.');

  $memberStmt = $db->prepare(
    'SELECT m.person_id, p.first_name
       FROM person p
       JOIN member m ON m.person_id = p.person_id
      WHERE p.student_id = ? AND LOWER(m.email) = ? AND m.is_active = 1
      LIMIT 1 FOR UPDATE'
  );
  $memberStmt->bind_param('ss', $studentNumber, $email);
  $memberStmt->execute();
  $member = $memberStmt->get_result()->fetch_assoc();
  $memberStmt->close();
  if (!$member) {
    throw new DomainException('We could not verify an active member with those details. Check the student number and registered email.');
  }

  $personId = (int)$member['person_id'];
  $purposeId = (int)$session['purpose_id'];
  $sessionId = (int)$session['session_id'];
  $noteVal = $notes !== '' ? $notes : $session['event_title'];
  $insStmt = $db->prepare('INSERT INTO attendance (person_id, purpose_id, time_in, notes, session_id) VALUES (?, ?, NOW(), ?, ?)');
  $insStmt->bind_param('iisi', $personId, $purposeId, $noteVal, $sessionId);
  try {
    $insStmt->execute();
  } catch (mysqli_sql_exception $exception) {
    if ($exception->getCode() === 1062) {
      throw new DomainException('Your attendance has already been recorded for this session.');
    }
    throw $exception;
  }
  $insStmt->close();
  $db->commit();
  clear_form_input('attendance');

  // Store first name and event title on session so the dispatcher can build the flash.
  $_SESSION['_checkin_first_name'] = $member['first_name'];
  $_SESSION['_checkin_event_title'] = $session['event_title'];
}

// ---------------------------------------------------------------------------
// Dispatcher
// ---------------------------------------------------------------------------

try {
  $db = app_db();
  if ($action === 'reserve') {
    handle_reserve($db, $_POST);
    flash('success', 'Your reservation is submitted and waiting for officer review. Keep the tracking reference below.');
    redirect(site_url('reserve.php?sent=1'));
  }

  if ($action === 'application') {
    handle_application($db, $_POST);
    flash('success', 'Your application has been received. Officers will review it and contact you at the email provided.');
    redirect(site_url('join.php?sent=1'));
  }

  if ($action === 'attendance_checkin') {
    handle_attendance_checkin($db, $_POST);
    $firstName = (string)($_SESSION['_checkin_first_name'] ?? '');
    $eventTitle = (string)($_SESSION['_checkin_event_title'] ?? '');
    unset($_SESSION['_checkin_first_name'], $_SESSION['_checkin_event_title']);
    flash('success', 'Attendance recorded for ' . $eventTitle . '. Welcome, ' . $firstName . '!');
    $tok = strtolower(trim((string)($_POST['token'] ?? '')));
    redirect(site_url('attendance.php?t=' . urlencode($tok) . '&checked_in=1'));
  }

  throw new InvalidArgumentException('Unknown form action.');
} catch (Throwable $exception) {
  if (isset($db) && $db instanceof mysqli) $db->rollback();
  unset($_SESSION['_checkin_first_name'], $_SESSION['_checkin_event_title']);
  $formKey = match ($action) {
    'application' => 'join',
    'attendance_checkin' => 'attendance',
    default => 'reserve',
  };
  remember_form_input($formKey);
  if ($exception instanceof InvalidArgumentException || $exception instanceof DomainException) {
    flash('error', $exception->getMessage());
  } else {
    error_log('Hygears public action error: ' . $exception->getMessage());
    flash('error', 'We could not save that form right now. Please try again.');
  }
  if ($action === 'attendance_checkin') {
    $tok = strtolower(trim((string)($_POST['token'] ?? '')));
    $target = preg_match('/^[a-f0-9]{32}$/', $tok) ? 'attendance.php?t=' . urlencode($tok) : 'attendance.php';
    redirect(site_url($target));
  }
  redirect(site_url($action === 'application' ? 'join.php' : 'reserve.php'));
}
