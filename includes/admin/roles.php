<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/officer-invites.php';

/**
 * Handle member_role_change action.
 * Full transaction: lock roles → lock member → validate → mutate → audit → commit.
 * Calls flash() on success; throws on any error so the outer catch can roll back.
 */
function handle_member_role_change(mysqli $db, array $officer, array $post): void {
  $personId = filter_var($post['person_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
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

  $roleId = filter_var($post['role_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  if (!$roleId) throw new InvalidArgumentException('Choose a valid role.');
  $stmt = $db->prepare('SELECT name,can_approve FROM role WHERE role_id=?'); $stmt->bind_param('i', $roleId); $stmt->execute(); $newRole = $stmt->get_result()->fetch_assoc(); $stmt->close();
  if (!$newRole || !in_array($newRole['name'], ['Member','Officer','President','Adviser'], true)) throw new DomainException('That role is unavailable.');
  $oldRoleId = (int)$target['role_id'];
  if ($oldRoleId === (int)$roleId) throw new DomainException('That member already has this role.');

  $email = (string)($target['email'] ?? '');
  $approvingWithoutActiveAccount = (bool)$newRole['can_approve'] && !(bool)($target['account_active'] ?? false);
  if ($approvingWithoutActiveAccount) {
    $providedEmail = trim((string)($post['officer_email'] ?? ''));
    if (mb_strlen($providedEmail, 'UTF-8') > 100) throw new InvalidArgumentException('One of the form fields is too long.');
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
}

/**
 * Handle member_invite_resend action.
 * Full transaction: same lock order as role changes to avoid lock-order cycle.
 * Calls flash() on success; throws on any error.
 */
function handle_member_invite_resend(mysqli $db, array $officer, array $post): void {
  $personId = filter_var($post['person_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  if (!$personId) throw new InvalidArgumentException('Choose a valid member.');
  $actorId = (int)$officer['person_id'];

  $db->begin_transaction();
  $db->query('SELECT role_id FROM role ORDER BY role_id FOR UPDATE')->fetch_all(MYSQLI_ASSOC);

  $stmt = $db->prepare('SELECT m.role_id,m.email,m.is_active,p.first_name,p.last_name,r.can_approve,oa.person_id AS account_person,oa.is_active AS account_active FROM member m JOIN person p ON p.person_id=m.person_id JOIN role r ON r.role_id=m.role_id LEFT JOIN officer_account oa ON oa.person_id=m.person_id WHERE m.person_id=? FOR UPDATE');
  $stmt->bind_param('i', $personId); $stmt->execute(); $target = $stmt->get_result()->fetch_assoc(); $stmt->close();
  if (!$target) throw new DomainException('Member not found.');
  if (!(bool)$target['is_active']) throw new DomainException('Inactive members are read-only.');
  if ($personId === $actorId) throw new DomainException('You cannot change your own role.');

  $stmt = $db->prepare('SELECT r.can_approve FROM officer_account oa JOIN member m ON m.person_id=oa.person_id JOIN role r ON r.role_id=m.role_id WHERE oa.person_id=? AND oa.is_active=1 AND m.is_active=1 FOR UPDATE');
  $stmt->bind_param('i', $actorId); $stmt->execute(); $actorStillApprover = $stmt->get_result()->fetch_assoc(); $stmt->close();
  if (!$actorStillApprover || !(bool)$actorStillApprover['can_approve']) throw new DomainException('Your approving access changed. Sign in again before continuing.');

  if (!(bool)$target['can_approve']) throw new DomainException('This member does not currently have an approving role.');
  if ((bool)($target['account_active'] ?? false)) throw new DomainException('This officer already has an active login.');

  $email = (string)($target['email'] ?? '');
  $providedEmail = trim((string)($post['officer_email'] ?? ''));
  if (mb_strlen($providedEmail, 'UTF-8') > 100) throw new InvalidArgumentException('One of the form fields is too long.');
  if ($providedEmail !== '') $email = $providedEmail;
  if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, 'UTF-8') > 100) throw new DomainException('A valid officer login email is required. The member contact email has not been changed.');
  $stmt = $db->prepare('SELECT person_id FROM officer_account WHERE email=? AND person_id<>?'); $stmt->bind_param('si', $email, $personId); $stmt->execute(); $emailUsed = $stmt->get_result()->fetch_assoc(); $stmt->close();
  if ($emailUsed) throw new DomainException('That email is already linked to another officer login.');

  issue_officer_invite($db, $personId, $email, $target['first_name'] . ' ' . $target['last_name'], $actorId);
  $db->commit();
  flash('success', 'Officer setup email sent.');
}
