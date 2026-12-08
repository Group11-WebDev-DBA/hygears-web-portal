<?php
require_once dirname(__DIR__) . '/includes/app.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); header('Allow: POST'); exit('Method not allowed.'); }
$officer = require_officer(true);
require_csrf();
$action = (string)($_POST['action'] ?? '');
$returnTo = (string)($_POST['_return'] ?? site_url('admin/index.php'));
$uploadedPath = null;

try {
  $db = app_db();
  if ($action === 'member_role_change' || $action === 'member_invite_resend') {
    require_once dirname(__DIR__) . '/includes/officer-invites.php';
    $personId = filter_var($_POST['person_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$personId) throw new InvalidArgumentException('Choose a valid member.');
    $actorId = (int)$officer['person_id'];
    $db->begin_transaction();
    // A common lock serializes all role changes so simultaneous demotions cannot
    // each incorrectly conclude that another approver will remain.
    $db->query('SELECT role_id FROM role ORDER BY role_id FOR UPDATE')->fetch_all(MYSQLI_ASSOC);
    $stmt = $db->prepare('SELECT m.role_id,m.email,m.is_active,p.first_name,p.last_name,r.can_approve,oa.person_id AS account_person,oa.is_active AS account_active FROM member m JOIN person p ON p.person_id=m.person_id JOIN role r ON r.role_id=m.role_id LEFT JOIN officer_account oa ON oa.person_id=m.person_id WHERE m.person_id=? FOR UPDATE');
    $stmt->bind_param('i', $personId); $stmt->execute(); $target = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$target) throw new DomainException('Member not found.');
    if (!(bool)$target['is_active']) throw new DomainException('Inactive members are read-only.');
    if ($personId === $actorId) throw new DomainException('You cannot change your own role.');
    $stmt = $db->prepare('SELECT r.can_approve FROM officer_account oa JOIN member m ON m.person_id=oa.person_id JOIN role r ON r.role_id=m.role_id WHERE oa.person_id=? AND oa.is_active=1 AND m.is_active=1 FOR UPDATE');
    $stmt->bind_param('i', $actorId); $stmt->execute(); $actorStillApprover = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$actorStillApprover || !(bool)$actorStillApprover['can_approve']) throw new DomainException('Your approving access changed. Sign in again before continuing.');

    if ($action === 'member_role_change') {
      $roleId = filter_var($_POST['role_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
      if (!$roleId) throw new InvalidArgumentException('Choose a valid role.');
      $stmt = $db->prepare('SELECT name,can_approve FROM role WHERE role_id=?'); $stmt->bind_param('i', $roleId); $stmt->execute(); $newRole = $stmt->get_result()->fetch_assoc(); $stmt->close();
      if (!$newRole || !in_array($newRole['name'], ['Member','Officer','President','Adviser'], true)) throw new DomainException('That role is unavailable.');
      $oldRoleId = (int)$target['role_id'];
      if ($oldRoleId === (int)$roleId) throw new DomainException('That member already has this role.');
      $email = (string)($target['email'] ?? '');
      $approvingWithoutActiveAccount = (bool)$newRole['can_approve'] && !(bool)($target['account_active'] ?? false);
      if ($approvingWithoutActiveAccount) {
        $providedEmail = trim(post_value('officer_email', 100));
        if ($providedEmail !== '') $email = $providedEmail;
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, 'UTF-8') > 100) throw new DomainException('A valid officer login email is required. The member contact email has not been changed.');
        $stmt = $db->prepare('SELECT person_id FROM officer_account WHERE email=? AND person_id<>?'); $stmt->bind_param('si', $email, $personId); $stmt->execute(); $emailUsed = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if ($emailUsed) throw new DomainException('That email is already linked to another officer login.');
        $stmt = $db->prepare('SELECT person_id FROM officer_invite WHERE email=? AND person_id<>? AND used_at IS NULL AND revoked_at IS NULL AND expires_at>NOW() LIMIT 1'); $stmt->bind_param('si', $email, $personId); $stmt->execute(); $emailInvited = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if ($emailInvited) throw new DomainException('That email has an active setup invitation for another member.');
      }
      if (!(bool)$newRole['can_approve'] && (bool)$target['can_approve']) {
        $stmt = $db->prepare('SELECT COUNT(*) AS total FROM member m JOIN role r ON r.role_id=m.role_id WHERE m.is_active=1 AND r.can_approve=1 AND m.person_id<>?');
        $stmt->bind_param('i', $personId); $stmt->execute(); $remaining = (int)$stmt->get_result()->fetch_assoc()['total']; $stmt->close();
        if ($remaining < 1) throw new DomainException('The last active approver cannot be removed. Assign another active approver first.');
      }
      $stmt = $db->prepare('UPDATE member SET role_id=? WHERE person_id=?'); $stmt->bind_param('ii', $roleId, $personId); $stmt->execute(); $stmt->close();
      $stmt = $db->prepare('INSERT INTO member_role_change (person_id,old_role_id,new_role_id,changed_by) VALUES (?,?,?,?)'); $stmt->bind_param('iiii', $personId, $oldRoleId, $roleId, $actorId); $stmt->execute(); $stmt->close();
      if (!(bool)$newRole['can_approve']) {
        $stmt = $db->prepare('UPDATE officer_invite SET revoked_at=NOW() WHERE person_id=? AND used_at IS NULL AND revoked_at IS NULL'); $stmt->bind_param('i', $personId); $stmt->execute(); $stmt->close();
      } elseif ($approvingWithoutActiveAccount) {
        issue_officer_invite($db, $personId, $email, $target['first_name'] . ' ' . $target['last_name'], $actorId);
      }
      $db->commit();
      flash('success', $approvingWithoutActiveAccount ? 'Role updated and officer setup email sent.' : 'Member role updated.');
    } else {
      if (!(bool)$target['can_approve']) throw new DomainException('This member does not currently have an approving role.');
      if ((bool)($target['account_active'] ?? false)) throw new DomainException('This officer already has an active login.');
      $email = (string)($target['email'] ?? '');
      $providedEmail = trim(post_value('officer_email', 100));
      if ($providedEmail !== '') $email = $providedEmail;
      if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, 'UTF-8') > 100) throw new DomainException('A valid officer login email is required. The member contact email has not been changed.');
      $stmt = $db->prepare('SELECT person_id FROM officer_account WHERE email=? AND person_id<>?'); $stmt->bind_param('si', $email, $personId); $stmt->execute(); $emailUsed = $stmt->get_result()->fetch_assoc(); $stmt->close();
      if ($emailUsed) throw new DomainException('That email is already linked to another officer login.');
      issue_officer_invite($db, $personId, $email, $target['first_name'] . ' ' . $target['last_name'], $actorId);
      $db->commit(); flash('success', 'Officer setup email sent.');
    }
  } elseif ($action === 'request_decision') {
    $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $decision = (string)($_POST['decision'] ?? '');
    if (!$requestId || !in_array($decision, ['approve','reject'], true)) throw new InvalidArgumentException('Choose a valid request decision.');
    $db->begin_transaction();
    $stmt = $db->prepare('SELECT status FROM item_request WHERE request_id=? FOR UPDATE');
    $stmt->bind_param('i', $requestId); $stmt->execute(); $request = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$request || $request['status'] !== 'pending') throw new DomainException('That request has already been reviewed. Refresh the dashboard.');
    if ($decision === 'approve') {
      $stmt = $db->prepare('SELECT item_id,quantity FROM request_line WHERE request_id=? ORDER BY item_id');
      $stmt->bind_param('i', $requestId); $stmt->execute(); $lines = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
      foreach ($lines as $line) {
        $available = available_stock((int)$line['item_id'], true);
        if ($available === null || $available < (int)$line['quantity']) throw new DomainException('Not enough stock remains to approve every item in that request.');
      }
      $status = 'approved';
    } else $status = 'rejected';
    $personId = (int)$officer['person_id'];
    $stmt = $db->prepare('UPDATE item_request SET status=?,decided_by=?,decided_at=NOW() WHERE request_id=? AND status=\'pending\'');
    $stmt->bind_param('sii', $status, $personId, $requestId); $stmt->execute(); $stmt->close();
    $db->commit();
    flash('success', $decision === 'approve' ? 'Request approved.' : 'Request declined.');
  } elseif ($action === 'request_pickup') {
    $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$requestId) throw new InvalidArgumentException('Choose a valid request.');
    $db->begin_transaction();
    $stmt = $db->prepare('SELECT status FROM item_request WHERE request_id=? FOR UPDATE');
    $stmt->bind_param('i', $requestId); $stmt->execute(); $request = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$request || $request['status'] !== 'approved') throw new DomainException('Only approved requests can be marked as picked up.');
    $stmt = $db->prepare("SELECT COUNT(*) AS count FROM request_line rl JOIN item i ON i.item_id=rl.item_id WHERE rl.request_id=? AND i.item_type='tool'");
    $stmt->bind_param('i', $requestId); $stmt->execute(); $hasTool = (int)$stmt->get_result()->fetch_assoc()['count'] > 0; $stmt->close();
    $status = $hasTool ? 'picked_up' : 'completed';
    $stmt = $db->prepare('UPDATE item_request SET status=? WHERE request_id=? AND status=\'approved\'');
    $stmt->bind_param('si', $status, $requestId); $stmt->execute(); $stmt->close();
    $db->commit();
    flash('success', $hasTool ? 'Request marked as picked up.' : 'Consumables marked as issued.');
  } elseif ($action === 'request_return') {
    $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$requestId) throw new InvalidArgumentException('Choose a valid request.');
    $db->begin_transaction();
    $stmt = $db->prepare('SELECT status FROM item_request WHERE request_id=? FOR UPDATE');
    $stmt->bind_param('i', $requestId); $stmt->execute(); $request = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$request || $request['status'] !== 'picked_up') throw new DomainException('Only picked-up tool requests can be returned.');
    $stmt = $db->prepare("UPDATE request_line rl JOIN item i ON i.item_id=rl.item_id SET rl.returned_at=NOW() WHERE rl.request_id=? AND i.item_type='tool' AND rl.returned_at IS NULL");
    $stmt->bind_param('i', $requestId); $stmt->execute(); $stmt->close();
    $stmt = $db->prepare('UPDATE item_request SET status=\'completed\' WHERE request_id=? AND status=\'picked_up\'');
    $stmt->bind_param('i', $requestId); $stmt->execute(); $stmt->close();
    $db->commit(); flash('success', 'Returned tools are back in available stock.');
  } elseif ($action === 'application_review') {
    $applicationId = filter_var($_POST['application_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $status = (string)($_POST['status'] ?? '');
    if (!$applicationId || !in_array($status, ['reviewing','accepted','rejected'], true)) throw new InvalidArgumentException('Choose a valid application status.');
    $firstName = post_value('applicant_first_name', 50);
    $lastName = post_value('applicant_last_name', 50);
    $contactNumber = post_value('contact_number', 20);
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
      if ($firstName === '' || $lastName === '' || mb_strlen($firstName, 'UTF-8') > 50 || mb_strlen($lastName, 'UTF-8') > 50) throw new InvalidArgumentException('Review the applicant’s first and last name before accepting.');
      if ($memberPersonId === null) {
        $studentId = (string)$application['student_id'];
        $stmt = $db->prepare('SELECT person_id,first_name,last_name FROM person WHERE student_id=? FOR UPDATE');
        $stmt->bind_param('s', $studentId); $stmt->execute(); $person = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if ($person) {
          $memberPersonId = (int)$person['person_id'];
          $stmt = $db->prepare('SELECT is_active FROM member WHERE person_id=? FOR UPDATE');
          $stmt->bind_param('i', $memberPersonId); $stmt->execute(); $existingMember = $stmt->get_result()->fetch_assoc(); $stmt->close();
          if ($existingMember && !(bool)$existingMember['is_active']) throw new DomainException('This student already has an inactive member record. Review that membership separately before accepting this application.');
          if (!$existingMember) {
            $stmt = $db->prepare('SELECT role_id FROM role WHERE name=\'Member\' LIMIT 1'); $stmt->execute(); $memberRole = $stmt->get_result()->fetch_assoc(); $stmt->close();
            if (!$memberRole) throw new RuntimeException('The Member role is missing from the database.');
            $stmt = $db->prepare('UPDATE person SET contact_number=? WHERE person_id=?'); $stmt->bind_param('si', $savedPhone, $memberPersonId); $stmt->execute(); $stmt->close();
            $roleId = (int)$memberRole['role_id']; $email = (string)$application['email']; $joinedOn = date('Y-m-d');
            $stmt = $db->prepare('INSERT INTO member (person_id,role_id,email,is_active,joined_on) VALUES (?,?,?,1,?)');
            $stmt->bind_param('iiss', $memberPersonId, $roleId, $email, $joinedOn); $stmt->execute(); $stmt->close(); $newMember = true;
          }
        } else {
          $studentId = (string)$application['student_id']; $stmt = $db->prepare('INSERT INTO person (student_id,first_name,last_name,contact_number) VALUES (?,?,?,?)');
          $stmt->bind_param('ssss', $studentId, $firstName, $lastName, $savedPhone); $stmt->execute(); $memberPersonId = (int)$stmt->insert_id; $stmt->close();
          $stmt = $db->prepare('SELECT role_id FROM role WHERE name=\'Member\' LIMIT 1'); $stmt->execute(); $memberRole = $stmt->get_result()->fetch_assoc(); $stmt->close();
          if (!$memberRole) throw new RuntimeException('The Member role is missing from the database.');
          $roleId = (int)$memberRole['role_id']; $email = (string)$application['email']; $joinedOn = date('Y-m-d');
          $stmt = $db->prepare('INSERT INTO member (person_id,role_id,email,is_active,joined_on) VALUES (?,?,?,1,?)');
          $stmt->bind_param('iiss', $memberPersonId, $roleId, $email, $joinedOn); $stmt->execute(); $stmt->close(); $newMember = true;
        }
      }
    }
    $personId = (int)$officer['person_id'];
    $fullName = trim($firstName . ' ' . $lastName);
    $stmt = $db->prepare('UPDATE application SET status=?,full_name=?,applicant_first_name=?,applicant_last_name=?,contact_number=?,member_person_id=?,reviewed_by=?,reviewed_at=NOW() WHERE application_id=?');
    $stmt->bind_param('sssssiii', $status, $fullName, $firstName, $lastName, $savedPhone, $memberPersonId, $personId, $applicationId); $stmt->execute(); $stmt->close();
    $db->commit();
    flash('success', $status === 'accepted' ? ($newMember ? 'Application accepted and active Member record created.' : 'Application accepted; applicant is linked to their existing active member record.') : 'Application status updated.');
  } elseif ($action === 'category_save') {
    $name = post_value('category_name', 50);
    if ($name === '') throw new InvalidArgumentException('Enter a category name.');
    $stmt = $db->prepare('INSERT INTO category (name) VALUES (?)');
    $stmt->bind_param('s', $name); $stmt->execute(); $stmt->close();
    flash('success', 'Category added. It is now available in the item form.');
  } elseif ($action === 'category_remove') {
    $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$categoryId) throw new InvalidArgumentException('Choose a valid category.');
    $check = $db->prepare('SELECT COUNT(*) AS total FROM item WHERE category_id=?');
    $check->bind_param('i', $categoryId); $check->execute(); $inUse = (int)$check->get_result()->fetch_assoc()['total']; $check->close();
    if ($inUse > 0) throw new DomainException("This category cannot be removed because $inUse item(s) still use it. Reassign or remove those items first.");
    $stmt = $db->prepare('DELETE FROM category WHERE category_id=?');
    $stmt->bind_param('i', $categoryId); $stmt->execute(); $affected = $stmt->affected_rows; $stmt->close();
    if ($affected < 1) throw new DomainException('Category not found.');
    flash('success', 'Category removed.');
  } elseif ($action === 'stock_adjust') {
    $itemId = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $delta = filter_var($_POST['quantity_delta'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => -1000000, 'max_range' => 1000000]]);
    $reason = post_value('reason', 255);
    if (!$itemId || $delta === false || $delta === null || $delta === 0 || $reason === '') throw new InvalidArgumentException('Enter a non-zero stock change and the reason for it.');
    $db->begin_transaction();
    $stmt = $db->prepare('SELECT item_id FROM item WHERE item_id=? FOR UPDATE');
    $stmt->bind_param('i', $itemId); $stmt->execute(); $exists = $stmt->get_result()->fetch_row(); $stmt->close();
    if (!$exists) throw new DomainException('Item not found.');
    $stmt = $db->prepare('SELECT quantity_available FROM v_item_stock WHERE item_id=?');
    $stmt->bind_param('i', $itemId); $stmt->execute(); $stock = $stmt->get_result()->fetch_assoc(); $stmt->close();
    $available = (int)($stock['quantity_available'] ?? 0);
    if (!$stock || $available + $delta < 0) throw new DomainException('That decrease would make available stock negative.');
    if ($available + $delta > 1000000) throw new DomainException('Available stock cannot exceed 1,000,000.');
    $personId = (int)$officer['person_id'];
    $stmt = $db->prepare('INSERT INTO stock_adjustment (item_id,quantity_delta,reason,adjusted_by) VALUES (?,?,?,?)');
    $stmt->bind_param('iisi', $itemId, $delta, $reason, $personId); $stmt->execute(); $stmt->close();
    $db->commit();
    flash('success', 'Stock adjustment recorded.');
  } elseif ($action === 'inventory_remove') {
    $itemId = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$itemId) throw new InvalidArgumentException('Choose a valid item.');
    $lookup = $db->prepare('SELECT image_path FROM item WHERE item_id=?');
    $lookup->bind_param('i', $itemId); $lookup->execute(); $itemToRemove = $lookup->get_result()->fetch_assoc(); $lookup->close();
    if (!$itemToRemove) throw new DomainException('Item not found.');
    $stmt = $db->prepare('DELETE FROM item WHERE item_id=?');
    $stmt->bind_param('i', $itemId); $stmt->execute();
    if (!$stmt->affected_rows) throw new DomainException('Item not found.');
    $stmt->close();
    $imageToRemove = (string)($itemToRemove['image_path'] ?? '');
    if (preg_match('~^uploads/[a-f0-9]{32}\.(?:jpg|jpeg|png|webp)$~i', $imageToRemove)) {
      $check = $db->prepare('SELECT (SELECT COUNT(*) FROM item WHERE image_path=?) + (SELECT COUNT(*) FROM post WHERE cover_image=?) AS refs');
      $check->bind_param('ss', $imageToRemove, $imageToRemove); $check->execute(); $imageRefs = (int)$check->get_result()->fetch_assoc()['refs']; $check->close();
      if ($imageRefs === 0) @unlink(dirname(__DIR__) . '/' . $imageToRemove);
    }
    flash('success', 'Item permanently removed.');
  } elseif ($action === 'inventory_save') {
    $itemId = filter_var($_POST['item_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $name = post_value('name', 100); $type = (string)($_POST['item_type'] ?? '');
    $quantity = $itemId === 0 ? filter_var($_POST['quantity_total'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]) : null;
    $reorder = trim((string)($_POST['reorder_level'] ?? ''));
    $description = post_value('description', 500);
    $image = (string)($_POST['image_path'] ?? '');
    $images = ['', 'assets/img/tools/crimper.svg','assets/img/tools/drill.svg','assets/img/tools/epoxy.svg','assets/img/tools/goggles.svg','assets/img/tools/heatgun.svg','assets/img/tools/heatshrink.svg','assets/img/tools/multimeter.svg','assets/img/tools/pla.svg','assets/img/tools/soldering.svg','assets/img/tools/tape.svg','assets/img/tools/torque.svg','assets/img/tools/zipties.svg'];
    $reorderValue = $reorder === '' ? null : filter_var($reorder, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
    if ($itemId === false || $itemId === null || !$categoryId || $name === '' || !in_array($type, ['tool','consumable'], true) || ($itemId === 0 && $quantity === false) || ($reorder !== '' && $reorderValue === false)) throw new InvalidArgumentException('Check the item name, category, type, and quantities.');
    $existing = null;
    if ($itemId > 0) {
      $stmt = $db->prepare('SELECT item_type,image_path FROM item WHERE item_id=?'); $stmt->bind_param('i', $itemId); $stmt->execute(); $existing = $stmt->get_result()->fetch_assoc(); $stmt->close();
      if (!$existing) throw new DomainException('Item not found.');
      if ($existing['item_type'] !== $type) {
        $check = $db->prepare('SELECT (SELECT COUNT(*) FROM request_line WHERE item_id=?) + (SELECT COUNT(*) FROM restock WHERE item_id=?) + (SELECT COUNT(*) FROM stock_adjustment WHERE item_id=?) AS count'); $check->bind_param('iii', $itemId, $itemId, $itemId); $check->execute(); $used = (int)$check->get_result()->fetch_assoc()['count']; $check->close();
        if ($used > 0) throw new DomainException('Item type cannot change after the item has appeared in a request.');
      }
    }
    $isBuiltInImage = in_array($image, $images, true);
    $isCurrentUpload = $existing && $image !== '' && $image === $existing['image_path'] && preg_match('~^uploads/[a-f0-9]{32}\.(?:jpg|jpeg|png|webp)$~i', $image) && is_file(dirname(__DIR__) . '/' . $image);
    if (!$isBuiltInImage && !$isCurrentUpload) throw new InvalidArgumentException('Choose an available illustration or upload a new image.');
    if (isset($_POST['remove_image'])) $image = '';
    if (isset($_FILES['illustration']) && $_FILES['illustration']['error'] !== UPLOAD_ERR_NO_FILE) {
      $file = $_FILES['illustration'];
      if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2097152 || !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('Choose an illustration under 2 MB.');
      $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
      $extension = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
      if (!$extension) throw new InvalidArgumentException('Illustration must be JPEG, PNG, or WebP.');
      $filename = bin2hex(random_bytes(16)) . '.' . $extension;
      $target = dirname(__DIR__) . '/uploads/' . $filename;
      if (!move_uploaded_file($file['tmp_name'], $target)) throw new RuntimeException('The illustration could not be saved.');
      $uploadedPath = 'uploads/' . $filename; $image = $uploadedPath;
    }
    if ($itemId > 0) {
      $stmt = $db->prepare('UPDATE item SET category_id=?,name=?,item_type=?,reorder_level=?,description=?,image_path=? WHERE item_id=?');
      $stmt->bind_param('ississi', $categoryId, $name, $type, $reorderValue, $description, $image, $itemId);
    } else {
      $stmt = $db->prepare('INSERT INTO item (category_id,name,item_type,quantity_total,reorder_level,description,image_path) VALUES (?,?,?,?,?,?,?)');
      $stmt->bind_param('issiiss', $categoryId, $name, $type, $quantity, $reorderValue, $description, $image);
    }
    $stmt->execute(); $stmt->close(); flash('success', $itemId ? 'Item updated.' : 'Item added.');
  } elseif ($action === 'inventory_deactivate') {
    $itemId = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$itemId) throw new InvalidArgumentException('Choose a valid item.');
    $stmt = $db->prepare('UPDATE item SET is_active=0 WHERE item_id=?'); $stmt->bind_param('i', $itemId); $stmt->execute(); $stmt->close(); flash('success', 'Item removed from the public catalogue. Historical request records are retained.');
  } elseif ($action === 'inventory_activate') {
    $itemId = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$itemId) throw new InvalidArgumentException('Choose a valid item.');
    $stmt = $db->prepare('UPDATE item SET is_active=1 WHERE item_id=?'); $stmt->bind_param('i', $itemId); $stmt->execute(); $stmt->close(); flash('success', 'Item returned to the public catalogue.');
  } elseif ($action === 'restock') {
    $itemId = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
    $notes = post_value('notes', 255);
    if (!$itemId || !$quantity) throw new InvalidArgumentException('Choose an item and positive restock quantity.');
    $db->begin_transaction();
    $stmt = $db->prepare("SELECT item_type FROM item WHERE item_id=? AND is_active=1 FOR UPDATE"); $stmt->bind_param('i', $itemId); $stmt->execute(); $item = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$item || $item['item_type'] !== 'consumable') throw new DomainException('Restock entries are for active consumable items.');
    $stmt = $db->prepare('INSERT INTO restock (item_id,quantity,restocked_on,notes) VALUES (?,?,CURDATE(),?)'); $stmt->bind_param('iis', $itemId, $quantity, $notes); $stmt->execute(); $stmt->close(); $db->commit(); flash('success', 'Restock recorded.');
  } elseif ($action === 'post_image_upload') {
    // Inline image upload: returns JSON {url} or {error}. Used by the rich-text editor toolbar.
    header('Content-Type: application/json; charset=utf-8');
    if (!isset($_FILES['image']) || $_FILES['image']['error'] === UPLOAD_ERR_NO_FILE) {
      echo json_encode(['error' => 'No file received.']); exit;
    }
    $file = $_FILES['image'];
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 4194304 || !is_uploaded_file($file['tmp_name'])) {
      echo json_encode(['error' => 'The image must be under 4 MB.']); exit;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? null;
    if (!$extension) { echo json_encode(['error' => 'Only JPEG, PNG, WebP, or GIF images are accepted.']); exit; }
    $filename = bin2hex(random_bytes(16)) . '.' . $extension;
    $target = dirname(__DIR__) . '/uploads/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $target)) { echo json_encode(['error' => 'The image could not be saved.']); exit; }
    echo json_encode(['url' => site_url('uploads/' . $filename)]);
    exit;
  } elseif ($action === 'post_save') {
    $postId = filter_var($_POST['post_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $title = post_value('title', 150); $category = post_value('category', 30); $summary = post_value('summary', 255);
    // body comes in as HTML from the rich-text editor; sanitise it before storing
    $rawBody = trim((string)($_POST['body'] ?? ''));
    if (mb_strlen($rawBody, 'UTF-8') > 60000) throw new InvalidArgumentException('The post body is too long.');
    $body = sanitise_post_html($rawBody);
    $caption = post_value('caption_by', 100); $alt = post_value('cover_alt', 255); $status = (string)($_POST['status'] ?? 'draft'); $date = post_value('published_at', 10);
    if ($postId === false || $postId === null || $title === '' || $body === '' || !in_array($category, ['Competition','Progress report','Workshop','Announcement','Recruitment'], true) || !in_array($status, ['draft','published'], true) || !valid_date($date)) throw new InvalidArgumentException('Check the post title, category, date, and body.');
    $publishedAt = $date . ' 12:00:00';
    $stmt = $db->prepare('SELECT cover_image FROM post WHERE post_id=?'); $stmt->bind_param('i', $postId); $stmt->execute(); $existing = $postId ? $stmt->get_result()->fetch_assoc() : null; $stmt->close();
    if ($postId > 0 && !$existing) throw new DomainException('Post not found.');
    $cover = $existing['cover_image'] ?? null;
    if (isset($_POST['remove_cover'])) $cover = null;
    if (isset($_FILES['cover']) && $_FILES['cover']['error'] !== UPLOAD_ERR_NO_FILE) {
      $file = $_FILES['cover'];
      if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2097152 || !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('Choose an image under 2 MB.');
      $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
      $extension = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
      if (!$extension) throw new InvalidArgumentException('Cover image must be JPEG, PNG, or WebP.');
      $filename = bin2hex(random_bytes(16)) . '.' . $extension;
      $target = dirname(__DIR__) . '/uploads/' . $filename;
      if (!move_uploaded_file($file['tmp_name'], $target)) throw new RuntimeException('The image could not be saved.');
      $uploadedPath = 'uploads/' . $filename; $cover = $uploadedPath;
    }
    if ($cover && $alt === '') throw new InvalidArgumentException('Add a description for the cover image.');
    $personId = (int)$officer['person_id'];
    if ($postId && $existing) {
      $stmt = $db->prepare('UPDATE post SET title=?,category=?,summary=?,body=?,cover_image=?,cover_alt=?,caption_by=?,status=?,published_at=? WHERE post_id=?');
      $stmt->bind_param('sssssssssi', $title, $category, $summary, $body, $cover, $alt, $caption, $status, $publishedAt, $postId);
    } else {
      $stmt = $db->prepare('INSERT INTO post (title,category,summary,body,cover_image,cover_alt,caption_by,status,published_at,created_by) VALUES (?,?,?,?,?,?,?,?,?,?)');
      $stmt->bind_param('sssssssssi', $title, $category, $summary, $body, $cover, $alt, $caption, $status, $publishedAt, $personId);
    }
    $stmt->execute(); $stmt->close(); flash('success', $status === 'published' ? 'Post published.' : 'Draft saved.');
  } elseif ($action === 'post_toggle') {
    $postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$postId) throw new InvalidArgumentException('Choose a valid post.');
    $stmt = $db->prepare("UPDATE post SET status=IF(status='published','draft','published'),published_at=COALESCE(published_at,NOW()) WHERE post_id=?"); $stmt->bind_param('i', $postId); $stmt->execute(); $stmt->close(); flash('success', 'Post visibility updated.');
  } elseif ($action === 'recruitment_save') {
    $cycle = post_value('cycle_key', 40); $displayName = post_value('display_name', 80); $opens = post_value('opens_at', 16); $closes = post_value('closes_at', 16); $enabled = isset($_POST['is_enabled']) ? 1 : 0;
    $openDate = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $opens); $openErrors = DateTimeImmutable::getLastErrors();
    $closeDate = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $closes); $closeErrors = DateTimeImmutable::getLastErrors();
    $openValid = $openDate && $openDate->format('Y-m-d\TH:i') === $opens && (!$openErrors || ($openErrors['warning_count'] === 0 && $openErrors['error_count'] === 0));
    $closeValid = $closeDate && $closeDate->format('Y-m-d\TH:i') === $closes && (!$closeErrors || ($closeErrors['warning_count'] === 0 && $closeErrors['error_count'] === 0));
    if (!preg_match('/^[A-Za-z0-9_-]{1,40}$/', $cycle) || $displayName === '' || !$openValid || !$closeValid || $closeDate <= $openDate) throw new InvalidArgumentException('Enter a cycle key and a valid opening and closing date.');
    $personId = (int)$officer['person_id']; $openSql = $openDate->format('Y-m-d H:i:s'); $closeSql = $closeDate->format('Y-m-d H:i:s');
    $stmt = $db->prepare('INSERT INTO recruitment_settings (settings_id,cycle_key,display_name,opens_at,closes_at,is_enabled,updated_by) VALUES (1,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE cycle_key=VALUES(cycle_key),display_name=VALUES(display_name),opens_at=VALUES(opens_at),closes_at=VALUES(closes_at),is_enabled=VALUES(is_enabled),updated_by=VALUES(updated_by)');
    $stmt->bind_param('ssssii', $cycle, $displayName, $openSql, $closeSql, $enabled, $personId); $stmt->execute(); $stmt->close(); flash('success', 'Recruitment settings saved.');
  } elseif ($action === 'attendance_session_open') {
    $eventTitle = post_value('event_title', 80);
    $purposeId = filter_var($_POST['purpose_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $opens = post_value('opens_at', 16);
    $closes = post_value('closes_at', 16);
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
  } elseif ($action === 'attendance_session_close') {
    $sessionId = filter_var($_POST['session_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$sessionId) throw new InvalidArgumentException('Choose a valid QR session.');
    $stmt = $db->prepare('UPDATE attendance_session SET closed_at=NOW() WHERE session_id=? AND closed_at IS NULL');
    $stmt->bind_param('i', $sessionId); $stmt->execute(); $affected = $stmt->affected_rows; $stmt->close();
    if ($affected < 1) throw new DomainException('That QR session is already closed or could not be found.');
    flash('success', 'QR attendance session closed.');
  } elseif ($action === 'attendance_sign_out') {
    $attendanceId = filter_var($_POST['attendance_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$attendanceId) throw new InvalidArgumentException('Choose a valid attendance record.');
    $stmt = $db->prepare('UPDATE attendance SET time_out=IF(NOW()>time_in,NOW(),DATE_ADD(time_in,INTERVAL 1 SECOND)) WHERE attendance_id=? AND time_out IS NULL');
    $stmt->bind_param('i', $attendanceId); $stmt->execute(); $affected = $stmt->affected_rows; $stmt->close();
    if ($affected < 1) throw new DomainException('That attendance record is already signed out or could not be found.');
    flash('success', 'Member marked as signed out.');
  } elseif ($action === 'purpose_save') {
    $name = post_value('purpose_name', 50);
    if ($name === '') throw new InvalidArgumentException('Enter a purpose name.');
    $stmt = $db->prepare('INSERT INTO purpose (name) VALUES (?)');
    $stmt->bind_param('s', $name); $stmt->execute(); $stmt->close();
    flash('success', 'Purpose added.');
  } elseif ($action === 'purpose_remove') {
    $purposeId = filter_var($_POST['purpose_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$purposeId) throw new InvalidArgumentException('Choose a valid purpose.');
    $check = $db->prepare('SELECT (SELECT COUNT(*) FROM attendance WHERE purpose_id=?) + (SELECT COUNT(*) FROM attendance_session WHERE purpose_id=?) + (SELECT COUNT(*) FROM item_request WHERE purpose_id=?) AS refs');
    $check->bind_param('iii', $purposeId, $purposeId, $purposeId); $check->execute(); $inUse = (int)$check->get_result()->fetch_assoc()['refs']; $check->close();
    if ($inUse > 0) throw new DomainException('This purpose cannot be removed because existing attendance, session, or request records reference it.');
    $stmt = $db->prepare('DELETE FROM purpose WHERE purpose_id=?');
    $stmt->bind_param('i', $purposeId); $stmt->execute(); $affected = $stmt->affected_rows; $stmt->close();
    if ($affected < 1) throw new DomainException('Purpose not found.');
    flash('success', 'Purpose removed.');
  } elseif ($action === 'password_change') {
    $currentPassword = (string)($_POST['current_password'] ?? '');
    $newPassword = (string)($_POST['new_password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');
    if ($currentPassword === '') throw new InvalidArgumentException('Enter your current password.');
    if (strlen($newPassword) < 12 || strlen($newPassword) > 200) throw new InvalidArgumentException('Choose a new password that is at least 12 characters long.');
    if (!hash_equals($newPassword, $confirmPassword)) throw new InvalidArgumentException('The new passwords do not match.');
    $personId = (int)$officer['person_id'];
    $stmt = $db->prepare('SELECT password_hash FROM officer_account WHERE person_id=? AND is_active=1 LIMIT 1');
    $stmt->bind_param('i', $personId); $stmt->execute(); $account = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$account || !password_verify($currentPassword, $account['password_hash'])) {
      throw new DomainException('Your current password is incorrect.');
    }
    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
    if ($newHash === false) throw new RuntimeException('Password update failed.');
    $stmt = $db->prepare('UPDATE officer_account SET password_hash=? WHERE person_id=?');
    $stmt->bind_param('si', $newHash, $personId); $stmt->execute(); $stmt->close();
    session_regenerate_id(true);
    flash('success', 'Your password has been updated.');
  } else throw new InvalidArgumentException('Unknown officer action.');
} catch (Throwable $exception) {
  if (isset($db) && $db instanceof mysqli) $db->rollback();
  if ($uploadedPath) @unlink(dirname(__DIR__) . '/' . $uploadedPath);
  if ($exception instanceof InvalidArgumentException || $exception instanceof DomainException) flash('error', $exception->getMessage());
  elseif ($exception instanceof mysqli_sql_exception && $exception->getCode() === 1062) flash('error', 'That record already exists. Check the name, email, or recruitment cycle.');
  elseif ($exception instanceof mysqli_sql_exception && $exception->getCode() === 1451) flash('error', 'This item cannot be permanently removed because request, restock, or adjustment history refers to it. Deactivate it to hide it while keeping its history.');
  else { error_log('Hygears admin action error: ' . $exception->getMessage()); flash('error', 'The change could not be saved. Please try again.'); }
}
if (!str_starts_with($returnTo, site_url('admin/')) || str_contains($returnTo, "\r") || str_contains($returnTo, "\n")) $returnTo = site_url('admin/index.php');
redirect($returnTo);
