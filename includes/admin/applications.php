<?php
declare(strict_types=1);

/**
 * Internal helper — called only from handle_application_review while inside an open transaction.
 * Finds an existing active member record for the applicant's student ID, or creates person + member rows.
 * Returns ['person_id' => int, 'new_member' => bool].
 * Throws DomainException when an inactive member record already exists.
 */
function _find_or_create_member_for_application(mysqli $db, array $application, string $firstName, string $lastName, ?string $phone): array {
  $studentId = (string)$application['student_id'];
  $email = (string)$application['email'];

  $stmt = $db->prepare('SELECT person_id,first_name,last_name FROM person WHERE student_id=? FOR UPDATE');
  $stmt->bind_param('s', $studentId); $stmt->execute(); $person = $stmt->get_result()->fetch_assoc(); $stmt->close();

  if ($person) {
    $memberPersonId = (int)$person['person_id'];
    $stmt = $db->prepare('SELECT is_active FROM member WHERE person_id=? FOR UPDATE');
    $stmt->bind_param('i', $memberPersonId); $stmt->execute(); $existingMember = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if ($existingMember && !(bool)$existingMember['is_active']) {
      throw new DomainException('This student already has an inactive member record. Review that membership separately before accepting this application.');
    }
    if (!$existingMember) {
      // Person exists but has no member row — create one.
      $stmt = $db->prepare('SELECT role_id FROM role WHERE name=\'Member\' LIMIT 1'); $stmt->execute(); $memberRole = $stmt->get_result()->fetch_assoc(); $stmt->close();
      if (!$memberRole) throw new RuntimeException('The Member role is missing from the database.');
      $stmt = $db->prepare('UPDATE person SET contact_number=? WHERE person_id=?'); $stmt->bind_param('si', $phone, $memberPersonId); $stmt->execute(); $stmt->close();
      $roleId = (int)$memberRole['role_id']; $joinedOn = date('Y-m-d');
      $stmt = $db->prepare('INSERT INTO member (person_id,role_id,email,is_active,joined_on) VALUES (?,?,?,1,?)');
      $stmt->bind_param('iiss', $memberPersonId, $roleId, $email, $joinedOn); $stmt->execute(); $stmt->close();
      return ['person_id' => $memberPersonId, 'new_member' => true];
    }
    // Active member already exists — just link.
    return ['person_id' => $memberPersonId, 'new_member' => false];
  }

  // No person row at all — create person + member.
  $stmt = $db->prepare('INSERT INTO person (student_id,first_name,last_name,contact_number) VALUES (?,?,?,?)');
  $stmt->bind_param('ssss', $studentId, $firstName, $lastName, $phone); $stmt->execute(); $memberPersonId = (int)$stmt->insert_id; $stmt->close();
  $stmt = $db->prepare('SELECT role_id FROM role WHERE name=\'Member\' LIMIT 1'); $stmt->execute(); $memberRole = $stmt->get_result()->fetch_assoc(); $stmt->close();
  if (!$memberRole) throw new RuntimeException('The Member role is missing from the database.');
  $roleId = (int)$memberRole['role_id']; $joinedOn = date('Y-m-d');
  $stmt = $db->prepare('INSERT INTO member (person_id,role_id,email,is_active,joined_on) VALUES (?,?,?,1,?)');
  $stmt->bind_param('iiss', $memberPersonId, $roleId, $email, $joinedOn); $stmt->execute(); $stmt->close();
  return ['person_id' => $memberPersonId, 'new_member' => true];
}

/**
 * Handle application_review action.
 * Accepts, declines, or updates the reviewing status of an application.
 * On accept, creates or links an active member record inside the same transaction.
 */
