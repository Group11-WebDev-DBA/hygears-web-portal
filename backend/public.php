<?php
require_once dirname(__DIR__) . '/includes/app.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  header('Allow: POST');
  exit('Method not allowed.');
}
require_csrf();
$action = (string)($_POST['action'] ?? '');

try {
  if ($action === 'reserve') {
    $studentNumber = strtoupper(post_value('student_number', 20));
    $email = strtolower(post_value('email', 100));
    $itemId = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999]]);
    $pickup = post_value('pickup_date', 10);
    $returnDate = post_value('return_date', 10);
    $purpose = post_value('purpose', 300);
    if (!valid_student_number($studentNumber) || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Enter the student number and email on your active member record.');
    if (!$itemId || !$quantity || !valid_date($pickup) || $pickup < date('Y-m-d')) throw new InvalidArgumentException('Choose an item, a valid quantity, and a pickup date from today onward.');
    if ($purpose === '') throw new InvalidArgumentException('Tell us what the item is for.');

    $db = app_db();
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
    flash('success', 'Your reservation is submitted and waiting for officer review. Keep the tracking reference below.');
    redirect(site_url('reserve.php?sent=1'));
  }

  if ($action === 'application') {
    $settings = active_recruitment_settings();
    $now = new DateTimeImmutable('now');
    if (!$settings || !(bool)$settings['is_enabled'] || $now < new DateTimeImmutable($settings['opens_at']) || $now > new DateTimeImmutable($settings['closes_at'])) {
      throw new DomainException('Applications are currently closed.');
    }
    $studentNumber = strtoupper(post_value('student_number', 20));
    $firstName = post_value('first_name', 50);
    $lastName = post_value('last_name', 50);
    $fullName = trim($firstName . ' ' . $lastName);
    $email = strtolower(post_value('email', 100));
    $contactNumber = post_value('contact_number', 20);
    $contactNumber = $contactNumber === '' ? null : $contactNumber;
    $facebookUrl = post_value('facebook_url', 255);
    $course = post_value('course', 100);
    $yearSection = post_value('year_section', 30);
    $committee = post_value('committee', 100);
    $reason = post_value('reason', 3000);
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
    $stmt = app_db()->prepare('INSERT INTO application (student_id,full_name,applicant_first_name,applicant_last_name,email,contact_number,facebook_url,course,year_section,preferred_committee,reason,recruitment_cycle) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->bind_param('ssssssssssss', $studentNumber, $fullName, $firstName, $lastName, $email, $contactNumber, $facebookUrl, $course, $yearSection, $committee, $reason, $settings['cycle_key']);
    try { $stmt->execute(); } catch (mysqli_sql_exception $exception) {
      if ($exception->getCode() === 1062) throw new DomainException('An application with this student number is already on file for this recruitment cycle.');
      throw $exception;
    }
    $stmt->close();
    clear_form_input('join');
    flash('success', 'Your application has been received. Officers will review it and contact you at the email provided.');
    redirect(site_url('join.php?sent=1'));
  }

  if ($action === 'attendance_checkin') {
    $token = strtolower(post_value('token', 32));
    $studentNumber = strtoupper(post_value('student_number', 20));
    $email = strtolower(post_value('email', 100));
    $notes = post_value('notes', 255);
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
      throw new InvalidArgumentException('This attendance QR link is invalid.');
    }
    if (!valid_student_number($studentNumber) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
      throw new InvalidArgumentException('Enter the student number and email on your active member record.');
    }

    $db = app_db();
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
    flash('success', 'Attendance recorded for ' . $session['event_title'] . '. Welcome, ' . $member['first_name'] . '!');
    redirect(site_url('attendance.php?t=' . urlencode($token) . '&checked_in=1'));
  }

  throw new InvalidArgumentException('Unknown form action.');
} catch (Throwable $exception) {
  if (isset($db) && $db instanceof mysqli) $db->rollback();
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