function handle_application_review(mysqli $db, array $officer, array $post): void {
  $applicationId = filter_var($post['application_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  $status = (string)($post['status'] ?? '');
  if (!$applicationId || !in_array($status, ['reviewing','accepted','rejected'], true)) throw new InvalidArgumentException('Choose a valid application status.');

  $firstName = trim((string)($post['applicant_first_name'] ?? ''));
  if (mb_strlen($firstName, 'UTF-8') > 50) throw new InvalidArgumentException('One of the form fields is too long.');
  $lastName = trim((string)($post['applicant_last_name'] ?? ''));
  if (mb_strlen($lastName, 'UTF-8') > 50) throw new InvalidArgumentException('One of the form fields is too long.');
  $contactNumber = trim((string)($post['contact_number'] ?? ''));
  if (mb_strlen($contactNumber, 'UTF-8') > 20) throw new InvalidArgumentException('One of the form fields is too long.');
  $contactNumber = $contactNumber === '' ? null : $contactNumber;
  if ($contactNumber !== null && !preg_match('/^[0-9+().\s-]{7,20}$/', $contactNumber)) throw new InvalidArgumentException('Enter a valid contact number for the applicant, or leave it blank.');

  $db->begin_transaction();
  $stmt = $db->prepare('SELECT student_id,full_name,email,contact_number,applicant_first_name,applicant_last_name,member_person_id FROM application WHERE application_id=? FOR UPDATE');
  $stmt->bind_param('i', $applicationId); $stmt->execute(); $application = $stmt->get_result()->fetch_assoc(); $stmt->close();
  if (!$application) throw new DomainException('Application not found.');
  if ($application['member_person_id'] !== null && $status !== 'accepted') throw new DomainException('This applicant has already been added as a member. Manage their membership separately.');

  if ($firstName === '') $firstName = (string)($application['applicant_first_name'] ?? '');
  if ($lastName === '') $lastName = (string)($application['applicant_last_name'] ?? '');
  if ($firstName === '' || $lastName === '') {
    $parts = preg_split('/\s+/u', trim((string)$application['full_name']), 2, PREG_SPLIT_NO_EMPTY);
    if ($firstName === '') $firstName = (string)($parts[0] ?? '');
    if ($lastName === '') $lastName = (string)($parts[1] ?? '');
  }
  if ($firstName !== '' && $lastName !== '' && mb_strlen(trim($firstName . ' ' . $lastName), 'UTF-8') > 100) throw new InvalidArgumentException('The combined applicant name must be no more than 100 characters.');

  $memberPersonId = $application['member_person_id'] !== null ? (int)$application['member_person_id'] : null;
  $savedPhone = $contactNumber ?? ($application['contact_number'] !== null ? (string)$application['contact_number'] : null);
  $newMember = false;

  if ($status === 'accepted') {
    if ($firstName === '' || $lastName === '' || mb_strlen($firstName, 'UTF-8') > 50 || mb_strlen($lastName, 'UTF-8') > 50) {
      throw new InvalidArgumentException('Review the applicant\'s first and last name before accepting.');
    }
    if ($memberPersonId === null) {
      $result = _find_or_create_member_for_application($db, $application, $firstName, $lastName, $savedPhone);
      $memberPersonId = $result['person_id'];
      $newMember = $result['new_member'];
    }
  }

  $personId = (int)$officer['person_id'];
  $fullName = trim($firstName . ' ' . $lastName);
  $stmt = $db->prepare('UPDATE application SET status=?,full_name=?,applicant_first_name=?,applicant_last_name=?,contact_number=?,member_person_id=?,reviewed_by=?,reviewed_at=NOW() WHERE application_id=?');
  $stmt->bind_param('sssssiii', $status, $fullName, $firstName, $lastName, $savedPhone, $memberPersonId, $personId, $applicationId); $stmt->execute(); $stmt->close();
  $db->commit();

  flash('success', $status === 'accepted'
    ? ($newMember ? 'Application accepted and active Member record created.' : 'Application accepted; applicant is linked to their existing active member record.')
    : 'Application status updated.');
}
